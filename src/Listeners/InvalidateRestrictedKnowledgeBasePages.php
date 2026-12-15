<?php

declare(strict_types=1);

namespace UAMSWebAetherKnowledgeBase\Listeners;

use Statamic\Entries\Entry;
use Statamic\Events\CollectionTreeSaved;
use Statamic\Events\EntrySaved;
use Statamic\StaticCaching\Cacher;
use Statamic\Structures\CollectionTree;
use UAMSWebAetherKnowledgeBase\Services\KnowledgeBase\KnowledgeBaseEntryRestrictions;

/**
 * Clears the static cache when a restriction may have changed.
 *
 * A full static cache is served without the access gate, so a page cached while an
 * entry was open would still be served after it became restricted. Restriction is
 * inherited, moving an entry can change it, and any page on the site can list an
 * entry, so the whole cache is cleared.
 */
class InvalidateRestrictedKnowledgeBasePages
{
    /**
     * Create the listener.
     *
     * @param  KnowledgeBaseEntryRestrictions  $restrictions  Says whether any knowledge base restricts
     * @param  Cacher  $cacher  The static page cache
     */
    public function __construct(
        private readonly KnowledgeBaseEntryRestrictions $restrictions,
        private readonly Cacher $cacher
    ) {}

    /**
     * Clear the static cache after a knowledge base entry or its structure is saved.
     *
     * @param  EntrySaved|CollectionTreeSaved  $event  The dispatched event
     */
    public function handle(EntrySaved|CollectionTreeSaved $event): void
    {
        // Only changes to the knowledge base collection can move a restriction
        if ($this->handleOf($event) !== 'knowledge_bases') {
            return;
        }

        $this->restrictions->forget();

        // A saved knowledge base may have just turned restriction off, which leaves
        // cached listings without the entries it opened
        if ($this->savedRoot($event) || $this->restrictions->anyRestrictionEnabled()) {
            $this->cacher->flush();
        }
    }

    /**
     * Whether the event saved a knowledge base root.
     *
     * @param  EntrySaved|CollectionTreeSaved  $event  The dispatched event
     * @return bool Whether it did
     */
    private function savedRoot(EntrySaved|CollectionTreeSaved $event): bool
    {
        if (! $event instanceof EntrySaved) {
            return false;
        }

        $entry = $event->entry;

        // The events carry these types; the check narrows the untyped property
        // @pest-mutate-ignore: InstanceOfToTrue
        return $entry instanceof Entry && $this->restrictions->isRoot($entry);
    }

    /**
     * The handle of the collection the event concerns, or null when it names none.
     *
     * @param  EntrySaved|CollectionTreeSaved  $event  The dispatched event
     * @return string|null The collection handle
     */
    private function handleOf(EntrySaved|CollectionTreeSaved $event): ?string
    {
        if ($event instanceof EntrySaved) {
            $entry = $event->entry;
            // The events carry these types; the check narrows the untyped property
            // @pest-mutate-ignore: InstanceOfToTrue
            $handle = $entry instanceof Entry ? $entry->collectionHandle() : null;
        } else {
            $tree = $event->tree;
            // The events carry these types; the check narrows the untyped property
            // @pest-mutate-ignore: InstanceOfToTrue
            $handle = $tree instanceof CollectionTree ? $tree->handle() : null;
        }

        return is_string($handle) ? $handle : null;
    }
}
