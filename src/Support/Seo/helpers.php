<?php

use Hata\Support\Seo\Company;

if (! function_exists('hata_company')) {
    /**
     * The company of Site settings → Company in the page's language, for a theme's header and footer:
     * `hata_company()->phone()`, `->phones`, `->phoneUrl()`, `->email`, `->address()`, `->links`. No query.
     */
    function hata_company(): Company
    {
        return Company::for();
    }
}
