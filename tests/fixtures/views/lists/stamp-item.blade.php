<flux:menu.item :icon="$action->icon" :href="($action->url)($record, $context)" wire:key="{{ $wireKey }}" data-test="stamp-{{ $record->getKey() }}">Stamp of {{ $record->name }}</flux:menu.item>
