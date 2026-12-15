<?php

namespace Hata\Content\Types;

use Hata\Content\ContentType;
use Hata\Contracts\HataUser;
use Hata\Models\Entry;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Database\Eloquent\Model;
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
     * The theme's templates still apply to the home record.
     */
    public function hasTemplates(): bool
    {
        return true;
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
     * list's language filter; else the default one): that language's record's edit page, else the create page of that
     * language, a translation of the type's group when it has a record (`?from=`), so nothing is written before the
     * first Save. One query (the type's records' keys and languages).
     *
     * @param  array<string, string>  $query
     */
    public function getListRedirectUrl(array $query = []): ?string
    {
        $locales = app(ContentLocales::class);
        $requested = request()->query('locale');
        $requested = is_string($requested) && $requested !== '' ? $requested : ($query['locale'] ?? '');
        $locale = $locales->isActive($requested) ? $requested : $locales->defaultCode();

        $records = Entry::query()->ofType($this->key())->orderBy('id')->get(['id', 'locale']);
        $own = $records->firstWhere('locale', $locale);

        if ($own !== null) {
            return $this->getUrl('edit', ['record' => $own->id]);
        }

        $source = $records->firstWhere('locale', $locales->defaultCode()) ?? $records->first();

        return $this->getUrl('create', array_filter(['locale' => $locale, 'from' => $source?->id]));
    }

    /**
     * One home per language, the homes one group: under a lock on the type's rows (held to the save's end), a language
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
}
