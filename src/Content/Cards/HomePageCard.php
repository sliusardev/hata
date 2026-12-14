<?php

namespace Hata\Content\Cards;

use Hata\Contracts\HataUser;
use Hata\Models\Entry;
use Hata\Support\Admin\Forms\FormCard;
use Hata\Support\Admin\Forms\FormContext;
use Hata\Support\Content\HomePage;

/**
 * The home page's card on the pages' form (`content.pages`, above the main column): a page of the chosen home page's
 * group says so, and that it stays out of the trash until another home page is chosen (`PagesType::deletionDenial()`).
 * An information card: one query, by the home page's key, only on a saved page's form.
 */
final class HomePageCard
{
    public const string KEY = 'home-page';

    public static function card(): FormCard
    {
        return FormCard::info(self::KEY, 'hata::partials.admin.content.home-page-card', 'top', 10, fn (?HataUser $actor, FormContext $context): bool => self::isHome($context));
    }

    /**
     * Whether the form's saved record belongs to the chosen home page's group.
     */
    public static function isHome(FormContext $context): bool
    {
        $record = $context->record;

        if (! $record instanceof Entry) {
            return false;
        }

        $home = app(HomePage::class)->groupId();

        return $home !== null && (int) $record->entry_group_id === $home;
    }
}
