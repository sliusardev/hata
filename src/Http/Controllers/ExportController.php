<?php

namespace Hata\Http\Controllers;

use Closure;
use Hata\Contracts\HataUser;
use Hata\Exports\ExportFormat;
use Hata\Exports\Exports;
use Hata\Panels\Panels;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Routing\Router;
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
        $export = $exports->find($token);
        abort_if($export === null, 404);

        return $this->inPanel($request, $export->panel, function () use ($request, $exports, $export): Response {
            $resource = $exports->authorize($export, $this->user($request));
            app()->setLocale($export->locale);
            $name = $resource->getExporter()::getFileName($resource).'.'.$export->format->extension();
            $headers = ['Content-Type' => $export->format->contentType(), 'Cache-Control' => 'no-store, private', 'X-Accel-Buffering' => 'no'];
            set_time_limit(0);

            if ($export->format !== ExportFormat::Xlsx) {
                return response()->streamDownload(fn (): int => $exports->write($export, $resource, 'php://output'), $name, $headers);
            }

            return response()->download($exports->writeFile($export, $resource)[0], $name, $headers)->deleteFileAfterSend();
        });
    }

    /**
     * A file a job wrote (`queued()`), until it is pruned, for its user while the list and its export are still theirs.
     */
    public function file(Request $request, Exports $exports, string $file): Response
    {
        [$panel, $resource] = [$request->string('panel')->value(), $request->string('resource')->value()];

        return $this->inPanel($request, $panel, function () use ($request, $exports, $file, $panel, $resource): Response {
            $exports->authorizeList($panel, $resource, $request->string('user')->value(), $this->user($request));

            $disk = Storage::disk((string) config('hata.exports.disk'));
            abort_unless($disk->exists(Exports::FOLDER.'/'.$file), 404);

            return $disk->download(Exports::FOLDER.'/'.$file, $request->string('name')->value(), ['Cache-Control' => 'no-store, private']);
        });
    }

    private function user(Request $request): HataUser
    {
        $user = $request->user();
        abort_unless($user instanceof HataUser, 403);

        return $user;
    }

    /**
     * Runs the callback behind the panel's own `authMiddleware()` (an address limit, say), which these shared addresses
     * do not have on their routes.
     *
     * @param  Closure(): Response  $callback
     */
    private function inPanel(Request $request, string $id, Closure $callback): Response
    {
        $panel = app(Panels::class)->find($id);
        abort_if($panel === null, 403);

        return app(Pipeline::class)->send($request)
            ->through(app(Router::class)->resolveMiddleware($panel->getAuthMiddleware()))
            ->then($callback);
    }
}
