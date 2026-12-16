<?php

namespace Hata\Actions\Resources;

use DateTimeInterface;
use Hata\Contracts\HataUser;
use Hata\Enums\EntryStatus;
use Hata\Exceptions\ProtectedActionException;
use Hata\Resources\Resource;
use Hata\Resources\ResourceGroup;
use Hata\Support\Admin\Lists\ListContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Publishes a record of a `Publishable` resource, or takes it off the site, without opening its form, as content's
 * `SetEntryStatus` does: publishing a record with no date, or with a date still ahead, dates it now (it goes live at
 * once); taking it off keeps the date for the next time. Nothing else of the record changes (only the status, the date and
 * `updated_at` are written, through the model's `save()`, so its own events run; the resource's `beforeSave()` and
 * `afterSave()` hooks are the form's, not run here). Needs `edit` on the record.
 *
 * As a list's handler it is Hata's row and bulk `publish` (`PublishRecord`) and `unpublish` (`UnpublishRecord`) on
 * every publishing resource's list (`resources.*`), each of which names the status it sets.
 */
class SetRecordStatus
{
    /**
     * The status the list's handler sets: `PublishRecord`'s and `UnpublishRecord`'s.
     */
    protected ?EntryStatus $listStatus = null;

    /**
     * As a list's handler: sets the status of the record, or of each of the selected records, and says what it did.
     * A selected record the user may not edit is kept and counted, and the message names both counts. On a group's
     * list each goes through its member (`recordResource()`), and the group words the refusal (`refusedMessage()`).
     *
     * @param  Model|Collection<int, Model>  $records
     *
     * @throws AuthorizationException when the list is not a publishing resource's, or the user may not edit the one record
     * @throws ProtectedActionException when none of the selected records could be changed
     */
    public function __invoke(Model|Collection $records, HataUser $actor, ListContext $context): string
    {
        $resource = $context->resource ?? throw new AuthorizationException;
        $status = $this->listStatus ?? throw new LogicException('The status the list sets is named by PublishRecord or UnpublishRecord.');
        $verb = $status === EntryStatus::Published ? 'published' : 'unpublished';

        if ($records instanceof Model) {
            $this->handle($actor, $resource, $records, $status);

            return (string) __("hata::resources.messages.{$verb}", ['title' => $resource->getRecordTitle($records)]);
        }

        $changed = 0;
        $refused = 0;

        foreach ($records as $record) {
            try {
                $this->handle($actor, $resource, $record, $status);
                $changed++;
            } catch (AuthorizationException) {
                $refused++;
            }
        }

        if ($changed === 0 && $refused > 0) {
            throw new ProtectedActionException(ResourceGroup::refusal($resource, 'hata::resources.messages.status_refused_many', $refused));
        }

        $message = trans_choice("hata::resources.messages.{$verb}_many", $changed);

        return $refused === 0 ? $message : $message.' '.ResourceGroup::refusal($resource, 'hata::resources.messages.status_refused_many', $refused);
    }

    /**
     * @throws AuthorizationException when the resource does not publish or its form does not set the publication (`publishesInForm()`), the user may not edit the record (none may on a read-only resource), the record is in the trash, or no member of a group owns it
     */
    public function handle(HataUser $actor, Resource $resource, Model $record, EntryStatus $status): void
    {
        // a group's record is changed through its member, with the member's rules
        $resource = $resource->recordResource($record);

        if (! $resource->publishes() || ! $resource->publishesInForm() || ! $record instanceof ($resource::getModel()) || ! $resource->allows('edit', $actor, $record)) {
            throw new AuthorizationException;
        }

        if (method_exists($record, 'trashed') && $record->trashed()) {
            throw ProtectedActionException::because('hata::resources.translations.trashed');
        }

        $values = ['status' => $status];
        $date = $record->getAttribute('published_at');

        if ($status === EntryStatus::Published && (! $date instanceof DateTimeInterface || $date > now())) {
            $values['published_at'] = now();
        }

        $record->forceFill($values)->save();
    }
}
