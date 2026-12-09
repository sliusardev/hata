<?php

namespace Hata\Forms;

/**
 * Where a form is declared: what its fields are stored into and which of their methods apply there.
 */
enum FormPlace: string
{
    case Resource = 'resource';
    case ContentType = 'content type';
    case ThemeSettings = 'theme settings';
    case Page = 'page';
}
