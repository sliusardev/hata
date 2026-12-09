<?php

namespace Hata\Forms\Components;

use Carbon\Exceptions\InvalidFormatException;
use DateTimeInterface;
use Illuminate\Support\Carbon;

class DatePicker extends Field
{
    protected function typeRules(): array
    {
        return ['date_format:Y-m-d'];
    }

    /**
     * A malformed date gives null; validation reports it.
     */
    public function toStorage(mixed $formValue): mixed
    {
        if (! is_string($formValue) || $formValue === '') {
            return null;
        }

        try {
            return Carbon::parse($formValue)->format('Y-m-d');
        } catch (InvalidFormatException) {
            return null;
        }
    }

    /**
     * The calendar day of a stored value: a date with a time (an uncast `datetime` column) shows its day.
     */
    public function toForm(mixed $stored): mixed
    {
        return self::dayOf($stored) ?? (is_string($stored) ? $stored : '');
    }

    /**
     * The calendar day (`Y-m-d`) of a date, a date with a time or a string that starts with one, else null.
     */
    public static function dayOf(mixed $value): ?string
    {
        return match (true) {
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_string($value) && preg_match('/\A\d{4}-\d{2}-\d{2}(?=\z|[ T])/', $value, $match) === 1 => $match[0],
            default => null,
        };
    }

    public function view(): string
    {
        return 'date';
    }
}
