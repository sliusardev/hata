{{--
    The row actions drawn in the row itself (`RowAction::isInline()`: a record action's `button()`, `link()` or
    `iconButton()`), before the "⋮" menu, each where `allows()` lets it through for the live page (`$this`). A
    `button` is a small button (primary or danger by its color), a `link` a quiet one, an `icon` an icon alone with its
    label for screen readers. A url action is a link (`wire:navigate`, unless it opens a new tab); any other calls
    `confirmRowAction`, which asks first when the action does. Needs the HasListExtensions trait.

    Variables: `record`, `context` (the ListContext), `actions` (list of inline RowAction).
--}}
@foreach ($actions as $action)
    @continue(! $action->allows(auth()->user(), $record, $context, $this))
    @php
        $label = \Hata\Support\Translation\VendorTranslations::label($action->label);
        $variant = match (true) {
            $action->display === 'button' && $action->color === 'primary' => 'primary',
            $action->display === 'button' && $action->color === 'danger' => 'danger',
            $action->display === 'button' => 'outline',
            default => 'ghost',
        };
        $icon = $action->icon !== '' ? $action->icon : null;
        $square = $action->display === 'icon';
        $testId = 'row-action-'.$action->key.'-'.$record->getKey();
    @endphp
    @if ($action->isLink() && $action->newTab)
        <flux:button size="sm" :variant="$variant" :icon="$icon" :square="$square" :aria-label="$square ? $label : null" :href="$action->urlFor($record, $context, $this)" target="_blank" wire:key="{{ $testId }}" data-test="{{ $testId }}">@unless ($square){{ $label }}@endunless</flux:button>
    @elseif ($action->isLink())
        <flux:button size="sm" :variant="$variant" :icon="$icon" :square="$square" :aria-label="$square ? $label : null" :href="$action->urlFor($record, $context, $this)" wire:navigate wire:key="{{ $testId }}" data-test="{{ $testId }}">@unless ($square){{ $label }}@endunless</flux:button>
    @else
        <flux:button size="sm" :variant="$variant" :icon="$icon" :square="$square" :aria-label="$square ? $label : null" wire:click="confirmRowAction({{ \Illuminate\Support\Js::from($action->key) }}, {{ \Illuminate\Support\Js::from($record->getKey()) }})" wire:key="{{ $testId }}" data-test="{{ $testId }}">@unless ($square){{ $label }}@endunless</flux:button>
    @endif
@endforeach
