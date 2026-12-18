<?php

namespace Hata\Support\PublicSite;

use Closure;
use Hata\Contracts\HataUser;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\Registry;
use Hata\Support\Admin\Registry\TargetedRegistry;

/**
 * The shared base of the public side's targeted registries (`PublicViewData`, `PublicMetaHooks`): hooks aimed at the
 * pages of every content type (`content.*`), a group or one type (`content.@records`, `content.posts`), every
 * resource (`resources.*`) or one (`resources.equipment`), or a module's source (`shop.*`, `shop.products`). A hook is
 * `add(key, closure)` or `add(new PublicHook(...))`; keys, order, `remove()` and `modify()` behave as in the admin's
 * targeted registries. A page reads its target's hooks only when some hook was added (`isEmpty()`), so the registries
 * cost nothing on a site that uses none.
 *
 * @extends TargetedRegistry<PublicHookRegistry>
 */
abstract class PublicHooks extends TargetedRegistry
{
    /**
     * The admin's plain targets (`profile`, `register`) are no public pages.
     */
    public const PLAIN_TARGETS = [];

    public function entryFrom(string $key, ?Closure $callback): ?Entry
    {
        if ($callback === null) {
            return parent::entryFrom($key, $callback);
        }

        return new PublicHook($key, $callback);
    }

    /**
     * The hooks of a target this visitor gets, in order: a hook without a permission runs for everyone, one with a
     * permission (an ability, or a `Closure(HataUser): bool`) only for a signed-in user it allows (a toolbar for
     * editors). None, and nothing read, without a call on any target.
     *
     * @return list<PublicHook>
     */
    public function hooksFor(string $target): array
    {
        if ($this->isEmpty()) {
            return [];
        }

        $registry = $this->resolve($target);
        $viewer = null;

        return array_values(array_filter($registry->all(), function (PublicHook $hook) use ($registry, &$viewer): bool {
            if ($hook->permission === null) {
                return true;
            }

            $viewer ??= auth()->user() ?? false;

            return $viewer instanceof HataUser && $registry->allows($viewer, $hook);
        }));
    }

    /**
     * Content's and the resources' chains as in the admin; a module source's `<source>.<key>` is `<source>.*`, then
     * itself.
     */
    public function chain(string $target): array
    {
        if (str_starts_with($target, 'content.') || str_starts_with($target, 'resources.')) {
            return parent::chain($target);
        }

        [$source, $rest] = explode('.', $target, 2) + [1 => '*'];

        return $rest === '*' ? [$target] : ["{$source}.*", $target];
    }

    /**
     * A relation manager has no public pages.
     */
    protected function readsRelationTargets(): bool
    {
        return false;
    }

    protected function validTarget(string $target): bool
    {
        return parent::validTarget($target) || preg_match('/\A[a-z0-9-]+\.(\*|[a-z0-9][a-z0-9_-]*)\z/', $target) === 1;
    }

    protected function validTargets(): string
    {
        return parent::validTargets().', <source>.* or <source>.<key>';
    }

    protected function newRegistry(): Registry
    {
        return new PublicHookRegistry($this->name());
    }
}
