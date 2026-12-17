<?php

namespace Hata\Support\Admin\Lists;

use Closure;
use Hata\Contracts\HataUser;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\HasChanges;

/**
 * One button of a list's bulk bar, after Hata's own. `$handler` is the name of a class the container resolves and
 * calls once, as `__invoke(Collection $records, HataUser $actor, ListContext $context): ?string` (the context may be
 * left out of the signature), with the selected records of the list's view; the returned text is shown as a success
 * toast (null: none). Instead of a handler, `$action` may be a `Closure(Collection, HataUser, ListContext): mixed`
 * called the same way (what `Hata\Tables\Actions\BulkAction::make()` compiles into).
 *
 * `$label` is a translation key or a plain string. `$visibleIn` is a `Closure(ListContext): bool`; without it the
 * action is not shown in the trash. `$permission` is checked for the user when the actions are listed (there is no
 * single record): a string ability, or a `Closure(HataUser, ListContext): bool`. `requiresConfirmation()` (Filament's
 * name) makes it ask first in the list's shared dialog, with `$modalDescription` (a translation key or text) as its
 * question, else one that counts the selected records; a `$danger` action always asks. A handler refuses by throwing
 * `ProtectedActionException` (or a `ValidationException`): its message is shown as a danger toast.
 *
 * The tail options (`visibleIn`, `permission`, `order`, …) are best given as named arguments.
 */
final readonly class BulkAction implements Entry
{
    use HasChanges;

    /**
     * @param  class-string|null  $handler
     * @param  (Closure(ListContext): bool)|null  $visibleIn
     * @param  string|Closure(HataUser, ListContext): bool|null  $permission
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $icon,
        public ?string $handler,
        public ?Closure $visibleIn = null,
        public string|Closure|null $permission = null,
        public int $order = 100,
        public bool $danger = false,
        public bool $requiresConfirmation = false,
        public ?string $modalDescription = null,
        public ?Closure $action = null,
    ) {}

    /**
     * A copy that asks first in the list's shared dialog, with the question (a translation key or text; one that
     * counts the selected records when none is given or set).
     */
    public function requiresConfirmation(?string $modalDescription = null): self
    {
        return $this->with(requiresConfirmation: true, modalDescription: $modalDescription ?? $this->modalDescription);
    }

    /**
     * A copy whose dialog asks this question (a translation key or text). A description implies the confirmation:
     * an action given one always asks first, as the `confirm` text before it did.
     */
    public function modalDescription(string $description): self
    {
        return $this->requiresConfirmation($description);
    }

    /**
     * Whether the action asks before it runs: `requiresConfirmation()`, a `modalDescription`, or a `danger` one.
     */
    public function isConfirmationRequired(): bool
    {
        return $this->danger || $this->requiresConfirmation || $this->modalDescription !== null;
    }
}
