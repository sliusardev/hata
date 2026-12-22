<?php

namespace Hata\Resources\RelationManagers;

use Hata\Models\InboxForm;
use Hata\Resources\FormMessageResource;
use Illuminate\Database\Eloquent\Model;

/**
 * A public form's messages on the form's page: the list of `FormMessageResource` (its columns, tabs and actions), without
 * the form's column. A message opens on its own page, with the way back here.
 */
class MessagesRelationManager extends RelationManager
{
    protected static string $relationship = 'messages';

    protected static ?string $title = 'hata::inbox.messages.title';

    protected static ?string $icon = 'inbox';

    protected static ?string $mode = 'pages';

    protected static bool $automaticTabs = false;

    protected static bool $showsCount = false;

    /**
     * The new ones, as the menu's badge.
     */
    public function getBadge(Model $owner): ?string
    {
        $new = $owner instanceof InboxForm ? $owner->newMessages()->count() : 0;

        return $new === 0 ? null : (string) $new;
    }

    public function getTabs(): array
    {
        return app(FormMessageResource::class)->getTabs();
    }

    /**
     * Every live message, so a form whose messages are all read does not look empty.
     */
    public function getDefaultActiveTab(): string
    {
        return 'all';
    }

    public function defaultSort(): array
    {
        return ['created_at', 'desc'];
    }

    public function perPage(): int
    {
        return 25;
    }

    public function emptyStateHeading(): string
    {
        return 'hata::inbox.messages.empty.heading';
    }

    public function emptyStateDescription(): string
    {
        return 'hata::inbox.messages.empty.form_text';
    }
}
