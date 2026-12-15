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
 * Drops statically cached knowledge base pages when a restriction may have changed.
 *
 * A full static cache is served without the access gate, so a page cached while it was
 * open would still be served after it became restricted. Restriction is inherited, and
 * moving an entry can change it, so every knowledge base page is dropped while any
 * knowledge base enables restriction.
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
     * Drop the cached pages after a knowledge base entry or its structure is saved.
     *
     * @param  EntrySaved|CollectionTreeSaved  $event  The dispatched event
     */
    public function handle(EntrySaved|CollectionTreeSaved $event): void
    {
        // Only changes to the knowledge base collection can move a restriction
        if ($this->handleOf($event) !== 'knowledge_bases' || ! $this->restrictions->anyRestrictionEnabled()) {
            return;
        }

        $urls = [];
        foreach ($this->restrictions->entries() as $entry) {
            $url = $entry->absoluteUrl();

            if (is_string($url)) {
                $urls[] = $url;
            }
        }

        $this->cacher->invalidateUrls($urls);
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
            $handle = $entry instanceof Entry ? $entry->collectionHandle() : null;
        } else {
            $tree = $event->tree;
            $handle = $tree instanceof CollectionTree ? $tree->handle() : null;
        }

        return is_string($handle) ? $handle : null;
    }
}
