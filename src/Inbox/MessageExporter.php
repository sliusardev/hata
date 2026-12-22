<?php

namespace Hata\Inbox;

use Hata\Enums\MessageStatus;
use Hata\Exports\ExportColumn;
use Hata\Exports\Exporter;
use Hata\Models\InboxMessage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Form messages in a file. A visitor's form has any fields, so their columns are read from the messages: one per field when
 * all the messages are of one form, else one text with every field in it. Reading the names is one more pass over them.
 */
final class MessageExporter extends Exporter
{
    /**
     * The most fields that get a column: a stranger may send any names.
     */
    public const int MAX_FIELDS = 100;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('number')->label('hata::inbox.messages.columns.number'),
            ExportColumn::make('created_at')->label('hata::inbox.messages.columns.created_at'),
            ExportColumn::make('form.name')->label('hata::inbox.messages.columns.form'),
            ExportColumn::make('data')->label('hata::exports.form_fields')
                ->state(fn (InboxMessage $record): string => self::asText($record->filledFields()))
                ->columnsUsing(self::fieldColumns(...)),
            ExportColumn::make('status')->label('hata::exports.status')
                ->formatStateUsing(fn (MessageStatus $state): string => (string) __('hata::exports.statuses.'.$state->value)),
            ExportColumn::make('note')->label('hata::inbox.messages.sections.note'),
            ExportColumn::make('page_url')->label('hata::exports.page')->enabledByDefault(false),
        ];
    }

    /**
     * @param  Builder<Model>  $query
     * @return list<ExportColumn>
     */
    private static function fieldColumns(Builder $query): array
    {
        $messages = $query->reorder()->withoutEagerLoads();

        if ($messages->clone()->min('form_id') !== $messages->clone()->max('form_id')) {
            return [];
        }

        $names = [];

        foreach ($messages->select(['id', 'data'])->lazyById(500) as $message) {
            if ($message instanceof InboxMessage) {
                $names += array_fill_keys(array_keys($message->filledFields()), true);
            }
        }

        $names = array_keys($names);
        $own = array_slice($names, 0, self::MAX_FIELDS);
        $columns = array_map(fn (int|string $name): ExportColumn => ExportColumn::make('data')
            ->label((string) $name, translate: false)
            ->state(fn (InboxMessage $record): ?string => $record->filledFields()[$name] ?? null), $own);

        if (count($names) > self::MAX_FIELDS) {
            $columns[] = ExportColumn::make('data')->label('hata::exports.other_fields')
                ->state(fn (InboxMessage $record): string => self::asText(array_diff_key($record->filledFields(), array_flip($own))));
        }

        return $columns;
    }

    /**
     * @param  array<array-key, string>  $fields
     */
    private static function asText(array $fields): string
    {
        return implode("\n", array_map(fn (int|string $name, string $text): string => "{$name}: {$text}", array_keys($fields), $fields));
    }
}
