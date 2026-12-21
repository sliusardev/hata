<?php

namespace Hata\Actions;

use Hata\Actions\Concerns\ActsOnResourceRecords;
use Hata\Actions\Resources\DeleteRecord;
use Hata\Contracts\HataUser;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Resources\RecordTree;
use Illuminate\Database\Eloquent\Model;

/**
 * Delete (Filament's `DeleteAction`, `delete`): asks first naming the record, then `DeleteRecord`: into the trash on a
 * resource with one (the dialog says how many records below it go along), for good otherwise. When the resource
 * refuses this record (`Resource::deletionDenial()`) the dialog says why, with no Submit. For a user who may delete
 * the record. Not in a trash.
 */
class DeleteAction extends Action
{
    use ActsOnResourceRecords;

    /**
     * The denial of each record asked in this request (the dialog and the Submit ask it twice).
     *
     * @var array<string, string|null>
     */
    private array $denials = [];

    public static function getDefaultName(): ?string
    {
        return 'delete';
    }

    protected function setUp(): void
    {
        $this->icon('trash')
            ->color('danger')
            ->visible(self::outsideTrash())
            ->guard($this->allowsOnRecord('delete'))
            ->requiresConfirmation()
            ->modalHeading(fn (?ListContext $context): string => $this->trashes($context) ? 'hata::resources.trash.move_heading' : 'hata::resources.actions.delete_heading')
            ->modalDescription(function (Model $record, HataUser $user, ?ListContext $context): string {
                $refusal = $this->denial($record, $user, $context);

                if ($refusal !== null) {
                    return $refusal;
                }

                $title = (string) $this->getResource($context)?->getRecordTitle($record);
                $text = $this->trashes($context)
                    ? trans_choice('hata::resources.trash.move_confirm', (int) config('hata.content.trash_days'), ['title' => $title])
                    : (string) __('hata::resources.actions.delete_confirm', ['title' => $title]);
                $count = $this->trashes($context) ? $this->below($record, $context) : 0;

                return $count > 0 ? $text.' '.trans_choice('hata::resources.trash.with_descendants', $count) : $text;
            })
            ->modalSubmitActionLabel(fn (?ListContext $context): string => $this->trashes($context) ? 'hata::resources.trash.move' : 'hata::actions.delete')
            // why the record may not be deleted (`Resource::deletionDenial()`): the modal says so, with no Submit
            ->modalSubmitAction(fn (Model $record, HataUser $user, ?ListContext $context): bool => $this->denial($record, $user, $context) === null)
            ->action(static fn (Model $record, HataUser $user, ListContext $context): string => app(DeleteRecord::class)($record, $user, $context));
    }

    protected function trashes(?ListContext $context): bool
    {
        return $this->getResource($context)?->trashes() ?? false;
    }

    /**
     * How many records below this one in its tree go along (none on a flat resource).
     */
    protected function below(Model $record, ?ListContext $context): int
    {
        $resource = $this->getResource($context);

        return $resource === null ? 0 : count(RecordTree::for($resource)?->descendantKeys($record) ?? []);
    }

    private function denial(Model $record, HataUser $user, ?ListContext $context): ?string
    {
        $key = $record::class.'|'.$record->getKey();
        $resource = $this->getResource($context);

        if (array_key_exists($key, $this->denials)) {
            return $this->denials[$key];
        }

        return $this->denials[$key] = $resource === null ? null : app(DeleteRecord::class)->denial($user, $resource, $record);
    }
}
