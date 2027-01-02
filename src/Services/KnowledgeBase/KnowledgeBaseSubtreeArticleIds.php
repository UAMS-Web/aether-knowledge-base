<?php

declare(strict_types=1);

namespace UAMSWebAetherKnowledgeBase\Services\KnowledgeBase;

use Illuminate\Support\Collection;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Stache\Query\EntryQueryBuilder;
use Statamic\Structures\Page;
use Statamic\Structures\Pages;

/**
 * Resolves the published `article` entry IDs within a knowledge-base subtree
 * rooted at a given `knowledge_base` or `topic` entry.
 *
 * Knowledge-base search (UAMS-Web/uams-statamic-archive#506) is scoped to a subtree: searching from a KB root
 * spans the whole knowledge base, and searching from a topic spans that topic and
 * its descendants. Both are the same operation rooted at a different entry. The
 * result is the id-set the `knowledge_base_subtree_articles` search query scope
 * intersects against, so a subtree search only surfaces terminal article content -
 * never an empty topic/root that would 302-redirect on click (UAMS-Web/uams-statamic-archive#215/UAMS-Web/uams-statamic-archive#216).
 */
class KnowledgeBaseSubtreeArticleIds
{
    /**
     * Build the published `article` entry IDs within the subtree rooted at the
     * given entry (its descendants at any depth, never the root itself, a root is
     * a `knowledge_base` or `topic`, never an article).
     *
     * Returns an empty list when the root is missing, is not part of a structured
     * tree, or has no published descendant article.
     *
     * @param  string  $rootId  The `knowledge_bases` entry ID to root the subtree at
     * @return list<string> Published `article` entry IDs within the subtree
     */
    public function forRoot(
        string $rootId
    ): array {
        // Collect every descendant id from the root's structure subtree; excludes the root.
        $descendantIds = $this->descendantIds($rootId);

        // Stop when the root has no descendants (an empty or leaf subtree)
        if ($descendantIds === []) {
            return [];
        }

        // Narrow the descendant id-set to published articles: a draft or future-dated article is not a
        // reachable search result, mirroring the empty-suppression published gate
        return $this->publishedIds(
            $descendantIds,
            'article'
        );
    }

    /**
     * Build the published `topic` entry IDs within the subtree rooted at the given entry.
     *
     * @param  string  $rootId  The `knowledge_bases` entry ID to root the subtree at
     * @param  bool  $topLevelOnly  Keep only the topics directly below the root
     * @return list<string> Published `topic` entry IDs within the subtree
     */
    public function topicsForRoot(
        string $rootId,
        bool $topLevelOnly = false
    ): array {
        // Read the descendant ids, or only the children of the root
        $ids = $this->descendantIds(
            $rootId,
            $topLevelOnly
        );

        // Stop when there is nothing to filter
        if ($ids === []) {
            return [];
        }

        // Narrow the id-set to published topics in one query
        return $this->publishedIds(
            $ids,
            'topic'
        );
    }

    /**
     * Narrow a set of entry ids to the published entries of one blueprint.
     *
     * @param  list<string>  $ids  The entry ids to narrow
     * @param  string  $blueprint  The blueprint handle to keep
     * @return list<string> The matching ids
     */
    private function publishedIds(
        array $ids,
        string $blueprint
    ): array {
        // One bulk query narrows the id-set, rather than loading each entry
        /** @var EntryQueryBuilder $entryQuery */
        $entryQuery = EntryFacade::query();

        // Restrict to the knowledge_bases collection
        $entryQuery->where(
            'collection',
            'knowledge_bases'
        );

        // Restrict to the ids gathered from the structure
        $entryQuery->whereIn(
            'id',
            $ids
        );

        // Restrict to the requested blueprint
        $entryQuery->where(
            'blueprint',
            $blueprint
        );

        // Restrict to published entries
        $entryQuery->whereStatus('published');

        // Reduce the matched entries to their string ids
        /** @var Collection<int, Entry> $entries */
        $entries = $entryQuery->get();

        $matched = [];

        foreach ($entries as $entry) {
            $id = $entry->id();

            // Skip ids that are not usable scalars
            if ((is_string($id) || is_int($id)) && $id !== '') {
                $matched[] = (string) $id;
            }
        }

        return $matched;
    }

    /**
     * List the ids of every descendant of an entry in its structure tree, in tree order.
     *
     * @param  string  $rootId  The entry whose subtree is read
     * @param  bool  $childrenOnly  Keep only the entry's own children
     * @return list<string> The descendant ids; empty when the entry is missing or is not in a structured collection
     */
    private function descendantIds(
        string $rootId,
        bool $childrenOnly = false
    ): array {
        // Load the root; a deleted id has no descendants
        $root = EntryFacade::find($rootId);

        // Stop when the root cannot be loaded
        if (! $root instanceof Entry) {
            return [];
        }

        // Resolve the root's structure page; null when the collection has no tree
        $page = $root->page();

        // Stop when the root is not part of a structured collection
        if (! $page instanceof Page) {
            return [];
        }

        // Flatten the subtree (children and below, excluding the root), or read only its own
        // children, and keep the usable ids
        $ids = [];
        $children = $childrenOnly ? $page->pages() : null;
        /** @var iterable<int, Page> $descendantPages */
        $descendantPages = $children instanceof Pages ? $children->all() : $page->flattenedPages();
        foreach ($descendantPages as $descendantPage) {
            $id = $descendantPage->id();

            // Skip ids that are not usable scalars
            if ((is_string($id) || is_int($id)) && $id !== '') {
                $ids[] = (string) $id;
            }
        }

        // Return the ordered ids
        return $ids;
    }
}
