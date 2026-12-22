<?php

namespace Hata\Jobs;

use Hata\Actions\Action;
use Hata\Contracts\HataUser;
use Hata\Exports\ExportRequest;
use Hata\Exports\Exports;
use Hata\Hata;
use Hata\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Writes a queued export (`ExportAction::queued()`) and tells its user in the bell, as that user and in their language:
 * the list's query and the site's scopes ask who is signed in. Tried once; a failure is told too.
 */
class ExportRecords implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    /**
     * @param  array<string, mixed>  $export  `ExportRequest::toArray()`
     */
    public function __construct(public array $export) {}

    public function handle(Exports $exports): void
    {
        $export = ExportRequest::fromArray($this->export);
        $user = $this->user();

        if ($user === null) {
            return;
        }

        $this->as($user, $export->locale, function () use ($exports, $export, $user): void {
            $resource = $exports->authorize($export, $user);
            $file = Str::ulid().'.'.$export->format->extension();
            $path = (string) tempnam(sys_get_temp_dir(), 'hata-export');

            try {
                $rows = $exports->write($export, $resource, $path);
                $stream = fopen($path, 'r');

                if ($stream === false || ! Storage::disk((string) config('hata.exports.disk'))->writeStream(Exports::FOLDER.'/'.$file, $stream)) {
                    throw new RuntimeException('The export could not be stored on the disk ['.config('hata.exports.disk').'].');
                }
            } finally {
                File::delete($path);
            }

            $days = max(1, (int) config('hata.exports.keep_days'));

            Notification::make()
                ->title(__('hata::exports.ready', ['list' => $resource->pluralModelLabel()]))
                ->body(trans_choice('hata::exports.ready_body', $rows))
                ->success()
                ->actions([
                    Action::make('download')->label('hata::exports.download')->url(URL::temporarySignedRoute('exports.file', now()->addDays($days), [
                        'file' => $file,
                        'user' => $export->userId,
                        'name' => $resource->getExporter()::getFileName($resource).'.'.$export->format->extension(),
                    ])),
                ])
                ->sendToDatabase($user);
        });
    }

    public function failed(?Throwable $exception): void
    {
        $user = $this->user();

        if ($user !== null) {
            $this->as($user, (string) $this->export['locale'], fn () => Notification::make()->title(__('hata::exports.failed'))->danger()->sendToDatabase($user));
        }
    }

    private function user(): (HataUser&Model)|null
    {
        $user = Hata::userModel()::query()->whereKey($this->export['userId'])->first();

        return $user instanceof HataUser ? $user : null;
    }

    /**
     * Runs the callback as the user, and leaves the worker as it was.
     */
    private function as(HataUser $user, string $locale, \Closure $callback): void
    {
        $before = Auth::user();
        $localeBefore = app()->getLocale();
        Auth::setUser($user);
        app()->setLocale($locale);

        try {
            $callback();
        } finally {
            app()->setLocale($localeBefore);
            $before !== null ? Auth::setUser($before) : Auth::forgetUser();
        }
    }
}
