<?php

namespace Hata\Content\Types;

use Hata\Content\ContentType;
use Hata\Contracts\HataUser;
use Hata\Models\Entry;
use Hata\Support\Content\HomePage;
use Illuminate\Database\Eloquent\Model;

class PagesType extends ContentType
{
    /**
     * The type's key, for code that names the pages type itself (the home page is always one of its records).
     */
    public const string KEY = 'pages';

    public function translationPrefix(): string
    {
        return 'hata::';
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function navigationIcon(): string
    {
        return 'document-text';
    }

    public function hierarchical(): bool
    {
        return true;
    }

    public function required(): bool
    {
        return true;
    }

    public function base(string $locale): ?string
    {
        return null;
    }

    /**
     * A page of the chosen home page's group stays out of the trash until another home page is chosen (one query, by
     * the home page's key).
     */
    public function deletionDenial(Model $record, HataUser $user): ?string
    {
        $home = app(HomePage::class)->groupId();

        return $record instanceof Entry && $home !== null && (int) $record->entry_group_id === $home ? (string) __('hata::content.form.home_locked') : null;
    }

    /**
     * The home page stays out of the trash when a page above it goes there too (one query, only with a home page
     * chosen).
     */
    public function subtreeDenial(array $keys, HataUser $user): ?string
    {
        $home = app(HomePage::class)->groupId();

        return $home !== null && Entry::query()->whereKey($keys)->where('entry_group_id', $home)->exists() ? (string) __('hata::content.form.home_locked') : null;
    }
}
