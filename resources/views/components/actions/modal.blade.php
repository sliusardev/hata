{{--
    The modals of the component's mounted actions (Hata\Actions\Concerns\InteractsWithActions), drawn once per render
    wherever it is placed (the page header and the shared table both place it), nothing while no action with a modal
    is mounted. Each mounted action that has one gets its own Flux modal, the top one in front: centred, or a flyout
    from the side (`slideOver()`); it opens when it is drawn and, closed by Escape, a click outside or Cancel, unmounts
    its action (`unmountAction()`), the one below showing again with its data. Inside: the icon (a confirmation's),
    heading and description, the steps as a numbered header, `modalContent()`, the action's form (Hata's form fields
    at `mountedActionsData.<n>`), and the footer: Cancel, the extra footer actions (each mounts on top), Back/Next
    through the steps, and Submit (danger for a danger action; none with `modalSubmitAction(false)`).
--}}
@if (method_exists($this, 'claimActionModals') && $this->mountedActions !== [] && $this->claimActionModals())
    @foreach ($this->mountedActionModals() as $modalIndex => $modalAction)
        @php
            $topIndex = array_key_last($this->mountedActions);
            $modalRoot = $this->mountedActionRoot($modalIndex);
            $modalSteps = $modalAction->getSteps();
            $modalStep = $this->mountedActionStepOf($modalIndex);
            $lastStep = $modalSteps === [] || $modalStep >= count($modalSteps) - 1;
            $modalForm = $modalSteps !== [] ? $modalAction->getStepForm($modalStep, $this, $modalRoot) : $modalAction->getForm($this, $modalRoot);
            $flyout = $modalAction->isSlideOver();
            $modalWidth = match ($modalAction->getModalWidth()) {
                'sm' => 'md:w-[24rem]',
                'md' => 'md:w-[28rem]',
                'lg' => 'md:w-[32rem]',
                'xl' => 'md:w-[36rem]',
                '2xl' => 'md:w-[42rem]',
                '3xl' => 'md:w-[48rem]',
                '4xl' => 'md:w-[56rem]',
                '5xl' => 'md:w-[64rem]',
                '6xl' => 'md:w-[72rem]',
                default => 'md:w-[80rem]',
            };
            // md:max-w-full below: Flux holds a centred modal at max-w-xl otherwise
            $modalIcon = $modalAction->getModalIcon();
            $iconTone = match ($modalAction->getModalIconColor()) {
                'danger' => 'bg-red-50 text-red-600 dark:bg-red-500/10 dark:text-red-400',
                'success' => 'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-400',
                'warning' => 'bg-amber-50 text-amber-600 dark:bg-amber-500/10 dark:text-amber-400',
                'gray' => 'bg-zinc-100 text-zinc-600 dark:bg-white/10 dark:text-zinc-300',
                default => 'bg-accent/10 text-accent-content',
            };
            $description = $modalAction->getModalDescription();
            $content = $modalAction->getModalContent();
            $footerActions = $modalAction->getExtraModalFooterActions();
            $isTop = $modalIndex === $topIndex;
            $danger = $modalAction->getColor() === 'danger';
            $fieldsRecord = $modalAction->getRecord();
            // Enter goes where the primary button goes: Next on a step before the last, Submit on the last, nowhere without Submit
            $submitCall = ! $lastStep ? 'mountedActionStep('.($modalStep + 1).')' : ($modalAction->hasModalSubmitAction() ? 'callMountedAction' : null);
        @endphp
        <flux:modal
            wire:key="hata-action-modal-{{ $modalIndex }}"
            :variant="$flyout ? 'flyout' : null"
            :class="'w-full '.$modalWidth.($flyout ? '' : ' md:max-w-full')"
            x-init="$nextTick(() => $el.querySelector('dialog')?.showModal())"
            x-on:close="$wire.mountedActions.length > {{ $modalIndex }} && $wire.unmountAction()"
            data-test="action-modal-{{ $modalAction->getName() }}"
        >
            <form @if ($submitCall !== null) wire:submit="{{ $submitCall }}" @else x-on:submit.prevent @endif novalidate @class(['flex flex-col gap-6', 'min-h-full' => $flyout]) data-test="action-modal-form">
                <div @class(['flex gap-4', 'items-start' => $modalIcon !== null])>
                    @if ($modalIcon !== null)
                        <div class="flex size-10 shrink-0 items-center justify-center rounded-full {{ $iconTone }}" data-test="action-modal-icon">
                            <flux:icon :name="$modalIcon" variant="outline" class="size-5" />
                        </div>
                    @endif
                    <div class="min-w-0 space-y-1.5">
                        <flux:heading size="lg">{{ $modalAction->getModalHeading() }}</flux:heading>
                        @if ($description !== null)
                            <flux:text data-test="action-modal-description">{{ $description }}</flux:text>
                        @endif
                    </div>
                </div>

                @if (count($modalSteps) > 1)
                    <ol class="flex flex-wrap items-center gap-x-3 gap-y-2" data-test="action-modal-steps">
                        @foreach ($modalSteps as $stepIndex => $stepItem)
                            <li @class(['flex items-center gap-2 text-sm', 'font-medium text-zinc-900 dark:text-white' => $stepIndex === $modalStep, 'text-zinc-500 dark:text-zinc-400' => $stepIndex !== $modalStep]) @if ($stepIndex === $modalStep) aria-current="step" @endif>
                                <span @class([
                                    'flex size-6 items-center justify-center rounded-full text-xs tabular-nums',
                                    'bg-accent text-accent-foreground' => $stepIndex <= $modalStep,
                                    'bg-zinc-100 dark:bg-white/10' => $stepIndex > $modalStep,
                                ])>
                                    @if ($stepIndex < $modalStep)
                                        <flux:icon.check variant="micro" />
                                    @else
                                        {{ $stepIndex + 1 }}
                                    @endif
                                </span>
                                {{ $stepItem->getLabel() }}
                                @if (! $loop->last)
                                    <flux:icon.chevron-right variant="micro" class="text-zinc-300 rtl:-scale-x-100 dark:text-zinc-600" />
                                @endif
                            </li>
                        @endforeach
                    </ol>
                    @if (($stepDescription = $modalSteps[$modalStep]->getDescription()) !== null)
                        <flux:text class="-mt-3">{{ $stepDescription }}</flux:text>
                    @endif
                @endif

                @if ($content !== null)
                    <div data-test="action-modal-content">{{ $content }}</div>
                @endif

                @if ($modalForm !== null)
                    <div class="space-y-6" data-test="action-modal-fields">
                        @include('hata::partials.admin.forms.fields', [
                            'form' => $modalForm,
                            'column' => 'main',
                            'record' => $fieldsRecord,
                            'context' => null,
                            'card' => 'space-y-6',
                            'bare' => true,
                            'images' => [],
                            'locale' => app(\Hata\Support\Localization\ContentLocales::class)->defaultCode(),
                            'keyPrefix' => 'action-'.$modalIndex,
                            'fieldReadOnly' => fn ($field): bool => $modalForm->isFieldDisabled($field, $fieldsRecord),
                        ])
                    </div>
                @endif

                <div @class(['flex flex-wrap items-center justify-end gap-2 pt-2', 'mt-auto' => $flyout])>
                    @if ($isTop)
                        @foreach ($footerActions as $footerAction)
                            <x-hata::actions.button :action="$footerAction" :context="['placement' => 'modalFooter']" class="me-auto" wire:key="action-footer-{{ $footerAction->getName() }}" data-test="action-footer-{{ $footerAction->getName() }}" />
                        @endforeach
                    @endif
                    <flux:button type="button" variant="ghost" wire:click="unmountAction" data-test="action-modal-cancel">{{ $modalAction->getModalCancelActionLabel() }}</flux:button>
                    @if ($modalSteps !== [] && $modalStep > 0)
                        <flux:button type="button" variant="outline" icon="arrow-left" wire:click="mountedActionStep({{ $modalStep - 1 }})" data-test="action-modal-back">{{ __('hata::actions.modal.back') }}</flux:button>
                    @endif
                    @if (! $lastStep)
                        <flux:button type="button" variant="primary" icon:trailing="arrow-right" wire:click="mountedActionStep({{ $modalStep + 1 }})" wire:loading.attr="disabled" wire:target="mountedActionStep" data-test="action-modal-next">{{ __('hata::actions.modal.next') }}</flux:button>
                    @elseif ($modalAction->hasModalSubmitAction())
                        <flux:button type="submit" :variant="$danger ? 'danger' : 'primary'" wire:loading.attr="disabled" wire:target="callMountedAction" data-test="action-modal-submit">{{ $modalAction->getModalSubmitActionLabel() }}</flux:button>
                    @endif
                </div>
            </form>
        </flux:modal>
    @endforeach
@endif
