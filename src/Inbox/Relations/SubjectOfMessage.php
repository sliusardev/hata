<?php

namespace Hata\Inbox\Relations;

use Hata\Support\Admin\RecordLink;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * The record of a list of messages. A type the site has no more (a package removed) is passed over: Laravel's own
 * relation would fail on its class, and the whole list with it.
 *
 * @template TRelatedModel of Model
 * @template TDeclaringModel of Model
 *
 * @extends MorphTo<TRelatedModel, TDeclaringModel>
 */
final class SubjectOfMessage extends MorphTo
{
    /**
     * @param  Collection<int, TRelatedModel>  $models  the messages, whatever Laravel's own type says
     */
    protected function buildDictionary(Collection $models): void
    {
        $known = clone $models;

        foreach ($models as $index => $message) {
            if (RecordLink::modelOf($message->getAttribute('subject_type')) === null) {
                $known->forget($index);
            }
        }

        parent::buildDictionary($known);
    }
}
