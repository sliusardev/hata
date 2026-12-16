<?php

namespace Hata\Content;

use Hata\Content\Columns\EntryTitleColumn;
use Hata\Contracts\HataUser;
use Hata\Models\Entry;
use Hata\Panels\Panels;
use Hata\Resources\Resource;
use Hata\Resources\ResourceGroup;
use Hata\Resources\ResourceKind;
use Hata\Resources\Resources;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Database\ColumnsSql;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * "All blocks", the first tab of the Blocks cluster (`<admin>/blocks/all`, `admin.blocks.all.index`): one list of the
 * records of every active block type the user may view, each record acted on through its own type (a
 * `ResourceGroup`). Its target is `content.@blocks` (with `content.*`), so the Type and Position columns, the Type and
 * Position filters (`ContentServiceProvider`) and whatever a site registers there are its; a site's entries for one
 * block type (`content.<key>`) stay on that type's form. The Type filter (`type`) narrows the members it lists
 * (`listedMembers()`), and with them the rows, the tabs' counts, the columns' types, the create control and "Empty
 * the trash"; Clear filters keeps it. The block forms stay at `content/<type>/…`, where the cluster's menu entry
 * stays current (`activatesClusterMenu()`).
 *
 * Hata's own, always registered (`ResourcesServiceProvider`): without an active block type it is unavailable (its
 * list answers 404, its tab and the cluster's entry are not shown). Costs code only: the members are read from the
 * content-type registry.
 */
final class BlocksResource extends ResourceGroup
{
    public const string KEY = 'blocks';

    /**
     * Why a site's content type, resource or cluster cannot take the key, or null: `blocks` is All blocks' (its list and
     * permission-free key, its cluster's segment), registered on every site.
     */
    public static function keyRefusal(string $key, string $what): ?string
    {
        return $key === self::KEY
            ? "The key [{$key}] is Hata's own: All blocks, the list of every block type (".self::class.", at /<admin>/blocks/all). Give the {$what} another key."
            : null;
    }

    public static string $model = Entry::class;

    /**
     * The address of All blocks, its query (`tab`, `q`, `sort`, `dir`, `filter[...]`) given.
     *
     * @param  array<string, mixed>  $parameters
     */
    public static function url(array $parameters = []): string
    {
        return app(Resources::class)->get(self::KEY)->getUrl('index', $parameters);
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function kind(): ResourceKind
    {
        return ResourceKind::Content;
    }

    public function cluster(): string
    {
        return BlocksCluster::class;
    }

    public function slug(): string
    {
        return 'all';
    }

    public function navigationSort(): int
    {
        return 10;
    }

    public function navigationIcon(): string
    {
        return 'rectangle-stack';
    }

    public function modelLabel(): string
    {
        return (string) __('hata::blocks.model');
    }

    public function pluralModelLabel(): string
    {
        return (string) __('hata::blocks.tabs.all');
    }

    public function createLabel(): string
    {
        return (string) __('hata::blocks.list.create');
    }

    /**
     * Content's lists' entries and the block types' own group; never `resources.*`.
     */
    public function target(): string
    {
        return 'content.@blocks';
    }

    public function targets(): array
    {
        return [$this->target(), 'content.*'];
    }

    /**
     * The block types' forms keep their width under `blocks` (`BlockType`), and so does the list.
     */
    protected function widthSection(): string
    {
        return 'blocks';
    }

    public function perPage(): int
    {
        return 20;
    }

    /**
     * The active block types, in the registry's order.
     */
    public function members(): array
    {
        return app(ContentTypes::class)->blocks();
    }

    /**
     * Every registered block type, switched-off ones too: their trash is still pruned.
     */
    public function prunableMembers(): array
    {
        return array_values(array_filter(app(ContentTypes::class)->all(), fn (ContentType $type): bool => $type instanceof BlockType));
    }

    public function memberFor(Model $record): ?Resource
    {
        $type = app(ContentTypes::class)->find((string) $record->getAttribute('type'));

        return $type instanceof BlockType && $type->isAvailable() ? $type : null;
    }

    /**
     * `memberFor()` reads the record's `type`.
     */
    public function memberColumns(): array
    {
        return ['type'];
    }

    public function scopeToMembers(Builder $query, array $members): void
    {
        $query->whereIn($query->qualifyColumn('type'), array_map(fn (Resource $member): string => $member->key(), $members));
    }

    /**
     * The narrowed type alone (the Type filter's value, when it is a type the user may view), else every type the
     * user may view.
     */
    public function listedMembers(HataUser $user, array $filters): array
    {
        $members = $this->allowedMembers('view', $user);
        $type = $filters['type'] ?? null;

        foreach ($members as $member) {
            if ($member->key() === $type) {
                return [$member];
            }
        }

        return $members;
    }

    /**
     * The title (with the language chips under it); the Type, Position, status, author and date columns are content's
     * registrations on `content.@blocks` and `content.*`. A block has no address line and no thumbnail.
     */
    public function table(): array
    {
        return [
            EntryTitleColumn::make('title')->view('hata::partials.admin.lists.columns.content.title')->label('hata::content.list.columns.title')->sortable(),
        ];
    }

    public function emptyStateHeading(): string
    {
        return 'hata::blocks.list.empty_state.heading';
    }

    public function emptyStateDescription(): string
    {
        return 'hata::blocks.list.empty_state.description';
    }

    /**
     * The light columns a block's row reads: its title and chips, its type (the member and the Type column), status,
     * author and dates; never the body, the fields, the SEO texts or the search index (the Position column is its own
     * subquery).
     *
     * @return list<string>
     */
    public function getTableSelect(): array
    {
        return [
            'id', 'entry_group_id', 'type', 'locale', 'author_id', 'title', 'slug', 'status', 'published_at',
            'created_at', 'updated_at', 'deleted_at',
        ];
    }

    /**
     * Newest first by the `date` column (published on, else made on), as the content lists.
     */
    public function defaultSort(): array
    {
        return ['date', 'desc'];
    }

    public function applyDefaultSort(Builder $query, string $direction): void
    {
        $model = $query->getModel();

        $query->orderBy(new ColumnsSql('coalesce(%s, %s)', [$model->qualifyColumn('published_at'), $model->qualifyColumn('created_at')]), $direction);
    }

    /**
     * A bulk action's refusal names the types: the blocks were kept because the role may not change records of them.
     */
    public function refusedMessage(int $count, string $line = 'hata::resources.messages.refused_many'): string
    {
        return trans_choice('hata::blocks.list.refused', $count);
    }

    /**
     * What "Empty the trash" covers: the trash of the listed types the user may delete from, in the list's language
     * or every one; the Position filter does not narrow it. Null when it reaches no type (the list offers no button).
     */
    public function emptyTrashScope(ListContext $context): ?string
    {
        $listed = array_map(fn (ContentType $type): string => $type->key(), $context->types);
        $user = auth()->user();
        $types = $user instanceof HataUser ? array_filter($this->trashMembers($user), fn (Resource $member): bool => in_array($member->key(), $listed, true)) : [];

        if ($types === []) {
            return null;
        }

        $labels = implode(', ', array_map(fn (Resource $member): string => $member->pluralModelLabel(), $types));
        $language = $context->locale !== null ? app(ContentLocales::class)->language($context->locale)->native : null;

        return $language === null
            ? __('hata::blocks.list.empty_scope_all', ['types' => $labels])
            : __('hata::blocks.list.empty_scope', ['types' => $labels, 'language' => $language]);
    }

    /**
     * The Blocks entry of the menu stays current on the forms of block types (`content/<type>/create`, `…/edit`).
     */
    public function activatesClusterMenu(Request $request): bool
    {
        $admin = app(Panels::class)->admin();

        return $request->routeIs($admin->routeName('content.create'), $admin->routeName('content.edit'))
            && app(ContentTypes::class)->find((string) $request->route('resource')) instanceof BlockType;
    }
}
