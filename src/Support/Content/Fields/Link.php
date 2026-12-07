<?php

namespace Hata\Support\Content\Fields;

use Closure;
use Hata\Blocks\MenuLink;
use Hata\Rules\LinkedEntryGroup;
use Hata\Support\Content\ContentType;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Validation\Rule;

/**
 * One link: a record (by its group of translations), the home page, a type's list or a URL (`MenuLink`). Stored as
 * `array{kind, group?, type?, url?}`, or null when none is chosen. Drawn with the link editor a menu item uses, so it
 * may be a sub-field of a repeater's rows (a slide's link).
 */
class Link extends Field
{
    public function rulesAt(string $attribute): array
    {
        return self::linkRules($attribute, $this->isRequired, new LinkedEntryGroup);
    }

    public function rules(): array
    {
        return [$this->isRequired ? 'required' : 'nullable', 'array', ...$this->addedRules];
    }

    /**
     * The rules of a link at an attribute, shared with the menu items: the kind, and the target its kind needs (a
     * record's group of an active routable type, a type with a list, an allowed URL). `$groups` is one rule for every
     * link of a validation, so their groups load in one query.
     *
     * @return array<string, list<mixed>>
     */
    public static function linkRules(string $attribute, bool $required, LinkedEntryGroup $groups): array
    {
        return [
            $attribute => [$required ? 'required' : 'nullable', 'array'],
            "{$attribute}.kind" => [$required ? 'required' : 'nullable', 'string', Rule::in(MenuLink::KINDS)],
            "{$attribute}.group" => ["exclude_unless:{$attribute}.kind,".MenuLink::KIND_ENTRY, 'required', $groups],
            "{$attribute}.type" => ["exclude_unless:{$attribute}.kind,".MenuLink::KIND_LIST, 'required', 'string', Rule::in(array_keys(self::listTypes(registered: true)))],
            "{$attribute}.url" => ["exclude_unless:{$attribute}.kind,".MenuLink::KIND_URL, 'required', 'string', 'max:'.MenuLink::MAX_URL, self::urlRule()],
        ];
    }

    /**
     * The types a `list` link may name: the active ones with a list at their base in a language of the site (in
     * `$locale` only, when given).
     *
     * @return array<string, ContentType>
     */
    public static function listTypes(?string $locale = null, bool $registered = false): array
    {
        $locales = $locale !== null ? [$locale] : app(ContentLocales::class)->codes();
        $types = [];
        $registry = app(ContentTypes::class);

        foreach ($registered ? $registry->registeredRoutable() : $registry->routable() as $type) {
            if (array_any($locales, fn (string $code): bool => $type->hasList($code))) {
                $types[$type->key()] = $type;
            }
        }

        return $types;
    }

    private static function urlRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || ! MenuLink::isAllowedUrl($value)) {
                $fail('hata::content.form.link.url_invalid')->translate();
            }
        };
    }

    /**
     * @return array{kind: string, group?: int, type?: string, url?: string}|null
     */
    public function toStorage(mixed $formValue): mixed
    {
        return MenuLink::from($formValue)?->toArray();
    }

    /**
     * @return array{kind: string, group: int|null, type: string, url: string}
     */
    public function toForm(mixed $stored): mixed
    {
        return MenuLink::formValue(MenuLink::from($stored));
    }

    public function view(): string
    {
        return 'link';
    }

    public function holdsLinks(): bool
    {
        return true;
    }

    public function linkGroups(mixed $value): array
    {
        $link = MenuLink::from($value);

        return $link?->kind === MenuLink::KIND_ENTRY ? [(int) $link->group] : [];
    }

    /**
     * The theme settings page has no record picker.
     */
    public function usableInThemeSettings(): bool
    {
        return false;
    }
}
