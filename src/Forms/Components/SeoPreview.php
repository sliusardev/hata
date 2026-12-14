<?php

namespace Hata\Forms\Components;

/**
 * The search result preview of a form (`SeoPreview::make()`): how a search engine would show the record, the address
 * (host › path, from the Address card), the title and the description, read from the form's state in the browser as
 * the editor types, with no request. A `Placeholder`: it holds no value and is never stored. The title is the
 * `title()` field's value, else the fallback field's, " - " and the site name (the rule of `Entry::documentTitle()`);
 * the description is the `description()` field's, else the fallback field's. Any resource's or page's form may use it;
 * a content type's SEO section does.
 */
class SeoPreview extends Placeholder
{
    public string $titleField = 'seo_title';

    public ?string $titleFallback = 'title';

    public string $descriptionField = 'seo_description';

    public ?string $descriptionFallback = 'excerpt';

    public static function make(string $name = 'seo_preview'): static
    {
        return parent::make($name)->blade('hata::partials.admin.forms.seo-preview');
    }

    /**
     * The fields the title is read from: the SEO title, else the fallback (the record's title) and the site name.
     */
    public function title(string $field, ?string $fallback = null): static
    {
        $this->titleField = $field;
        $this->titleFallback = $fallback;

        return $this;
    }

    /**
     * The fields the description is read from: the SEO description, else the fallback (an excerpt).
     */
    public function description(string $field, ?string $fallback = null): static
    {
        $this->descriptionField = $field;
        $this->descriptionFallback = $fallback;

        return $this;
    }
}
