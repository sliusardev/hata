<?php

namespace Hata\Http\Controllers;

use Hata\Contracts\HataUser;
use Hata\Exports\ExportFormat;
use Hata\Exports\Exports;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * The files of exports, at signed addresses that open for their own user alone.
 */
class ExportController extends Controller
{
    /**
     * Writes the export as it is downloaded: a CSV straight to the browser, an XLSX (a zip, complete only at its end)
     * through a temporary file.
     */
    public function show(Request $request, Exports $exports, string $token): Response
    {
        $user = $request->user();
        $export = $exports->find($token);
        abort_unless($user instanceof HataUser, 403);
        abort_if($export === null, 404);

        $resource = $exports->authorize($export, $user);
        app()->setLocale($export->locale);
        $name = $resource->getExporter()::getFileName($resource).'.'.$export->format->extension();
        $headers = ['Content-Type' => $export->format->contentType(), 'Cache-Control' => 'no-store, private', 'X-Accel-Buffering' => 'no'];
        set_time_limit(0);

        if ($export->format !== ExportFormat::Xlsx) {
            return response()->streamDownload(fn (): int => $exports->write($export, $resource, 'php://output'), $name, $headers);
        }

        $path = (string) tempnam(sys_get_temp_dir(), 'hata-export');
        $exports->write($export, $resource, $path);

        return response()->download($path, $name, $headers)->deleteFileAfterSend();
    }

    /**
     * A file a job wrote (`queued()`), until it is pruned.
     */
    public function file(Request $request, string $file): Response
    {
        abort_unless((string) $request->user()?->getAuthIdentifier() === $request->query('user'), 403);

        $disk = Storage::disk((string) config('hata.exports.disk'));
        abort_unless($disk->exists(Exports::FOLDER.'/'.$file), 404);

        return $disk->download(Exports::FOLDER.'/'.$file, (string) $request->query('name'), ['Cache-Control' => 'no-store, private']);
    }
}
