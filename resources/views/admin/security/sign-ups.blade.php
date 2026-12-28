{{--
    The Sign-ups tab of the Security cluster (Hata\Livewire\Admin\Security\SignUpsPage): the shared page, and over it how
    far the clean-up is while it runs. Drawn anew after each step (its key), it asks for the next one; not a poll, whose
    answer the browser may drop and which carries no toast.
--}}
<div>
    @if ($this->cleaning !== null)
        <x-hata::admin.content :width="$this->contentWidth($this->naturalContentWidth())" class="mb-6">
            <flux:callout icon="arrow-path" color="blue" wire:key="clean-up-{{ $this->cleaning['after'] }}" x-init="$wire.cleanUpNext()" data-test="clean-up-progress">
                <flux:callout.heading>{{ __('hata::security.sign_ups.clean_up.running') }}</flux:callout.heading>
                <flux:callout.text>{{ __('hata::security.sign_ups.clean_up.progress', ['done' => $this->cleaning['deleted'] + $this->cleaning['spared'], 'total' => $this->cleaning['total']]) }}</flux:callout.text>
            </flux:callout>
        </x-hata::admin.content>
    @endif

    @include('hata::partials.admin.page')
</div>
