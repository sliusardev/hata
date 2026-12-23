<?php

namespace Hata\Forms\Components;

use Closure;
use Hata\Blocks\MenuLink;
use Hata\Contracts\HataUser;
use Hata\Resources\Resource;
use Hata\Resources\ResourceKind;
use Hata\Resources\Resources;
use Hata\Rules\LinkTargets;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Validation\Rule;

/**
 * One link: a record (by its group of translations), the home page, a type's list, a URL or a record of a resource
 * with public pages (`MenuLink`). Stored as `array{kind, group?, type?, url?, resource?, record?}`, or null when none
 * is chosen. Drawn with the link editor a menu item uses, so it may be a sub-field of a repeater's rows (a slide's
 * link).
 */
class Link extends Field
{
    public function rulesAt(string $attribute): array
    {
        return self::linkRules($attribute, $this->isRequired, new LinkTargets);
    }

    public function validationRules(): array
    {
        return [$this->isRequired ? 'required' : 'nullable', 'array', ...$this->addedRules()];
    }

    /**
     * The rules of a link at an attribute, shared with the menu items: the kind, and the target its kind needs (a
     * record's group of an active routable type, a type with a list, an allowed URL, a resource with public pages and
     * one of its records). `$targets` is one rule for every link of a validation, so the groups load in one query and
     * the records in one per resource.
     *
     * @return array<string, list<mixed>>
     */
    public static function linkRules(string $attribute, bool $required, LinkTargets $targets): array
    {
        return [
            $attribute => [$required ? 'required' : 'nullable', 'array'],
            "{$attribute}.kind" => [$required ? 'required' : 'nullable', 'string', Rule::in(MenuLink::KINDS)],
            "{$attribute}.group" => ["exclude_unless:{$attribute}.kind,".MenuLink::KIND_ENTRY, 'required', $targets],
            "{$attribute}.type" => ["exclude_unless:{$attribute}.kind,".MenuLink::KIND_LIST, 'required', 'string', Rule::in(array_keys(self::listTypes(registered: true)))],
            "{$attribute}.url" => ["exclude_unless:{$attribute}.kind,".MenuLink::KIND_URL, 'required', 'string', 'max:'.MenuLink::MAX_URL, self::urlRule()],
            "{$attribute}.resource" => ["exclude_unless:{$attribute}.kind,".MenuLink::KIND_RECORD, 'required', $targets],
            "{$attribute}.record" => ["exclude_unless:{$attribute}.kind,".MenuLink::KIND_RECORD, 'required', $targets],
        ];
    }

    /**
     * The resources a `record` link may name: those with public pages, by key, in the order they registered; not
     * content's types, whose records an `entry` link names. In memory.
     *
     * @return array<string, resource>
     */
    public static function linkableResources(): array
    {
        $resources = [];

        foreach (app(Resources::class)->publicResources() as $resource) {
            if ($resource->kind() !== ResourceKind::Content) {
                $resources[$resource->key()] = $resource;
            }
        }

        return $resources;
    }

    /**
     * The linkable resources (`linkableResources()`) the user may `view`, whose records the picker lists: the editor
     * offers the kind only when there is one. In memory.
     *
     * @return array<string, resource>
     */
    public static function viewableResources(mixed $user): array
    {
        return $user instanceof HataUser
            ? array_filter(self::linkableResources(), fn (Resource $resource): bool => $resource->allows('view', $user))
            : [];
    }

    /**
     * What a `list` link may name: the active content types, then the other public resources, with a list at their
     * base in a language of the site (in `$locale` only, when given).
     *
     * @return array<string, resource>
     */
    public static function listTypes(?string $locale = null, bool $registered = false): array
    {
        $locales = $locale !== null ? [$locale] : app(ContentLocales::class)->codes();
        $types = [];
        $registry = app(ContentTypes::class);

        foreach ([...$registered ? $registry->registeredRoutable() : $registry->routable(), ...self::linkableResources()] as $type) {
            if (array_any($locales, fn (string $code): bool => $type->listUrl($code) !== null)) {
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
     * @return array{kind: string, group?: int, type?: string, url?: string, resource?: string, record?: int|string}|null
     */
    public function toStorage(mixed $formValue): mixed
    {
        return MenuLink::from($formValue)?->toArray();
    }

    /**
     * @return array{kind: string, group: int|null, type: string, url: string, resource: string, record: int|string|null}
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

    public function links(mixed $value): array
    {
        $link = MenuLink::from($value);

        return $link === null ? [] : [$link];
    }

    /**
     * The theme settings page has no record picker.
     */
    public function usableInThemeSettings(): bool
    {
        return false;
    }
}
