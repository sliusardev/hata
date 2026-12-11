{{--
    One field's value from DisplayFields, by its kind: text, multiline (line breaks kept), html (cleaned when saved),
    date, color, or rows (a relationship repeater's: each row its sub-fields, drawn with this partial again).
    Receives $field. Makes no query.
--}}
@switch ($field['kind'])
    @case('html')
        <div class="rich-text-content">{{ $field['value'] }}</div>
        @break
    @case('multiline')
        <p class="whitespace-pre-line">{{ $field['value'] }}</p>
        @break
    @case('date')
        <time datetime="{{ $field['iso'] ?? '' }}">{{ $field['value'] }}</time>
        @break
    @case('color')
        <span class="inline-flex items-center gap-2"><span class="inline-block size-4 rounded border border-zinc-200 dark:border-zinc-700" style="background: {{ $field['value'] }}"></span>{{ $field['value'] }}</span>
        @break
    @case('rows')
        <ul class="divide-y divide-zinc-200 rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
            @foreach ($field['value'] as $row)
                <li class="flex flex-wrap gap-x-6 gap-y-1 px-4 py-2 text-sm">
                    @foreach ($row as $cell)
                        <span><span class="text-zinc-500 dark:text-zinc-400">{{ $cell['label'] }}:</span> @include('hata::partials.site.field-value', ['field' => $cell])</span>
                    @endforeach
                </li>
            @endforeach
        </ul>
        @break
    @default
        {{ $field['value'] }}
@endswitch
