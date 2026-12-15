<?php

namespace Hata\Forms\Components;

/**
 * Where a sub-field of a list sits: in a row of a `Repeater`, in a block of a `Builder`, or in a row of a `Repeater`
 * inside a block. `Field::canSitIn()` and `Field::problemInRow()` answer by it.
 */
enum RowPlace
{
    case Row;
    case Block;
    case BlockRow;
}
