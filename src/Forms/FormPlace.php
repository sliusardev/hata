<?php

namespace Hata\Forms;

/**
 * Where a form is declared: what its fields are stored into and which of their methods apply there. A dashboard's
 * filters form (`DashboardFilters`) stores nothing: its state narrows what the dashboard's widgets show.
 */
enum FormPlace: string
{
    case Resource = 'resource';
    case ContentType = 'content type';
    case ThemeSettings = 'theme settings';
    case Page = 'page';
    case DashboardFilters = 'dashboard filters';
    case RelationManager = 'relation manager';
}
