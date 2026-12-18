<?php

namespace Hata\Actions;

/**
 * Where an action is drawn and run (`Action::problemIn()`): a page's title row (`Header`), one record of a table
 * (`Record`), the selection bar (`Bulk`), the search and filters row of a table (`Toolbar`), under a form (`Form`),
 * beside a field or in a list's row (`Field`), a toast or the bell (`Notification`, run in the browser) and a widget's
 * own buttons (`Widget`).
 */
enum ActionPlace: string
{
    case Header = 'header';
    case Record = 'record';
    case Bulk = 'bulk';
    case Toolbar = 'toolbar';
    case Form = 'form';
    case Field = 'field';
    case Notification = 'notification';
    case Widget = 'widget';
}
