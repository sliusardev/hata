<?php

namespace Hata\Forms\Components;

use Closure;
use Hata\Support\Content\BodySanitizer;
use Hata\Support\Content\EditorButtons;

/**
 * Formatted text edited in the same editor as the body, and kept to the same rules: cleaned on save by
 * BodySanitizer (the security boundary, so it may be printed unescaped), at most MAX_BYTES as sent,
 * and its images recorded as media usages.
 *
 * Its toolbar buttons (EditorButtons, every one by default) also decide the markup it may store: the sanitizer is
 * built for the field's own buttons, so markup of a button the field does not have is stripped on save.
 */
class RichEditor extends Field
{
    /**
     * The most a value may weigh as sent, well under what the sanitizer cuts at (BodySanitizer::MAX_LENGTH), so a
     * value that is too long is a field error and never silently cut.
     */
    public const int MAX_BYTES = 1_000_000;

    /**
     * @var list<string>
     */
    protected array $buttons = EditorButtons::ALL;

    protected bool $wordCount = true;

    /**
     * A dashboard's filters bar takes no formatted text.
     */
    protected function problemInFilters(): ?string
    {
        return "is formatted text (RichEditor): a dashboard's filters narrow what its widgets show. Use a TextInput.";
    }

    /**
     * Only these buttons, placed by the editor's fixed layout (`['bold', 'italic', 'link', 'h2']`); Filament 4's
     * groups (`[['bold', 'italic'], ['h2']]`) are accepted and read as one list.
     *
     * @param  list<string|list<string>>  $buttons
     *
     * @throws \InvalidArgumentException for a name that is not a button
     */
    public function toolbarButtons(array $buttons): static
    {
        $this->buttons = EditorButtons::validate($buttons);

        return $this;
    }

    /**
     * Every button the field has but these (`['table', 'video']`; groups are read as one list too).
     *
     * @param  list<string|list<string>>  $buttons
     *
     * @throws \InvalidArgumentException for a name that is not a button
     */
    public function disableToolbarButtons(array $buttons): static
    {
        $this->buttons = array_values(array_diff($this->buttons, EditorButtons::validate($buttons)));

        return $this;
    }

    /**
     * The word and character count under the editor, on by default.
     */
    public function wordCount(bool $on = true): static
    {
        $this->wordCount = $on;

        return $this;
    }

    /**
     * The field's buttons, in the order of EditorButtons::ALL.
     *
     * @return list<string>
     */
    public function allowedButtons(): array
    {
        return $this->buttons;
    }

    public function hasWordCount(): bool
    {
        return $this->wordCount;
    }

    protected function typeRules(): array
    {
        return ['string', function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && strlen($value) > self::MAX_BYTES) {
                $fail('hata::content.entry.body_too_long')->translate();
            }
        }];
    }

    /**
     * The cleaned HTML, holding only the markup of the field's buttons; null for an empty document.
     */
    public function toStorage(mixed $formValue): mixed
    {
        return is_string($formValue) ? app(BodySanitizer::class)->clean($formValue, $this->allowedButtons()) : null;
    }

    public function toForm(mixed $stored): mixed
    {
        return is_string($stored) ? $stored : '';
    }

    /**
     * Searched by its text, without the markup.
     */
    public function searchText(mixed $stored): string
    {
        if (! is_string($stored)) {
            return '';
        }

        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $stored)), ENT_QUOTES | ENT_HTML5)));
    }

    public function view(): string
    {
        return 'rich-text';
    }

    public function mediaIds(mixed $stored): array
    {
        return is_string($stored) ? app(BodySanitizer::class)->mediaIds($stored) : [];
    }

    public function holdsMedia(): bool
    {
        return true;
    }

    public function withoutMedia(mixed $stored, int $mediaId): mixed
    {
        return is_string($stored) ? app(BodySanitizer::class)->withoutMedia($stored, $mediaId) : $stored;
    }
}
