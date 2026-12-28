{{--
    One field of a form (Hata\Forms\Form), drawn by a column's loose card, a Section (partials/admin/forms/section) or
    any container's view: its wrapper (`data-test="field-<name>"`, its `columnSpan()` classes, `x-show` for
    `visibleJs()`/`hiddenJs()`, one `x-init` for `afterStateUpdatedJs()` and `live()`) and its kind's view. Receives
    $field and what partials/admin/forms/fields holds ($form, $images, $locale, $record, $context, $optionLabel,
    $afterField); `$shown` true when the caller has already left out a `hidden()` field, else it is checked here. A
    field with a `required()` closure is drawn as resolved for the form (`Field::resolvedFor()`). A translatable()
    field draws one view per content language, with `<state path>.<name>.<locale>` (`data` but in a second form), that language's code as $locale and
    "<label> · <language>" as $fieldLabel, switched by a row of language tabs. A list's view gets the field's label key
    (`Form::labelKeyFor()`) as $labelKey, under which its items' fields are named. `$afterField`
    (`['name' => …, 'view' => …, 'data' => [...]]`) draws a view right after the field of that name, full width (a
    resource's address under its title). `$fieldReadOnly` (a `Closure(Field): bool`, optional) decides whether a field's
    control is disabled where the component's own `fieldReadOnly()` does not apply (an action's form in its modal).
    The field's own actions (`suffixAction()`, `hintAction()`) are the runner's (`visibleActionsIn('field', …)`, with
    `['placement' => 'field', 'form' => <state path>, 'path' => <name>]`): a hint action beside the label, a suffix
    action passed to the view as $suffixActions (with $fieldActionContext), drawn inside its input.
--}}
@if (! $field instanceof Hata\Forms\Components\Hidden && (($shown ?? false) || ! $form->isFieldHidden($field, $record, $context)))
    {{-- a `required()` closure answered for this form, so the views read `isRequired` as it applies here --}}
    @php($field = $field->resolvedFor($record, $context))
    {{-- the field's own actions (`suffixAction()`, `hintAction()`), run by the component's runner with the field's context --}}
    @php($fieldActionContext = ['placement' => 'field', 'form' => $form->getStatePath(), 'path' => $field->name])
    @php($fieldActions = $field->hasOwnActions() && method_exists($this, 'visibleActionsIn') ? $this->visibleActionsIn('field', $fieldActionContext) : [])
    @php($suffixActions = array_values(array_filter($fieldActions, fn ($fieldAction): bool => in_array($fieldAction->getName(), $field->suffixActionNames(), true))))
    @php($hintActions = array_values(array_filter($fieldActions, fn ($fieldAction): bool => ! in_array($fieldAction->getName(), $field->suffixActionNames(), true))))
    {{-- a list draws its hint actions in its own header, before its count --}}
    @php($listHints = $field instanceof Hata\Forms\Components\RowsField || $field instanceof Hata\Forms\Components\Relationships\HasManyRepeater)
    @if ($field->isTranslatable)
        {{-- A value per content language, `data.<name>.<locale>`, each input in its language. With several
             languages they share one label and switch by a row of language tabs (the first with an error
             opens first); with one, the plain field. --}}
        @php($fieldLanguages = $form->languages())
        @php($tabbed = count($fieldLanguages) > 1)
        @php($languageModels = array_map(fn ($language): string => $form->getStatePath().'.'.$field->name.'.'.$language->code, $fieldLanguages))
        @php($firstWithError = collect($fieldLanguages)->first(fn ($language, $index): bool => $errors->has($languageModels[$index])))
        @php($panelField = $tabbed ? (clone $field)->label(false) : $field)
        {{-- more than three languages are named by their address prefix (UA, PL, EN), the full name on hover --}}
        @php($shortTabs = count($fieldLanguages) > 3)
        <div @class(['space-y-2', $field->columnSpanClasses()]) wire:key="field-{{ $field->name }}" data-test="field-{{ $field->name }}" @if ($tabbed) x-data="{ language: @js(($firstWithError ?? $fieldLanguages[0])->code) }" @endif @if (($fieldShow = $field->xShow($form->getStatePath())) !== null) x-show="{{ $fieldShow }}" x-cloak @endif @if (($fieldInit = $field->xInit($form->getStatePath().'.'.$field->name, $form->getStatePath())) !== null) x-init="{{ $fieldInit }}" @endif>
            @if ($tabbed)
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
                    @unless ($field->isLabelHidden)
                        <flux:label>{{ $form->labelFor($field) }}</flux:label>
                    @endunless
                    @if ($hintActions !== [])
                        <div class="ms-auto flex items-center gap-3" data-test="field-{{ $field->name }}-hint-actions">
                            @foreach ($hintActions as $hintAction)
                                <x-hata::actions.button :action="$hintAction" :context="$fieldActionContext" size="xs" data-test="field-action-{{ $hintAction->getName() }}" />
                            @endforeach
                        </div>
                    @endif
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
                        'readOnly' => isset($fieldReadOnly) ? $fieldReadOnly($field) : $this->fieldReadOnly($field),
                        'images' => $images,
                        'locale' => $language->code,
                        'fieldLabel' => $tabbed ? $form->languageLabel($field, $language) : $form->labelFor($field),
                        'optionLabel' => $optionLabel,
                        'record' => $record,
                        'context' => $context,
                        'suffixActions' => $suffixActions,
                        'fieldActionContext' => $fieldActionContext,
                    ])
                </div>
            @endforeach
        </div>
    @else
        @php($wrapperClasses = trim($field->columnSpanClasses().($hintActions !== [] && ! $listHints ? ' relative' : '')))
        <div @if ($wrapperClasses !== '') class="{{ $wrapperClasses }}" @endif wire:key="field-{{ $field->name }}" data-test="field-{{ $field->name }}" @if (($fieldShow = $field->xShow($form->getStatePath())) !== null) x-show="{{ $fieldShow }}" x-cloak @endif @if (($fieldInit = $field->xInit($form->getStatePath().'.'.$field->name, $form->getStatePath())) !== null) x-init="{{ $fieldInit }}" @endif>
            @if ($hintActions !== [] && ! $listHints)
                {{-- on the label's line, at its end; above the control when the label is hidden (a list draws them in its header) --}}
                <div @class(['flex items-center justify-end gap-3', 'absolute end-0 top-0' => ! $field->isLabelHidden, 'mb-2' => $field->isLabelHidden]) data-test="field-{{ $field->name }}-hint-actions">
                    @foreach ($hintActions as $hintAction)
                        <x-hata::actions.button :action="$hintAction" :context="$fieldActionContext" size="xs" data-test="field-action-{{ $hintAction->getName() }}" />
                    @endforeach
                </div>
            @endif
            @include($field->viewName(), [
                'field' => $field,
                'model' => $form->getStatePath().'.'.$field->name,
                'readOnly' => isset($fieldReadOnly) ? $fieldReadOnly($field) : $this->fieldReadOnly($field),
                'images' => $images,
                'locale' => $locale,
                'fieldLabel' => $field instanceof Hata\Forms\Components\Placeholder ? $form->headingFor($field) : $form->labelFor($field),
                'labelKey' => $form->labelKeyFor($field),
                'optionLabel' => $optionLabel,
                'record' => $record,
                'context' => $context,
                'suffixActions' => $suffixActions,
                'hintActions' => $hintActions,
                'fieldActionContext' => $fieldActionContext,
            ])
        </div>
    @endif
    @if ($afterField !== null && $field->name === $afterField['name'])
        <div class="col-span-full" wire:key="after-field-{{ $field->name }}">@include($afterField['view'], $afterField['data'])</div>
    @endif
@endif
