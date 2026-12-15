<?php

namespace Hata\Support\Content;

use Hata\Blocks\BlockContext;
use Hata\Blocks\BlockView;
use Hata\Blocks\MenuResolver;
use Hata\Forms\Components\Builder;
use Hata\Models\Entry;
use Hata\Models\Media;
use Hata\Resources\ResourceForm;
use Hata\Resources\Resources;
use Hata\Support\Localization\ContentLocales;
use Hata\Themes\Themes;
use Hata\Themes\ThemeViews;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;
use Throwable;

/**
 * A `Builder` field's blocks drawn on a public page (`@hataBuilder($record, 'content')`, `Hata::builder()`), each
 * through the first view that exists of `theme::builder.<field>.<type>` and `theme::builder.<type>`
 * (`ThemeViews::builder()`), with its fields by name ready to print (`FieldValues`), `block` (`object{type: string,
 * index: int, first: bool, last: bool}`, counted over the blocks drawn: of a declared kind, with a view) and
 * `record`; the HTML of the views joined, each trimmed, with no wrapper of its own.
 *
 * The field is the record's form's: an `Entry`'s type's, any other model's resource's (`Resources::forModel()`). A
 * name that is no `Builder` there draws nothing (an `InvalidArgumentException` while `app.debug` is on). A block of a
 * kind no longer declared, or an item that is no block, is skipped; a kind without a view prints nothing (an HTML
 * comment naming the file while debugging); a view that throws is reported as a theme view's failure
 * (`Themes::renderFailed()`) and prints nothing, the page and the other blocks drawn as before (`BlockView`).
 *
 * Cost per request: no query for a record without the field or without blocks; else ONE query for the files of all
 * its blocks (when some block holds one) and, only when a block holds a link, ONE for the records the links lead to
 * and one per linked resource (`MenuResolver`). The record is the one the page already loaded.
 */
final class BuilderBlocks
{
    public function __construct(
        private readonly ThemeViews $views,
        private readonly Themes $themes,
        private readonly BlockView $view,
        private readonly BodyRenderer $renderer,
        private readonly Resources $resources,
    ) {}

    /**
     * The field's blocks drawn in order; empty for a record without the field, a value without blocks.
     *
     * @throws InvalidArgumentException while `app.debug` is on, when the record's form has no `Builder` of that name
     */
    public function render(Model $record, string $field): HtmlString
    {
        $found = $this->field($record, $field);

        if ($found === null) {
            if (config('app.debug')) {
                throw new InvalidArgumentException('['.$field.'] is not a Builder field of the '.$record::class.' record\'s form: no blocks to draw.');
            }

            return new HtmlString('');
        }

        [$builder, $stored] = $found;

        if ($builder->items($stored) === []) {
            return new HtmlString('');
        }

        $blocks = $this->values($builder, $stored)->value($builder, $stored);
        $views = array_map(fn (array $block): ?string => $this->views->builder($field, $block['type']), $blocks);
        $last = count(array_filter($views, fn (?string $view): bool => $view !== null)) - 1;
        $index = 0;
        $html = '';

        foreach ($blocks as $at => $block) {
            if ($views[$at] === null) {
                $html .= config('app.debug') ? "<!-- hata: no view builder/{$block['type']} -->" : '';

                continue;
            }

            $html .= $this->draw($views[$at], [
                ...$block['data'],
                'block' => (object) ['type' => $block['type'], 'index' => $index, 'first' => $index === 0, 'last' => $index === $last],
                'record' => $record,
            ]);
            $index++;
        }

        return new HtmlString($html);
    }

    /**
     * The `Builder` of that name in the record's form and its stored value; null when there is none.
     *
     * @return array{Builder, mixed}|null
     */
    private function field(Model $record, string $name): ?array
    {
        if ($record instanceof Entry) {
            $field = app(ContentTypes::class)->find((string) $record->type)?->field($name);

            return $field instanceof Builder ? [$field, $record->fieldValue($name)] : null;
        }

        $resource = $this->resources->forModel($record);
        $field = $resource === null ? null : ResourceForm::for($resource)->field($name);

        return $field instanceof Builder ? [$field, ResourceForm::recordValue($field, $record)] : null;
    }

    /**
     * The resolver of the blocks' values, with their files (one query) and their links' targets loaded.
     */
    private function values(Builder $builder, mixed $stored): FieldValues
    {
        $ids = $builder->mediaIds($stored);
        $locales = app(ContentLocales::class);
        $links = new MenuResolver($locales->current()->code, app(BlockContext::class), app(ContentTypes::class), $locales);

        if ($builder->holdsLinks()) {
            $links->load($builder->links($stored));
        }

        /** @var Collection<int, Media> $media */
        $media = $ids === [] ? new Collection : Media::query()->whereKey($ids)->get()->keyBy('id');

        return new FieldValues($media, $links, $this->renderer);
    }

    /**
     * One block through its view, trimmed; empty when the view throws.
     *
     * @param  array<string, mixed>  $data
     */
    private function draw(string $view, array $data): string
    {
        try {
            return trim($this->view->render($view, $data));
        } catch (Throwable $e) {
            $this->themes->renderFailed($view, $e);

            return '';
        }
    }
}
