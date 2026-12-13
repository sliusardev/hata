<?php

namespace Hata\Http\Controllers\Admin;

use Hata\Contracts\HataUser;
use Hata\Http\Controllers\Controller;
use Hata\Pages\Pages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * A cluster's own address (`<admin>/<cluster key>`, route `admin.clusters.<key>`; for a cluster with its own path
 * `<path>`, route `<cluster key>`; the key given as the route's default `cluster`): a redirect to the first of its
 * pages (`Pages::pagesOf()`, in the menu's order) the user may open, 403 when there is none. `admin.access`, where the
 * cluster requires it, is the route's middleware. No query beyond the permission checks the user's roles are already loaded for.
 */
class ClusterController extends Controller
{
    public function __invoke(Request $request, Pages $pages, string $cluster): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user instanceof HataUser, 403);

        foreach ($pages->pagesOf($cluster) as $entry) {
            if ($pages->allows($user, $entry)) {
                return redirect()->route($entry->route());
            }
        }

        abort(403);
    }
}
