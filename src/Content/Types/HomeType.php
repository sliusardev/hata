<?php

namespace Hata\Content\Types;

use Hata\Content\ContentType;
use Hata\Contracts\HataUser;
use Hata\Models\Entry;
use Hata\Notifications\Notification;
use Hata\Support\Content\HomePage;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Resources\RootPathLock;
use Hata\Themes\Themes;
use Hata\Themes\ThemeViews;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use WeakMap;

/**
 * The site's home page: one record per content language, the records one group of translations, edited from the
 * "Home page" menu item (no list: the type's list address opens the form, `getListRedirectUrl()`) and drawn at `/`.
 * It has no address of its own (`routable()` false: no base, no slug, no parent, not in the sitemap's record lines,
 * the link pickers or the menus), no create or delete permission (`permissionActions()`: creating a language's home
 * is an edit of the home) and no trash. Registered from `config('hata.content.home')`, never from `content.types`;
 * a site subclasses it there to give the home its own fields (`fields()`), template and public data.
 */
class HomeType extends ContentType
{
    public const string KEY = 'home';

    /**
     * The cache lock every home create takes (its first record included, when there is no row to lock yet).
     */
    public const string CREATE_LOCK = 'hata:home-create';

    /**
     * How long a create waits for another create's lock before it is refused, in seconds.
     */
    public int $lockWaitSeconds = 5;

    /**
     * The records whose group `beforeCreate()` chose (the type's group, the record having none), so `afterCreate()`
     * touches it as a new translation's is.
     *
     * @var WeakMap<Model, true>|null
     */
    private ?WeakMap $joined = null;

    public function translationPrefix(): string
    {
        return 'hata::';
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function navigationIcon(): string
    {
        return 'home';
    }

    /**
     * Before every content type's item in the menu's content group.
     */
    public function navigationSort(): int
    {
        return 50;
    }

    public function hierarchical(): bool
    {
        return false;
    }

    public function base(string $locale): ?string
    {
        return null;
    }

    /**
     * No address of its own: `/` is the home chain's (`HomePage`), not a record address.
     */
    public function routable(): bool
    {
        return false;
    }

    /**
     * "View on site" of a public home record: the home address in its language (`/` or `/<prefix>`); none for a home
     * that is not public there (a draft has no preview: the address draws the plain home). No query.
     */
    public function getPublicUrl(Model $record, ?string $locale = null): ?string
    {
        $locales = app(ContentLocales::class);

        return $record instanceof Entry && $record->isPublic() && $locales->isActive($record->locale) && app(HomePage::class)->isHatasIn($record->locale)
            ? $locales->route('home', [], $record->locale)
            : null;
    }

    /**
     * The home record's address (`Entry::url()`, `Resources::urlOf()`): the home address in its language (`/` or
     * `/<prefix>`), public or not, and also where the site's own route for `/` draws the language's home (the address
     * is still `/`). No query.
     */
    public function recordUrl(Entry $record, bool $absolute = true): string
    {
        return app(ContentLocales::class)->route('home', [], $record->locale, $absolute);
    }

    /**
     * The home record has templates of its own: the files of the theme's `home/` folder (templateOptions()).
     */
    public function hasTemplates(): bool
    {
        return true;
    }

    /**
     * The home's templates: the `home/<key>.blade.php` files of the theme in use (its folder read, never its code),
     * not the manifest's `templates`, labelled from the key. Listed once per request (`ThemeViews::homeTemplates()`).
     *
     * @return array<string, string>
     */
    protected function templateOptions(): array
    {
        $theme = app(Themes::class)->current();

        return $theme === null ? [] : app(ThemeViews::class)->homeTemplates($theme);
    }

    /**
     * The template the public home record is drawn with, chosen in code: a key whose `home/<key>.blade.php` the theme
     * in use has heads the record's chain, before the editor's choice (code wins); a key the theme lacks, or a value
     * that is not a key, is skipped. Null (the default) leaves the editor's choice, then `home.blade.php`.
     */
    public function template(Model $record): ?string
    {
        return null;
    }

    /**
     * The template `/` is drawn with in a language whose home is not public there (a draft, a scheduled record, or no
     * record in the language while another language has one): a key whose `home/unpublished/<key>.blade.php` the
     * theme in use has. Null (the default), a key the theme lacks or a value that is not a key falls back to
     * `home/unpublished/default.blade.php`, then `home.blade.php` (`$record` null), then Hata's plain home. Gets the
     * language only: no query.
     */
    public function unpublishedTemplate(string $locale): ?string
    {
        return null;
    }

    /**
     * On while it is configured: it has no switch in Site settings → Content types.
     */
    public function required(): bool
    {
        return true;
    }

    /**
     * @return list<string>
     */
    public function permissionActions(): array
    {
        return ['view', 'edit'];
    }

    /**
     * Creating a language's home is an edit of the home (`home.edit`); a home record is never deleted nor trashed
     * (a super-admin neither): a language's home is hidden by making it a draft.
     */
    public function can(string $action, HataUser $user, ?Model $record = null): bool
    {
        return match ($action) {
            'create' => parent::can('edit', $user),
            'delete', 'restore', 'forceDelete' => false,
            default => parent::can($action, $user, $record),
        };
    }

    /**
     * `home.edit` stands for `create` wherever the permission is named (the authors a new record may take).
     */
    public function permission(string $action): string
    {
        return parent::permission($action === 'create' ? 'edit' : $action);
    }

    /**
     * The homes stay one group: no unlink, no link to another record, no move to another language.
     */
    public function allowsTranslationRegrouping(): bool
    {
        return false;
    }

    /**
     * A home record is never deleted, trashed or restored, whatever the user (`Gate` refuses it too).
     */
    public function removesRecords(): bool
    {
        return false;
    }

    public function deletionDenial(Model $record, HataUser $user): ?string
    {
        return (string) __('hata::content.form.home_undeletable');
    }

    /**
     * Every home record of the type is in the menu item's one form, by language.
     */
    public function getRecordTitle(Model $record): string
    {
        return $this->pluralModelLabel();
    }

    /**
     * The form has no list to go back to.
     */
    public function formBackLabel(): ?string
    {
        return null;
    }

    /**
     * The list's address answers with the form, in the language of `?locale=` (a switched-on content language; the
     * list's language filter; else the default one): that language's record's edit page, else, for a user who may
     * create it, the create page of that language, a translation of the type's group when it has a record (`?from=`),
     * so nothing is written before the first Save. A user who may only view goes to another language's record (its
     * form read-only), else to the dashboard with a toast. One query (the type's records' keys and languages, the
     * trash counted as `beforeCreate()` counts it).
     *
     * @param  array<string, string>  $query
     */
    public function getListRedirectUrl(array $query = []): ?string
    {
        $locales = app(ContentLocales::class);
        $requested = request()->query('locale');
        $requested = is_string($requested) && $requested !== '' ? $requested : ($query['locale'] ?? '');
        $locale = $locales->isActive($requested) ? $requested : $locales->defaultCode();

        $records = Entry::withTrashed()->ofType($this->key())->orderBy('id')->get(['id', 'locale']);
        $own = $records->firstWhere('locale', $locale);

        if ($own !== null) {
            return $this->getUrl('edit', ['record' => $own->id]);
        }

        $source = $records->firstWhere('locale', $locales->defaultCode()) ?? $records->first();
        $user = auth()->user();

        if ($user instanceof HataUser && ! $this->allows('create', $user)) {
            if ($source !== null) {
                return $this->getUrl('edit', ['record' => $source->id]);
            }

            Notification::make()->title(__('hata::content.form.home_missing'))->danger()->send();

            return $this->panel()->route('dashboard');
        }

        return $this->getUrl('create', array_filter(['locale' => $locale, 'from' => $source?->id]));
    }

    /**
     * One home per language, the homes one group: under the create lock (`CREATE_LOCK`, a cache lock: there may be no
     * row to lock yet) and a lock on the type's rows, both held to the save's end, a language
     * that has one is refused (`locale`), and a new record without a group joins the type's. Its slug and path are the
     * type's key (no address: the columns are required, and the `(type, locale, path)` index then holds one home per
     * language in the database too). One query.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException keyed `locale`
     */
    public function beforeCreate(Model $record, array $data): void
    {
        if ($record instanceof Entry) {
            $this->holdCreateLock($record);

            $homes = Entry::withTrashed()->ofType($this->key())->orderBy('id')->lockForUpdate()->get(['id', 'entry_group_id', 'locale']);

            if ($homes->contains('locale', $record->locale)) {
                throw ValidationException::withMessages(['locale' => __('hata::content.form.home_exists')]);
            }

            $group = $homes->first()?->entry_group_id;

            if ($record->getAttribute('entry_group_id') === null && $group !== null) {
                $record->setAttribute('entry_group_id', $group);
                $this->joined ??= new WeakMap;
                $this->joined[$record] = true;
            }

            $record->setAttribute('slug', $this->key());
            $record->setAttribute('path', $this->key());
        }

        parent::beforeCreate($record, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function afterCreate(Model $record, array $data): void
    {
        if ($record instanceof Entry && isset($this->joined[$record])) {
            unset($this->joined[$record]);
            $record->touchTranslationGroup($record->entry_group_id);
        }

        parent::afterCreate($record, $data);
    }

    /**
     * Takes `CREATE_LOCK` until the transaction of the record's connection ends, so two first homes in two languages
     * never start two groups.
     *
     * @throws ValidationException keyed `locale` when another create holds it longer than `$lockWaitSeconds`
     */
    private function holdCreateLock(Entry $record): void
    {
        $lock = Cache::lock(self::CREATE_LOCK, RootPathLock::SECONDS);

        try {
            $lock->block($this->lockWaitSeconds);
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['locale' => __('hata::content.form.home_busy')]);
        }

        $connection = $record->getConnection();

        if ($connection->transactionLevel() === 0) {
            $lock->release();

            return;
        }

        $connection->afterCommit(fn () => $lock->release());
        $connection->afterRollBack(fn () => $lock->release());
    }
}
