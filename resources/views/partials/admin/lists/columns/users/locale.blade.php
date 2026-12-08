{{ config('hata.panel.interface_locales')[$record->locale ?? app(\Hata\Support\Localization\ContentLocales::class)->interfaceDefault()] ?? '—' }}
