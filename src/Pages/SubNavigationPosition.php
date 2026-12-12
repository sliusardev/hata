<?php

namespace Hata\Pages;

/**
 * Where a cluster draws its tabs (`Cluster::subNavigationPosition()`, Filament's name): above the page (`Top`, the
 * default) or in a column at its start (`Start`).
 */
enum SubNavigationPosition: string
{
    case Top = 'top';
    case Start = 'start';
}
