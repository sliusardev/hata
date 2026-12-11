<?php

namespace Hata\Support\PublicSite;

/**
 * Variables a module adds to public pages without replacing their views: `Hata::publicViewData()->on('resources.*')
 * ->add('related', fn (array $context): array => ['related' => ...])`. The closure gets the page's variables and
 * returns more; Hata's own names cannot be replaced (`PublicPage::merge()`).
 */
final class PublicViewData extends PublicHooks
{
    public function name(): string
    {
        return 'public view data';
    }
}
