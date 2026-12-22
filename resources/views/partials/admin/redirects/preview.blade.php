{{--
    What becomes of a pasted list (RedirectResource, "Paste a list"): the numbers, then the lines that are left out with the
    reason, then the ones that are added; the first hundred of each. Receives $list, a RedirectList.
--}}
@php
    $shown = 100;
    $groups = [
        'wrong' => ['rows' => $list->rows(\Hata\Redirects\RowState::Wrong), 'color' => 'red'],
        'repeated' => ['rows' => $list->rows(\Hata\Redirects\RowState::Repeated), 'color' => 'amber'],
        'added' => ['rows' => $list->rows(\Hata\Redirects\RowState::Added), 'color' => 'green'],
    ];
@endphp
<div class="space-y-5" data-test="redirects-preview">
    <div class="flex flex-wrap gap-2">
        @foreach (array_reverse($groups) as $state => $group)
            <flux:badge :color="$group['rows'] === [] ? 'zinc' : $group['color']">{{ __('hata::redirects.paste.states.'.$state) }}: {{ count($group['rows']) }}</flux:badge>
        @endforeach
    </div>

    <div class="max-h-96 space-y-5 overflow-y-auto">
        @foreach ($groups as $state => $group)
            @continue($group['rows'] === [])
            <section>
                <flux:heading size="sm">{{ __('hata::redirects.paste.states.'.$state) }}</flux:heading>
                <ul class="mt-2 divide-y divide-zinc-100 text-sm dark:divide-zinc-800">
                    @foreach (array_slice($group['rows'], 0, $shown) as $row)
                        <li class="py-2">
                            <div class="break-all text-zinc-900 dark:text-white">{{ $row->source === '' ? '—' : $row->source }} <span class="text-zinc-400" aria-hidden="true">→</span> {{ $row->target === '' ? '—' : $row->target }}</div>
                            @if ($row->problem !== null)
                                <div class="mt-0.5 text-zinc-500 dark:text-zinc-400">{{ $row->problem }}</div>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @if (count($group['rows']) > $shown)
                    <flux:text class="mt-2">{{ trans_choice('hata::redirects.paste.more', count($group['rows']) - $shown) }}</flux:text>
                @endif
            </section>
        @endforeach
    </div>
</div>
