<?php

namespace Hata\Http\Controllers\Admin;

use Hata\Contracts\HataUser;
use Hata\Hata;
use Hata\Http\Controllers\Controller;
use Hata\Pages\PageEntry;
use Hata\Pages\Pages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * A cluster's own address (`<panel path>/<cluster key>`, route `<panel id>.clusters.<key>`; for a cluster with its own
 * path `<path>`, route `<cluster key>`; the key given as the route's default `cluster`): a redirect to the first of its
 * pages and resources (`Pages::entriesOf()`, in the menu's order) in the current panel the user may open, 403 when
 * there is none.
 * Panel access, where the cluster requires it, is the route's middleware. No query beyond the permission checks the
 * user's roles are already loaded for.
 */
class ClusterController extends Controller
{
    public function __invoke(Request $request, Pages $pages, string $cluster): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user instanceof HataUser, 403);

        $panel = Hata::currentPanel();

        foreach ($pages->entriesOf($cluster) as $entry) {
            // in a panel, only its own pages and resources of the cluster (a cluster with its own path is in none)
            if ($panel !== null && ! ($entry instanceof PageEntry && ! $entry->underAdmin()) && ! in_array($panel->getId(), $entry->panelIds(), true)) {
                continue;
            }

            if ($entry->opensFor($user)) {
                return redirect()->to($entry->tabUrl($panel));
            }
        }

        abort(403);
    }
}
