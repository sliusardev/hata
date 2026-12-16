<?php

namespace Hata\Support\Resources;

use Closure;
use Hata\Contracts\HataUser;
use Hata\Resources\Resource;
use Hata\Resources\ResourceGroup;

/**
 * The members of each resource group that allow an action to a user, kept for the request (scoped): a list asks
 * the same question for its abilities, its tabs, its bulk bar and its create control, and each answer walks every
 * member's permission.
 */
final class ResourceGroupAccess
{
    /**
     * @var array<string, list<\Hata\Resources\Resource>>
     */
    private array $allowed = [];

    /**
     * @param  Closure(): list<\Hata\Resources\Resource>  $resolve
     * @return list<\Hata\Resources\Resource>
     */
    public function remember(ResourceGroup $group, string $action, HataUser $user, Closure $resolve): array
    {
        $key = $group->key().'|'.$action.'|'.spl_object_id($user).'|'.$user->getAuthIdentifier();

        return $this->allowed[$key] ??= $resolve();
    }
}
