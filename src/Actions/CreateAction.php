<?php

namespace Hata\Actions;

use Hata\Actions\Concerns\ActsOnResourceRecords;
use Hata\Actions\Concerns\OpensRelationDialog;
use Hata\Contracts\HataUser;
use Hata\Support\Admin\Lists\ListContext;

/**
 * Create (Filament's `CreateAction`, `create`): on a resource's list, a primary button to its create page, for a user
 * who may create (the list's language and tab carried along as the page asks). A relation manager's opens its form in
 * a slide-over instead (`relationDialog()`), or links to the related resource's create page in its pages mode.
 */
class CreateAction extends Action
{
    use ActsOnResourceRecords;
    use OpensRelationDialog;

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
