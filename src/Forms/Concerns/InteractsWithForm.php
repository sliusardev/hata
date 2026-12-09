<?php

namespace Hata\Forms\Concerns;

use Hata\Forms\Components\Field;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\Section;
use Hata\Forms\Form;
use Hata\Livewire\Admin\Concerns\HasRepeaterRows;
use Hata\Models\Media;
use Hata\Support\Admin\Forms\FormContext;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Media\MediaLookup;
use Livewire\Attributes\Computed;

/**
 * The Livewire side of a form (`Hata\Forms\Form`): the state in `data`, the form as `$this->form` (built once per
 * request from `makeForm()`, bound to the component), the pickers' files registered with the request's
 * `MediaLookup` before a render (one query for all), the images of the rich text editors and the files of a
 * read-only form, the cards of each column, and the repeater row actions (rows at `data.<name>`).
 *
 * @property-read array<int, string> $editorImages
 * @property-read array<int, Media> $readOnlyMedia
 */
trait InteractsWithForm
{
    use HasRepeaterRows;

    /**
     * The form's state: field name → form value.
     *
     * @var array<string, mixed>
     */
    public array $data = [];

    /**
     * Set when the page is about to leave after a save or a delete, so the leave-page warning stays quiet.
     */
    public bool $finished = false;

    /**
     * The bound form of this request.
     */
    private ?Form $boundForm = null;

    /**
     * The form, unbound: the component's `$this->form` binds it.
     */
    abstract protected function makeForm(): Form;

    /**
     * What the form's `Placeholder` views and cards are told about it.
     */
    abstract protected function formContext(): FormContext;

    /**
     * Whether every control of the form is disabled.
     */
    protected function formReadOnly(): bool
    {
        return false;
    }

    /**
     * `$this->form`: the bound form, built once per request.
     *
     * @param  string  $property
     */
    public function __get($property): mixed
    {
        if ($property === 'form') {
            return $this->boundForm ??= $this->makeForm()->livewire($this);
        }

        return parent::__get($property);
    }

    /**
     * Before the form renders, registers the files its pickers hold with the request's `MediaLookup`, so the pickers
     * read them in one query; a read-only form shows them through `readOnlyMedia` instead.
     */
    public function renderingInteractsWithForm(): void
    {
        if ($this->formReadOnly()) {
            return;
        }

        app(MediaLookup::class)->want($this->form->mediaIds($this->data));
    }

    /**
     * Current URLs of the images in the rich text fields (id => url), so the editors can show them. One query when
     * there is any image, none otherwise.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function editorImages(): array
    {
        $ids = $this->form->editorImageIds($this->data);

        if ($ids === []) {
            return [];
        }

        return Media::query()->whereIn('id', $ids)->get()
            ->filter(fn (Media $media): bool => $media->isImage())
            ->mapWithKeys(fn (Media $media): array => [$media->id => $media->url()])
            ->all();
    }

    /**
     * The files a read-only form shows instead of pickers, by id. One query.
     *
     * @return array<int, Media>
     */
    #[Computed]
    public function readOnlyMedia(): array
    {
        $ids = $this->form->mediaIds($this->data);

        if ($ids === []) {
            return [];
        }

        return Media::query()->whereIn('id', $ids)->get()->keyBy('id')->all();
    }

    /**
     * The cards of one column of the form (`Form::groups()`).
     *
     * @param  'main'|'side'  $column
     * @return list<array{section: Section|null, fields: list<Field>}>
     */
    public function formGroups(string $column): array
    {
        return $this->form->groups($column);
    }

    /**
     * The names of the rich text fields, whose editors report their own changes to the leave-page warning.
     *
     * @return list<string>
     */
    public function richTextNames(): array
    {
        return $this->form->richTextNames();
    }

    /**
     * The language the field views draw in (a rich text editor's): the site's default content language.
     */
    public function formLocale(): string
    {
        return app(ContentLocales::class)->defaultCode();
    }

    /**
     * Whether the field's control is disabled.
     */
    public function fieldReadOnly(Field $field): bool
    {
        return $this->formReadOnly();
    }

    protected function editableRepeater(string $name): ?Repeater
    {
        $field = $this->form->field($name);

        return $field instanceof Repeater && ! $this->formReadOnly() ? $field : null;
    }

    protected function repeaterModel(string $name): string
    {
        return Form::STATE_PATH.".{$name}";
    }

    /**
     * The address itself when it is on this site (absolute under the site's root, or a path), else null.
     */
    protected function localUrl(string $url): ?string
    {
        $root = rtrim(url('/'), '/');

        if ($url === $root || str_starts_with($url, $root.'/')) {
            return $url;
        }

        return str_starts_with($url, '/') && ! str_starts_with($url, '//') && ! str_starts_with($url, '/\\') ? $url : null;
    }
}
