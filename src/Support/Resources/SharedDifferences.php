<?php

namespace Hata\Support\Resources;

use Carbon\Exceptions\InvalidFormatException;
use Hata\Forms\Components\DatePicker;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Gallery;
use Hata\Forms\Components\Link;
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\Relationships\BelongsToSelect;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\Toggle;
use Hata\Forms\Form;
use Hata\Models\Media;
use Hata\Resources\Resource;
use Hata\Resources\ResourceForm;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The `shared()` fields whose value a record would change if it were linked into another's group (it takes the
 * group's), for `Resource::sharedDifferences()` (stored values) and for the link dialog, which shows them as a person
 * reads them (`forDialog()`): a file by its name and thumbnail, an option by its label, a related record by its title,
 * a toggle as Yes/No, a date in the interface's language, empty as "—".
 */
final class SharedDifferences
{
    /**
     * The fields whose value `$other` would change on joining `$record`'s group: `from` is `$other`'s value, `to` the
     * group's, each as the field stores it. No query.
     *
     * @return list<array{field: Field, label: string, from: mixed, to: mixed}>
     */
    public static function of(Resource $resource, Model $record, Model $other): array
    {
        $form = ResourceForm::for($resource);
        $differences = [];

        foreach ($form->valueFields() as $field) {
            if (! $field->isShared) {
                continue;
            }

            $from = Form::storedValue($other->getAttribute($field->name));
            $to = Form::storedValue($record->getAttribute($field->name));

            if ($from != $to) {
                $differences[] = ['field' => $field, 'label' => $form->labelFor($field), 'from' => $from, 'to' => $to];
            }
        }

        return $differences;
    }

    /**
     * The differences as the dialog shows them. One query for the files of every media field together (none without
     * one), and one per related record named.
     *
     * @return list<array{label: string, from: array{text: string, thumb: string|null}, to: array{text: string, thumb: string|null}}>
     */
    public static function forDialog(Resource $resource, Model $record, Model $other): array
    {
        $differences = self::of($resource, $record, $other);
        $media = self::media($differences);
        $rows = [];

        foreach ($differences as $difference) {
            $rows[] = [
                'label' => $difference['label'],
                'from' => self::shown($resource, $difference['field'], $difference['from'], $other, $media),
                'to' => self::shown($resource, $difference['field'], $difference['to'], $record, $media),
            ];
        }

        return $rows;
    }

    /**
     * @param  Collection<int, Media>  $media
     * @return array{text: string, thumb: string|null}
     */
    private static function shown(Resource $resource, Field $field, mixed $value, Model $owner, Collection $media): array
    {
        if ($value === null || $value === '' || $value === []) {
            return ['text' => '—', 'thumb' => null];
        }

        if ($field instanceof MediaFile || $field instanceof Gallery) {
            $ids = $field->mediaIds($value);

            return $ids === []
                ? ['text' => '—', 'thumb' => null]
                : [
                    'text' => Str::limit(implode(', ', array_map(fn (int $id): string => $media->get($id)->name ?? '#'.$id, $ids)), 80),
                    'thumb' => $media->get($ids[0])?->thumbUrl(),
                ];
        }

        $text = match (true) {
            $field instanceof Toggle => __('hata::resources.translations.'.(filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 'value_yes' : 'value_no')),
            $field instanceof BelongsToSelect => $field->chosenLabel($resource, $owner, $value) ?? '#'.(is_scalar($value) ? $value : ''),
            $field instanceof Select && is_scalar($value) && isset($field->options[(string) $value]) => __($field->options[(string) $value]),
            $field instanceof DatePicker && is_string($value) => self::date($value),
            $field instanceof Link && is_array($value) => self::link($value),
            is_bool($value) => __('hata::resources.translations.'.($value ? 'value_yes' : 'value_no')),
            is_scalar($value) => Str::limit(Str::squish(strip_tags((string) $value)), 80),
            default => (string) json_encode($value, JSON_UNESCAPED_UNICODE),
        };

        return ['text' => is_string($text) && $text !== '' ? $text : '—', 'thumb' => null];
    }

    /**
     * @param  list<array{field: Field, label: string, from: mixed, to: mixed}>  $differences
     * @return Collection<int, Media>
     */
    private static function media(array $differences): Collection
    {
        $ids = [];

        foreach ($differences as $difference) {
            if ($difference['field']->holdsMedia()) {
                array_push($ids, ...$difference['field']->mediaIds($difference['from']), ...$difference['field']->mediaIds($difference['to']));
            }
        }

        /** @var Collection<int, Media> */
        return $ids === [] ? collect() : Media::query()->whereKey(array_unique($ids))->get()->keyBy('id');
    }

    private static function date(string $value): string
    {
        try {
            return Carbon::parse($value)->isoFormat('LL');
        } catch (InvalidFormatException) {
            return $value;
        }
    }

    /**
     * @param  array<mixed>  $value
     */
    private static function link(array $value): string
    {
        foreach (['url', 'type'] as $key) {
            if (is_string($value[$key] ?? null) && $value[$key] !== '') {
                return $value[$key];
            }
        }

        return is_scalar($value['kind'] ?? null) ? (string) $value['kind'] : '—';
    }
}
