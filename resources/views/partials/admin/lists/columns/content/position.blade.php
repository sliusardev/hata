{{-- A block's position (`block_position`, read with the rows): the theme's label, the key marked as not in this theme, or "Not placed". --}}
@php
    $position = $record->block_position;
    $positions = app(Hata\Blocks\BlockPositions::class);
    $known = is_string($position) && array_key_exists($position, $positions->labels());
@endphp
<span @class(['text-sm', 'text-zinc-800 dark:text-zinc-200' => $known, 'text-amber-700 dark:text-amber-400' => ! $known && is_string($position), 'text-zinc-400 dark:text-zinc-500' => ! is_string($position)]) data-test="block-position-{{ $record->id }}">{{ $positions->label($position) }}</span>
