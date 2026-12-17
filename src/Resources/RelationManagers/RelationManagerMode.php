<?php

namespace Hata\Resources\RelationManagers;

use Hata\Forms\Components\MenuItems;
use Hata\Forms\Components\Relationships\HasManyRepeater;
use Hata\Resources\Resource;
use Hata\Resources\ResourceForm;
use Hata\Support\Admin\Forms\FormCards;

/**
 * Where a relation manager creates and edits its records, decided once per manager (`RelationManager::mode()`):
 *
 * 1. the manager declares `form()` → `Modal`, with that form;
 * 2. else, with a related resource: `Pages` (its own create and edit pages, `?return=` back to the parent) when it is
 *    translatable, publishes, has a public address, its form has tabs or fields sent `aside()`, or holds what only its
 *    form page saves (a relationship `Repeater`, `MenuItems`, form cards on its target); else `Modal` with its form;
 * 3. else `None`: no create and no edit (attach and detach still work).
 *
 * `protected static ?string $mode = 'modal'|'pages'` forces one: pages needs a related resource, a forced modal over
 * a translatable resource is refused (`RelationManagerRegistry`).
 */
enum RelationManagerMode: string
{
    case Modal = 'modal';
    case Pages = 'pages';
    case None = 'none';

    /**
     * The mode the rules choose (code only, no query).
     */
    public static function decide(?Resource $related, bool $declaresForm): self
    {
        if ($declaresForm) {
            return self::Modal;
        }

        if ($related === null) {
            return self::None;
        }

        return self::needsPages($related) ? self::Pages : self::Modal;
    }

    /**
     * Why the related resource's records need its pages, or false when its form fits a dialog.
     */
    public static function needsPages(Resource $related): bool
    {
        // a group's records are each its member's: their pages
        if ($related->isGroup()) {
            return true;
        }

        if ($related->isTranslatable() || $related->publishes() || $related->publicAddress() !== null) {
            return true;
        }

        $form = ResourceForm::for($related);

        if ($form->tabPaths() !== [] || $form->layout()['side'] !== [] || $form->inlineChildren() !== []) {
            return true;
        }

        foreach ($form->fields() as $field) {
            if ($field instanceof MenuItems || $field instanceof HasManyRepeater) {
                return true;
            }
        }

        return app(FormCards::class)->resolve($related->target())->all() !== [];
    }
}
