<?php

namespace Hata\Resources\RelationManagers;

/**
 * Where the form's tab stands among the relation managers' when it shares the tabs with them (Filament's name):
 * `Resource::getContentTabPosition()`.
 */
enum ContentTabPosition
{
    case Before;
    case After;
}
