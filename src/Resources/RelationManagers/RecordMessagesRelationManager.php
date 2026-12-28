<?php

namespace Hata\Resources\RelationManagers;

use Hata\Enums\MessageStatus;
use Hata\Inbox\Relations\MessagesAbout;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Columns\ViewColumn;
use Illuminate\Database\Eloquent\Model;

/**
 * What visitors sent to the public forms about a record, on the record's page: any resource or content type lists this
 * class in its `getRelations()`, and the form in the theme holds `@hataFormRecord($record)`. Messages about a
 * translation are here too, each with its language. The model needs no relation of its own: `prepareModel()` gives it one.
 */
class RecordMessagesRelationManager extends MessagesRelationManager
{
    protected static string $relationship = 'formMessages';

    public static function prepareModel(Model $model): void
    {
        if (! method_exists($model, static::$relationship)) {
            $model::resolveRelationUsing(static::$relationship, MessagesAbout::record(...));
        }
    }

    /**
     * All that is not in the archive or spam, not the new ones alone: a record is asked what was said of it.
     */
    public function getBadge(Model $owner): ?string
    {
        $live = MessagesAbout::record($owner)->getQuery()->whereIn('status', [MessageStatus::New, MessageStatus::Read])->count();

        return $live === 0 ? null : (string) $live;
    }

    public function table(): array
    {
        return [
            ViewColumn::make('sender')->view('hata::partials.admin.inbox.sender-cell')->label('hata::inbox.messages.columns.sender'),
            ViewColumn::make('data')->view('hata::partials.admin.inbox.fields-cell')->label('hata::inbox.messages.columns.fields')->visibleFrom('md'),
            TextColumn::make('form.name')->label('hata::inbox.messages.columns.form')->visibleFrom('lg'),
            TextColumn::make('locale')->label('hata::inbox.messages.details.locale')->formatStateUsing(fn (mixed $state): string => mb_strtoupper((string) $state))->visibleFrom('lg'),
            TextColumn::make('status')->label('hata::inbox.messages.columns.status')->formatStateUsing(fn (MessageStatus $state): string => $state->label())->badge(['new' => 'blue', 'spam' => 'red'])->visibleFrom('md'),
            ViewColumn::make('created_at')->view('hata::partials.admin.inbox.time-cell')->label('hata::inbox.messages.columns.created_at')->sortable(),
        ];
    }

    public function emptyStateDescription(): string
    {
        return 'hata::inbox.messages.empty.record_text';
    }
}
