<?php

namespace Hata\Http\Controllers\Admin;

use Hata\Http\Controllers\Controller;
use Hata\Models\Entry;
use Hata\Support\Content\BlockType;
use Hata\Support\Content\ContentTypes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BlocksController extends Controller
{
    /**
     * Where the menu's "Blocks" entry leads: the list of the first active block type the user may list. 404 while
     * every block type is off, 403 when the user may list none of them.
     */
    public function __invoke(Request $request, ContentTypes $types): RedirectResponse
    {
        $blockTypes = $types->blocks();

        abort_if($blockTypes === [], 404);

        $first = array_find($blockTypes, fn (BlockType $type): bool => (bool) $request->user()?->can('viewAny', [Entry::class, $type->key()]));

        abort_if($first === null, 403);

        return redirect()->route('admin.content.index', ['type' => $first->key()]);
    }
}
