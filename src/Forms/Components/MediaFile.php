<?php

namespace Hata\Forms\Components;

use Hata\Rules\MediaSelection;

/**
 * One library file, of any kind unless narrowed with `accept()`.
 */
class MediaFile extends Field
{
    /**
     * The kind of file the field takes: `image`, `document` or `any`.
     */
    public string $accept = 'any';

    /**
     * The file extensions the field takes within `accept()` (`['png', 'jpg', 'jpeg', 'webp']`), or null for every
     * extension of its kind: the picker offers only those, and the form refuses another.
     *
     * @var list<string>|null
     */
    public ?array $extensions = null;

    public function accept(string $accept): static
    {
        $this->accept = $accept;

        return $this;
    }

    /**
     * @param  list<string>|null  $extensions
     */
    public function extensions(?array $extensions): static
    {
        $this->extensions = $extensions === null ? null : array_map(strtolower(...), $extensions);

        return $this;
    }

    protected function typeRules(): array
    {
        return [new MediaSelection($this->accept, extensions: $this->extensions)];
    }

    public function toStorage(mixed $formValue): mixed
    {
        return is_numeric($formValue) && (int) $formValue > 0 ? (int) $formValue : null;
    }

    public function toForm(mixed $stored): mixed
    {
        return is_numeric($stored) ? (int) $stored : null;
    }

    public function view(): string
    {
        return 'media-file';
    }

    public function mediaIds(mixed $stored): array
    {
        $id = $this->toStorage($stored);

        return $id === null ? [] : [$id];
    }

    public function holdsMedia(): bool
    {
        return true;
    }

    public function withoutMedia(mixed $stored, int $mediaId): mixed
    {
        return $this->toStorage($stored) === $mediaId ? null : $stored;
    }
}
