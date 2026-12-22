<?php

namespace Hata\Inbox;

use Hata\Actions\Action;
use Hata\Hata;
use Hata\Models\InboxForm;
use Hata\Models\InboxMessage;
use Hata\Notifications\Notification;
use Hata\Support\Permissions\UsersWithPermission;
use Illuminate\Support\Facades\Log;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Puts a new message under the bell of everyone who may view messages.
 */
final class MessageBell
{
    /**
     * Once the response is sent, so the visitor waits for none of it. The form and the number only: a notification
     * outlives the message, and what a visitor wrote must go when the message is deleted.
     */
    public function ring(InboxForm $form, InboxMessage $message): void
    {
        if (! $form->notifies) {
            return;
        }

        [$name, $number, $id] = [$form->name, $message->number, $message->id];

        defer(function () use ($name, $number, $id): void {
            try {
                $url = Hata::panel('admin')->route('form-messages.edit', ['record' => $id], absolute: false);

                foreach (UsersWithPermission::query('form-messages.view')->get() as $user) {
                    $locale = $user->preferredLocale();

                    Notification::make()
                        ->title((string) __('hata::inbox.bell.title', locale: $locale))
                        ->body((string) __('hata::inbox.bell.body', ['form' => $name, 'number' => $number], $locale))
                        ->icon('inbox')
                        ->actions([Action::make('open')->label((string) __('hata::inbox.bell.open', locale: $locale))->url($url)->markAsRead()])
                        ->sendToDatabase($user);
                }
            } catch (Throwable $exception) {
                // never its text, which may quote the query
                Log::warning('A form message could not be put under the bell.', ['message' => $id, 'exception' => $exception::class]);
            }
        }, always: true);
    }
}
