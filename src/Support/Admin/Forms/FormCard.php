<?php

namespace Hata\Support\Admin\Forms;

use Closure;
use Hata\Contracts\HataUser;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\HasChanges;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

/**
 * One card a site or module adds to a form. `top` is above the form's own fields, in the main column, for notices
 * and warnings; on the entry and resource forms `main` is below the form's fields and `side` at the end of the
 * sidebar, after Hata's cards; `modal` takes the card out of the form's flow on a resource's or a content type's form: a
 * button in the page header (its `$icon` and `$heading`, which such a card needs) opens it in a flyout drawn inside the
 * record form, so the form's Save saves it; `$inMenu` true offers it in the header's "⋮" menu on every width, false
 * always as a button, null (the default) as a button from `sm` up and in "⋮" on a phone. A form with no such header (a Hata page's, the profile page, registration)
 * draws a `modal` card as a `side` one. The profile page and registration have one column: they draw every `top` card
 * before their fields, and every `main` card after them, then every `side` (and `modal`) card.
 *
 * `$extension` is the class doing the work (a `FormExtension`). An information card (`FormCard::info()`) has none:
 * it is a Blade view, `$view`, given `$record` (null on a create form) and `$context` (the `FormContext`), with no
 * values, rules or save. `$permission` is null for anyone (a guest too, on registration), an ability checked through
 * the Gate for the actor (never for a guest), or a `Closure(?HataUser, FormContext): bool`. With a `$heading` Hata draws
 * the card's heading (its `$icon`, its `$description`), which folds the card (`$collapsible`, true by default; the state
 * kept in the browser under `hata.collapsed.<form target>.card.<key>`); without one the view draws its own and the card
 * does not fold.
 */
final readonly class FormCard implements Entry
{
    use HasChanges;

    public const array AREAS = ['top', 'main', 'side-top', 'side', 'modal'];

    /**
     * @param  class-string<FormExtension>|null  $extension  null for an information card, which has a `$view`
     * @param  bool  $holdsLinks  whether the card picks records (as a block's Placement does): the form then mounts the record picker
     * @param  string|null  $heading  the card's heading (a translation key or a text), drawn by Hata above the card's view; null: the view draws its own
     * @param  string|null  $icon  a Flux icon (micro) before the heading
     * @param  string|null  $description  a line under the heading (a translation key or a text)
     * @param  bool  $collapsible  with a heading, whether it folds the card (kept folded or open in the browser); true by default
     * @param  string|Closure(?HataUser, FormContext): bool|null  $permission
     * @param  bool|null  $inMenu  a `modal` card's place in the page header: true in its "⋮", false a button, null by the width
     *
     * @throws InvalidArgumentException for an area other than top, main, side-top, side or modal, a `modal` card without a heading, `inMenu` on a card outside the modal area, or a card with both or neither of an extension and a view
     */
    public function __construct(
        public string $key,
        public ?string $extension = null,
        public string|Closure|null $permission = null,
        public int $order = 100,
        public string $area = 'main',
        public ?string $view = null,
        public bool $holdsLinks = false,
        public ?string $heading = null,
        public ?string $icon = null,
        public ?string $description = null,
        public bool $collapsible = true,
        public ?bool $inMenu = null,
    ) {
        if (! in_array($area, self::AREAS, true)) {
            throw new InvalidArgumentException("The form card [{$key}] has the area [{$area}]: a form card is in top, main, side-top, side or modal.");
        }

        if ($area === 'modal' && $heading === null) {
            throw new InvalidArgumentException("The form card [{$key}] is in the modal area without a heading: its button in the page header is labelled with it. Give it a heading.");
        }

        if ($inMenu !== null && $area !== 'modal') {
            throw new InvalidArgumentException("The form card [{$key}] sets inMenu in the area [{$area}]: only a card in the modal area is offered from the page header. Remove inMenu, or use the modal area.");
        }

        if (($extension === null) === ($view === null)) {
            throw new InvalidArgumentException("The form card [{$key}] needs an extension or, made with FormCard::info(), a view: one of the two.");
        }
    }

    /**
     * A card that only shows information (a notice, a hint, related figures, a link): the Blade view `$view`, drawn in
     * the card frame with `$record` (null on a create form) and `$context` (the form's `FormContext`). It holds no
     * values and is never validated or saved; the cost is the view, and any query it makes.
     *
     * @param  string|Closure(?HataUser, FormContext): bool|null  $permission
     */
    public static function info(string $key, string $view, string $area = 'main', int $order = 100, string|Closure|null $permission = null, ?string $heading = null, ?string $icon = null, ?string $description = null, bool $collapsible = true, ?bool $inMenu = null): self
    {
        return new self($key, null, $permission, $order, $area, $view, heading: $heading, icon: $icon, description: $description, collapsible: $collapsible, inMenu: $inMenu);
    }

    public function isInfo(): bool
    {
        return $this->extension === null;
    }

    /**
     * Whether the actor (null: a guest) sees the card and may save it on the form the context names (passed to a
     * permission closure as its last argument).
     */
    public function allows(?HataUser $actor, FormContext $context): bool
    {
        if ($this->permission === null) {
            return true;
        }

        if ($this->permission instanceof Closure) {
            return (bool) ($this->permission)($actor, $context);
        }

        return $actor !== null && Gate::forUser($actor)->allows($this->permission);
    }
}
