{{--
    Under the title of a translatable resource's list row (the list's `rowBelow`), as the content list draws them: the
    chips of the record's group (its own language filled, a translation green or amber, a missing language a dashed
    "+" link to its empty form). Receives $record and $context; the list read every row's group once for its page (Hata\Support\Resources\ResourceTranslations::load()),
    so nothing is read here. On a group's list the chips are the record's member's (`recordResource()`): its links and titles.
--}}
@php
    $chipUser = auth()->user();
@endphp
@if ($context->resource !== null && $chipUser instanceof Hata\Contracts\HataUser && $record->relationLoaded(Hata\Support\Resources\ResourceTranslations::RELATION))
    <div data-test="translations-{{ $record->getKey() }}">
        @include('hata::partials.admin.translations.chips', [
            'slots' => Hata\Support\Resources\ResourceTranslations::slots(
                $context->resource->recordResource($record),
                $record,
                $chipUser,
                (string) $record->getAttribute('locale'),
                method_exists($record, 'trashed') && $record->trashed() ? null : $record,
            ),
        ])
    </div>
@endif
