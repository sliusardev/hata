{{--
    The cards of one column of a form (Hata\Forms\Form), drawn inside a component that uses InteractsWithForm: each
    Section a card with its heading (its description() under it), the fields between sections sharing one. Receives $form and $column ('main' or
    'side'); the form's page may also pass $groups, $images, $locale, $record, $context and $card (the cards' frame),
    which are otherwise read from the component. A field's view gets $field, $model (`data.<name>`), $readOnly (the
    component's fieldReadOnly()), $images, $locale, $fieldLabel (a Placeholder's heading), $record and $context; a
    translatable() field draws one such view per content language, with `data.<name>.<locale>`, that language's code
    as $locale and "<label> · <language>" as $fieldLabel. A field with a `required()` closure is drawn as resolved for
    the form (`Field::resolvedFor()`), so its view reads `isRequired` as the form validates it. A `hidden()` field
    (or one `visible()` refuses) is not drawn, and a card left without a field is not drawn at all. A field's wrapper and a
    section's card with `visibleJs()`/`hiddenJs()` carry Alpine's `x-show` (HasJsVisibility::xShow()): drawn, hidden in
    the browser while the condition says so, and `x-cloak` until Alpine has decided, so a hidden one never shows on the
    first paint (a morph keeps it off: Alpine drops `x-cloak` from the new markup when it clones the old state in). A select's view also gets $optionLabel (Form::optionLabels(),
    null unless the form reads its option labels itself).
    A section with `columns()` lays its fields out in that grid (Section::gridClasses()), each spanning its
    `columnSpan()` (Field::columnSpanClasses()); without it they stack as before.
    A `Tabs` in the layout is drawn by forms/tabs, whose panels draw their components here again with $groups, $path
    (the ids of the tabs they sit in), $keyPrefix (their wire:keys) and $bare (in a contained tab: the fields between
    sections without a card of their own, the tab's frame being theirs).
    A field's wrapper carries one `x-init` (Field::xInit()) for its `afterStateUpdatedJs()` watcher and, for a `live()`
    field, the watcher that sends its changes to the server (HasStateHooks::xLive()); the inputs' `wire:model` stay as
    they are.
    `$afterField` (optional: `['name' => …, 'view' => …, 'data' => [...]]`) draws a view right after the field of that
    name, full width, in the field's card (a resource's address under its title).
--}}
@php
    $groups ??= $form->groups($column);
    $images ??= $this->editorImages;
    $locale ??= $this->formLocale();
    $record ??= null;
    $context ??= null;
    $card ??= 'rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-700 dark:bg-zinc-900/40';
    $keyPrefix ??= 'form-'.$column;
    $path ??= [];
    $bare ??= false;
    $afterField ??= null;
    // Inside a contained tab a section is framed by a plain border, not a second raised card.
    $optionLabel = $form->optionLabels();
    $sectionCard = $bare ? 'rounded-lg border border-zinc-200 dark:border-zinc-700' : $card;
@endphp
@foreach ($groups as $group)
    @if (isset($group['tabs']))
        @include('hata::partials.admin.forms.tabs', ['tabs' => $group['tabs'], 'key' => $keyPrefix.'-tabs-'.$loop->index, 'path' => $path])
        @continue
    @endif
    {{-- a hidden() field is not drawn; a card left with none is not drawn either --}}
    @php($shownFields = array_values(array_filter($group['fields'], fn ($groupField) => ! $form->isFieldHidden($groupField, $record, $context))))
    @continue($shownFields === [] && $group['fields'] !== [])
    <div
        @class([$card.' p-5' => ! $bare, $sectionCard.' p-5' => $bare && $group['section'] !== null])
        wire:key="{{ $keyPrefix }}-group-{{ $loop->index }}"
        @if ($group['section'] !== null) data-test="form-section-{{ Illuminate\Support\Str::slug($group['section']->labelText()) }}" @endif
        @if ($group['section']?->xShow() !== null) x-show="{{ $group['section']->xShow() }}" x-cloak @endif
    >
        @if ($group['section'] !== null)
            <flux:heading level="2" @class(['mb-5' => $group['section']->descriptionText() === null])>{{ $group['section']->labelText() }}</flux:heading>
            @if ($group['section']->descriptionText() !== null)
                <flux:text class="mt-1 mb-5" data-test="form-section-description">{{ $group['section']->descriptionText() }}</flux:text>
            @endif
        @endif
        <div class="{{ $group['section']?->gridClasses() ?? 'space-y-6' }}">
            @foreach ($shownFields as $field)
                {{-- a `required()` closure answered for this form, so the views read `isRequired` as it applies here --}}
                @php($field = $field->resolvedFor($record, $context))
                @if ($field->isTranslatable)
                    {{-- A value per content language, `data.<name>.<locale>`, each input in its language. With several
                         languages they share one label and switch by a row of language tabs (the first with an error
                         opens first); with one, the plain field. --}}
                    @php($fieldLanguages = $form->languages())
                    @php($tabbed = count($fieldLanguages) > 1)
                    @php($languageModels = array_map(fn ($language): string => Hata\Forms\Form::STATE_PATH.'.'.$field->name.'.'.$language->code, $fieldLanguages))
                    @php($firstWithError = collect($fieldLanguages)->first(fn ($language, $index): bool => $errors->has($languageModels[$index])))
                    @php($panelField = $tabbed ? (clone $field)->label(false) : $field)
                    {{-- more than three languages are named by their address prefix (UA, PL, EN), the full name on hover --}}
                    @php($shortTabs = count($fieldLanguages) > 3)
                    <div @class(['space-y-2', $field->columnSpanClasses()]) wire:key="field-{{ $field->name }}" data-test="field-{{ $field->name }}" @if ($tabbed) x-data="{ language: @js(($firstWithError ?? $fieldLanguages[0])->code) }" @endif @if ($field->xShow() !== null) x-show="{{ $field->xShow() }}" x-cloak @endif @if (($fieldInit = $field->xInit('data.'.$field->name)) !== null) x-init="{{ $fieldInit }}" @endif>
                        @if ($tabbed)
                            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
                                @unless ($field->isLabelHidden)
                                    <flux:label>{{ $form->labelFor($field) }}</flux:label>
                                @endunless
                                <div class="inline-flex flex-wrap gap-0.5 rounded-lg bg-zinc-100 p-0.5 dark:bg-white/10" role="tablist" aria-label="{{ $form->labelFor($field) }}" data-test="field-{{ $field->name }}-languages">
                                    @foreach ($fieldLanguages as $index => $language)
                                        <button
                                            type="button"
                                            role="tab"
                                            x-on:click="language = @js($language->code)"
                                            x-bind:aria-selected="language === @js($language->code)"
                                            x-bind:class="language === @js($language->code) ? 'bg-white text-zinc-800 shadow-xs dark:bg-zinc-700 dark:text-white' : 'text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-white'"
                                            class="inline-flex items-center gap-1.5 rounded-md px-2.5 py-1 text-xs font-medium transition-colors"
                                            title="{{ $language->native }}"
                                            data-test="field-{{ $field->name }}-tab-{{ $language->code }}"
                                        >
                                            {{ $shortTabs ? mb_strtoupper(app(Hata\Support\Localization\ContentLocales::class)->prefix($language->code)) : $language->native }}
                                            @if ($errors->has($languageModels[$index]))
                                                <span class="size-1.5 rounded-full bg-red-500" data-test="field-{{ $field->name }}-tab-error-{{ $language->code }}"></span>
                                            @endif
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                        @foreach ($fieldLanguages as $index => $language)
                            <div wire:key="field-{{ $field->name }}-{{ $language->code }}" data-test="field-{{ $field->name }}-{{ $language->code }}" @if ($tabbed) role="tabpanel" x-show="language === @js($language->code)" @if ($index > 0) x-cloak @endif @endif>
                                @include($panelField->viewName(), [
                                    'field' => $panelField,
                                    'model' => $languageModels[$index],
                                    'readOnly' => $this->fieldReadOnly($field),
                                    'images' => $images,
                                    'locale' => $language->code,
                                    'fieldLabel' => $tabbed ? $form->languageLabel($field, $language) : $form->labelFor($field),
                                    'optionLabel' => $optionLabel,
                                    'record' => $record,
                                    'context' => $context,
                                ])
                            </div>
                        @endforeach
                    </div>
                    @if ($afterField !== null && $field->name === $afterField['name'])
                        <div class="col-span-full" wire:key="after-field-{{ $field->name }}">@include($afterField['view'], $afterField['data'])</div>
                    @endif
                    @continue
                @endif
                <div @if ($field->columnSpanClasses() !== '') class="{{ $field->columnSpanClasses() }}" @endif wire:key="field-{{ $field->name }}" data-test="field-{{ $field->name }}" @if ($field->xShow() !== null) x-show="{{ $field->xShow() }}" x-cloak @endif @if (($fieldInit = $field->xInit('data.'.$field->name)) !== null) x-init="{{ $fieldInit }}" @endif>
                    @include($field->viewName(), [
                        'field' => $field,
                        'model' => Hata\Forms\Form::STATE_PATH.'.'.$field->name,
                        'readOnly' => $this->fieldReadOnly($field),
                        'images' => $images,
                        'locale' => $locale,
                        'fieldLabel' => $field instanceof Hata\Forms\Components\Placeholder ? $form->headingFor($field) : $form->labelFor($field),
                        'optionLabel' => $optionLabel,
                        'record' => $record,
                        'context' => $context,
                    ])
                </div>
                @if ($afterField !== null && $field->name === $afterField['name'])
                    <div class="col-span-full" wire:key="after-field-{{ $field->name }}">@include($afterField['view'], $afterField['data'])</div>
                @endif
            @endforeach
        </div>
    </div>
@endforeach
