<?php

use Hata\Inbox\FormAddresses;

if (! function_exists('hata_form_url')) {
    /**
     * The address of a public form by its key, for the `action` of a theme's own form: `hata_form_url('contact')`. An
     * unknown key gives an empty string and a warning in the log. One query for a page, however many forms it has.
     */
    function hata_form_url(string $key): string
    {
        return app(FormAddresses::class)->url($key);
    }
}
