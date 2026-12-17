{{--
    The tiles of a StatsOverviewWidget: a tile per Hata\Widgets\StatsOverviewWidget\Stat, a link when it has a url. Its
    columns follow the card's width (a container query), `gridClasses` from the widget.
--}}
@if ($stats === [])
    <div class="flex flex-col items-center justify-center gap-2 py-6 text-center">
        <flux:icon.chart-bar class="size-8 text-zinc-300 dark:text-zinc-600" />
        <flux:text>{{ __('hata::dashboard.widgets.empty') }}</flux:text>
    </div>
@else
    <div class="@container">
        <ul class="grid gap-3 {{ $gridClasses }}" data-columns="{{ $columns }}">
            @foreach ($stats as $stat)
                @php($tag = $stat->getUrl() === null ? 'div' : 'a')
                @php($path = $stat->chartPath())
                <li class="min-w-0">
                    <{{ $tag }} {{ $stat->extraAttributeBag()->merge($stat->linkAttributes())->class([
                        'group relative flex h-full flex-col gap-3 overflow-hidden rounded-xl border border-zinc-200 bg-zinc-50/60 p-4 dark:border-zinc-700 dark:bg-white/[0.03]',
                        'transition hover:border-accent/40 hover:bg-white hover:shadow-sm dark:hover:border-accent/40 dark:hover:bg-white/[0.06]' => $tag === 'a',
                    ]) }}
                        data-test="stat"
                    >
                        <div class="flex items-center justify-between gap-3">
                            <span class="flex min-w-0 items-center gap-2 text-sm font-medium text-zinc-600 dark:text-zinc-300">
                                @if ($stat->getIcon())
                                    <flux:icon :icon="$stat->getIcon()" variant="outline" class="size-4 shrink-0 text-zinc-400 group-hover:text-accent-content dark:text-zinc-500" />
                                @endif
                                <span class="truncate">{{ $stat->getLabel() }}</span>
                            </span>
                            @if ($tag === 'a')
                                <flux:icon.arrow-up-right class="size-4 shrink-0 text-zinc-300 opacity-0 transition group-hover:opacity-100 dark:text-zinc-600" />
                            @endif
                        </div>

                        <div class="truncate text-3xl font-semibold tabular-nums text-zinc-900 dark:text-white">{{ $stat->getValue() }}</div>

                        @if (filled($stat->getDescription()) || $stat->getDescriptionIcon())
                            <div class="flex items-center gap-1.5 text-xs {{ $stat->descriptionClasses() }}">
                                @if ($stat->getDescriptionIcon() && $stat->getDescriptionIconPosition() === 'before')
                                    <flux:icon :icon="$stat->getDescriptionIcon()" variant="micro" class="size-4 shrink-0" data-test="stat-description-icon" />
                                @endif
                                <span>{{ $stat->getDescription() }}</span>
                                @if ($stat->getDescriptionIcon() && $stat->getDescriptionIconPosition() === 'after')
                                    <flux:icon :icon="$stat->getDescriptionIcon()" variant="micro" class="size-4 shrink-0" data-test="stat-description-icon" />
                                @endif
                            </div>
                        @endif

                        @if ($path !== null)
                            <svg data-test="stat-chart" class="mt-auto -mx-4 -mb-4 h-10 w-[calc(100%+2rem)] {{ $stat->chartClasses() }}" viewBox="0 -2 100 28" preserveAspectRatio="none" aria-hidden="true">
                                <polygon points="0,26 {{ $path }} 100,26" class="fill-current opacity-10" />
                                <polyline points="{{ $path }}" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" />
                            </svg>
                        @endif
                    </{{ $tag }}>
                </li>
            @endforeach
        </ul>
    </div>
@endif
