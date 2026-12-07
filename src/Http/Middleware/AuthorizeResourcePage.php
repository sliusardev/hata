<?php

namespace Hata\Http\Middleware;

use Closure;
use Hata\Contracts\AdminUser;
use Hata\Resources\Resources;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards a page a resource replaces (`Resource::pages()`) with the resource's permissions, as Hata's own page checks
 * them, so a site's component holds them even when it extends neither `ResourceListPage` nor `ResourceFormPage`:
 * `index` opens with any of `view`, `edit` and `create`; `create` with `create`; `edit` with `view` on the record
 * (read within the resource's `query()`, 404 when it is not there), as Hata's edit page opens read-only with `view`.
 * Only the replaced routes carry it, so Hata's own pages pay nothing; the edit check reads the record once. Livewire
 * runs it again on the component's update requests (a persistent middleware), against the page's own address.
 */
class AuthorizeResourcePage
{
    public function handle(Request $request, Closure $next, string $page): Response
    {
        $resource = app(Resources::class)->find((string) $request->route('resource')) ?? abort(404);
        $user = $request->user();

        abort_unless($user instanceof AdminUser, 403);

        $allowed = match ($page) {
            'index' => array_any(['view', 'edit', 'create'], fn (string $action): bool => $resource->allows($action, $user)),
            'create' => $resource->allows('create', $user),
            'edit' => $resource->allows('view', $user, $resource->query($resource->newModel()->newQuery())->whereKey($request->route('record'))->first() ?? abort(404)),
            default => false,
        };

        abort_unless($allowed, 403);

        return $next($request);
    }
}
