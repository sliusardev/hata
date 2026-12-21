<?php

namespace Hata\Support\Admin\Forms;

use Hata\Support\Admin\Registry\Registry;
use Hata\Support\Admin\Registry\TargetedRegistry;

/**
 * The cards a site or module adds to the forms, aimed with `Hata::formCards('content.posts')` (or `content.*`,
 * `resources.users`, `resources.*`, `profile`, `register`).
 *
 * @extends TargetedRegistry<FormCardRegistry>
 */
final class FormCards extends TargetedRegistry
{
    public function name(): string
    {
        return 'form card';
    }

    /**
     * The cards this form shows and saves, in order: those the actor (null: a guest) may see.
     *
     * @return list<FormCard>
     */
    public function for(FormContext $context): array
    {
        return array_values(array_filter(
            $this->resolve($context->target)->all(),
            fn (FormCard $card): bool => $card->allows($context->actor, $context),
        ));
    }

    /**
     * A relation manager has no form cards.
     */
    protected function readsRelationTargets(): bool
    {
        return false;
    }

    protected function newRegistry(): Registry
    {
        return new FormCardRegistry;
    }

    /**
     * A table widget has no form: its target takes only columns and row actions.
     */
    protected function widgetTargetProblem(): string
    {
        return 'a table widget reads only its columns, record actions and toolbar actions.';
    }
}
