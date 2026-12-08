{{ $record->created_at?->tz(config('hata.panel.timezone'))->isoFormat('LL') }}
