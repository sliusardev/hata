<?php

namespace Hata\Forms\Concerns;

use Hata\Forms\Components\Field;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\Section;
use Hata\Forms\Form;
use Hata\Livewire\Admin\Concerns\HasRepeaterRows;
use Hata\Models\Media;
use Hata\Support\Admin\Forms\FormContext;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Media\MediaLookup;
use Hata\Support\Toast;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Computed;
use Livewire\Features\SupportEvents\Event;
use LogicException;
use ReflectionMethod;

use function Livewire\store;

/**
 * The Livewire side of a form (`Hata\Forms\Form`): the state in `data`, the form as `$this->form` (built once per
 * request from `makeForm()`, bound to the component), the pickers' files registered with the request's
 * `MediaLookup` before a render (one query for all), the images of the rich text editors and the files of a
 * read-only form, the cards of each column, and the repeater row actions (rows at `data.<name>`). After `mount()` it
 * fills the defaults when nothing filled the form; after a request in which `getState()` passed and nothing went wrong
 * it tells the browser the form was saved; `saveAndGo()` saves through the component's `save()` and goes on.
 *
 * Every public method here is callable from the browser: each either changes only the form's own state (the repeater
 * rows), saves through the component's own `save()` (which validates through `getState()`), or reads; a Hata page
 * authorizes every request first (`GuardsPage`), a resource's form page in its own methods.
 *
 * @property-read array<int, string> $editorImages
 * @property-read array<int, Media> $readOnlyMedia
 */
trait InteractsWithForm
{
    use HasRepeaterRows;

    /**
     * The form's state: field name → form value.
     *
     * @var array<string, mixed>
     */
    public array $data = [];

    /**
     * Set when the page is about to leave after a save or a delete, so the leave-page warning stays quiet.
     */
    public bool $finished = false;

    /**
     * The bound form of this request.
     */
    private ?Form $boundForm = null;

    /**
     * The form, unbound: the component's `$this->form` binds it.
     */
    abstract protected function makeForm(): Form;

    /**
     * What the form's `Placeholder` views and cards are told about it.
     */
    abstract protected function formContext(): FormContext;

    /**
     * Whether every control of the form is disabled.
     */
    protected function formReadOnly(): bool
    {
        return false;
    }

    /**
     * The saved record the form edits, which a `disabled()` closure is given; null on a create form and a page form.
     */
    protected function formRecord(): ?Model
    {
        return null;
    }

    /**
     * `$this->form`: the bound form, built once per request.
     *
     * @param  string  $property
     */
    public function __get($property): mixed
    {
        if ($property === 'form') {
            return $this->boundForm ??= $this->makeForm()->livewire($this, fn (): FormContext => $this->formContext());
        }

        return parent::__get($property);
    }

    /**
     * After the component's own `mount()` (Livewire calls trait hooks after it): when nothing filled the form, every
     * value field takes its empty value, so the inputs are bound without a `fill()` of the page's own.
     */
    public function mountInteractsWithForm(): void
    {
        if ($this->data === []) {
            $this->form->fill();
        }
    }

    /**
     * Before the form renders: registers the files its pickers hold with the request's `MediaLookup`, so the pickers
     * read them in one query (a read-only form shows them through `readOnlyMedia` instead), and tells the browser the
     * form was saved when it was (`formSaved()`).
     *
     * Livewire blocks calling `mount<Trait>`/`boot<Trait>` from the browser, not `rendering<Trait>`: this method is
     * reachable by a forged request, so it must never change the component's state or return data. It only registers
     * ids with the request's lookup and, in a request where `getState()` passed, dispatches a browser event.
     */
    public function renderingInteractsWithForm(): void
    {
        $this->formSaved();

        if ($this->formReadOnly()) {
            return;
        }

        app(MediaLookup::class)->want($this->form->mediaIds($this->data));
    }

    /**
     * Saves the form through the component's `save()` and, when that added no error and did not leave on its own, goes
     * to the page the user was leaving for: an address of this site, else the form's own page. A failed save (the
     * `ValidationException` of `getState()`) stays on the page with its errors. A toast the `save()` raised with
     * `Flux::toast()` would be lost with the page it was sent to, so it is carried into the session (`Toast`, decision
     * 8) and shown by the page the user lands on; the save does not need to know it was called from here.
     */
    public function saveAndGo(string $url): void
    {
        if (! method_exists($this, 'save') || ! (new ReflectionMethod($this, 'save'))->isPublic()) {
            throw new LogicException('The component ['.static::class.'] has a form but no public save() method.');
        }

        $this->save();

        if ($this->getErrorBag()->isNotEmpty() || store($this)->has('redirect')) {
            return;
        }

        $this->finished = true;
        $this->carryToastIntoSession();

        $this->redirect($this->localUrl($url) ?? $this->formUrl(), navigate: true);
    }

    /**
     * Moves the last `toast-show` the component dispatched in this request (Flux's toast) into the session's `Toast`,
     * and takes it out of the dispatched events, so it shows once, on the page that loads next.
     */
    private function carryToastIntoSession(): void
    {
        $dispatched = store($this)->get('dispatched', []);
        $kept = [];
        $toast = null;

        foreach (is_array($dispatched) ? $dispatched : [] as $event) {
            $serialized = $event instanceof Event ? $event->serialize() : null;

            if (($serialized['name'] ?? null) === 'toast-show') {
                $toast = $serialized['params'];

                continue;
            }

            $kept[] = $event;
        }

        // Flux 2.21's Flux::toast() dispatches `toast-show` with ['duration', 'slots' => ['text', 'heading'], 'dataset' =>
        // ['variant', 'position']]; Livewire 4.4 keeps it in the component's `dispatched` store as an Event (`params`).
        $text = data_get($toast, 'slots.text');

        if (! is_string($text) || $text === '') {
            return;
        }

        $variant = data_get($toast, 'dataset.variant');
        $heading = data_get($toast, 'slots.heading');
        store($this)->set('dispatched', $kept);
        Toast::flash($text, is_string($variant) ? $variant : null, is_string($heading) ? $heading : null);
    }

    /**
     * The address of the form's own page, where "Save and go" lands when the address it was given is not this site's.
     */
    protected function formUrl(): string
    {
        return url('/');
    }

    /**
     * In a request where `getState()` passed and that ended with no error, no redirect and the page not leaving,
     * dispatches `record-saved` (no title: the page's title stays), so the browser clears the unsaved mark. It runs
     * while the component renders, the last point at which Livewire still sends dispatched events (its events are
     * collected before the trait `dehydrate` hooks run).
     */
    private function formSaved(): void
    {
        if (Form::stateTaken($this) && ! $this->finished && $this->getErrorBag()->isEmpty() && ! store($this)->has('redirect')) {
            $this->dispatch('record-saved', title: null);
        }
    }

    /**
     * Current URLs of the images in the rich text fields (id => url), so the editors can show them. One query when
     * there is any image, none otherwise.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function editorImages(): array
    {
        $ids = $this->form->editorImageIds($this->data);

        if ($ids === []) {
            return [];
        }

        return Media::query()->whereIn('id', $ids)->get()
            ->filter(fn (Media $media): bool => $media->isImage())
            ->mapWithKeys(fn (Media $media): array => [$media->id => $media->url()])
            ->all();
    }

    /**
     * The files shown instead of pickers, by id: every media field's in a read-only form, else the disabled media
     * fields'. Read through the request's `MediaLookup`, so with the pickers' files in one query.
     *
     * @return array<int, Media>
     */
    #[Computed]
    public function readOnlyMedia(): array
    {
        $ids = $this->formReadOnly()
            ? $this->form->mediaIds($this->data)
            : $this->form->mediaIds($this->data, fn (Field $field): bool => $this->form->isFieldDisabled($field, $this->formRecord()));

        return $ids === [] ? [] : app(MediaLookup::class)->many($ids);
    }

    /**
     * The cards of one column of the form (`Form::groups()`).
     *
     * @param  'main'|'side'  $column
     * @return list<array{section: Section|null, fields: list<Field>}>
     */
    public function formGroups(string $column): array
    {
        return $this->form->groups($column);
    }

    /**
     * The names of the rich text fields, whose editors report their own changes to the leave-page warning.
     *
     * @return list<string>
     */
    public function richTextNames(): array
    {
        return $this->form->richTextNames();
    }

    /**
     * The language the field views draw in (a rich text editor's): the site's default content language.
     */
    public function formLocale(): string
    {
        return app(ContentLocales::class)->defaultCode();
    }

    /**
     * Whether the field's control is disabled: the whole form is read-only, or the field is `disabled()` in it.
     */
    public function fieldReadOnly(Field $field): bool
    {
        return $this->formReadOnly() || $this->form->isFieldDisabled($field, $this->formRecord());
    }

    protected function editableRepeater(string $name): ?Repeater
    {
        $field = $this->form->field($name);

        return $field instanceof Repeater && ! $this->fieldReadOnly($field) ? $field : null;
    }

    protected function repeaterModel(string $name): string
    {
        return Form::STATE_PATH.".{$name}";
    }

    /**
     * The address itself when it is on this site (absolute under the site's root, or a path), else null.
     */
    protected function localUrl(string $url): ?string
    {
        // A browser drops tabs and line breaks from an address (`/\t/evil.test` is `//evil.test`), and a backslash
        // reads as a slash: an address holding either is never taken as this site's.
        if (preg_match('~[\x00-\x1F\x7F\\\\]~', $url) === 1) {
            return null;
        }

        $root = rtrim(url('/'), '/');

        if ($url === $root || str_starts_with($url, $root.'/')) {
            return $url;
        }

        return str_starts_with($url, '/') && ! str_starts_with($url, '//') ? $url : null;
    }
}
