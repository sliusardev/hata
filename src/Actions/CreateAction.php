<?php

namespace Hata\Actions;

use Hata\Actions\Concerns\ActsOnResourceRecords;
use Hata\Contracts\HataUser;
use Hata\Support\Admin\Lists\ListContext;

/**
 * Create (Filament's `CreateAction`, `create`): on a resource's list, a primary button to its create page, for a user
 * who may create (the list's language and tab carried along as the page asks). A relation manager's opens its form in
 * a slide-over instead (`RelationManager`).
 */
class CreateAction extends Action
{
    use ActsOnResourceRecords;

    public static function getDefaultName(): ?string
    {
        return 'create';
    }

    protected function setUp(): void
    {
        $this->icon('plus')
            ->button()
            ->color('primary')
            ->label(fn (?ListContext $context): ?string => $this->ownLabelLine() ?? $this->getResource($context)?->createLabel())
            ->url(fn (?ListContext $context): string => (string) $this->getResource($context)?->getUrl('create'))
            ->guard(function (HataUser $user, ?ListContext $context): bool {
                $resource = $this->getResource($context);

                return $resource !== null && $resource->hasPage('create') && $resource->allows('create', $user);
            });
    }
}
