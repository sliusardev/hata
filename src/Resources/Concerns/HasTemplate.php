<?php

namespace Hata\Resources\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Gives a resource's model a template an editor chose for its public page: its `template` column
 * (`$table->templated()` in the migration, a nullable string of 100) holds a key of the theme's templates, or null
 * for the resource's own (`Resource::template()`, which still wins when it names one). A key the theme in use lacks is
 * kept and skipped.
 *
 * @phpstan-require-extends Model
 */
trait HasTemplate
{
    /**
     * The template the editor chose, or null.
     */
    public function chosenTemplate(): ?string
    {
        $template = $this->getAttribute('template');

        return is_string($template) && $template !== '' ? $template : null;
    }
}
