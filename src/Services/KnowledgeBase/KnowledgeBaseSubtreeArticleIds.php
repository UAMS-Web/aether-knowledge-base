<?php

declare(strict_types=1);

namespace UAMSWebAetherKnowledgeBase\Services\KnowledgeBase;

use Illuminate\Support\Collection;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Stache\Query\EntryQueryBuilder;
use Statamic\Structures\Page;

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

        // One bulk query narrows the descendant id-set to published articles,
        // rather than loading and inspecting each descendant individually.
        /** @var EntryQueryBuilder $entryQuery */
        $entryQuery = EntryFacade::query();

        // Restrict to the knowledge_bases collection
        $entryQuery->where(
            'collection',
            'knowledge_bases'
        );

        // Restrict to the descendant entry ids gathered from the structure
        $entryQuery->whereIn(
            'id',
            $descendantIds
        );

        // Restrict to article-blueprint descendants (terminal content only)
        $entryQuery->where(
            'blueprint',
            'article'
        );

        // Restrict to published articles: a draft or future-dated article is not a
        // reachable search result, mirroring the empty-suppression published gate.
        $entryQuery->whereStatus('published');

        // Reduce the matched article entries to their string ids
        /** @var Collection<int, Entry> $articles */
        $articles = $entryQuery->get();

        // Collect each article's string id (entry ids are strings; skip anything else)
        $articleIds = [];

        foreach ($articles as $article) {
            $id = $article->id();

            if ((is_string($id) || is_int($id)) && $id !== '') {
                $articleIds[] = (string) $id;
            }
        }

        // Return the published article ids within the subtree
        return $articleIds;
    }

    /**
     * List the ids of every descendant of an entry in its structure tree, in tree order.
     *
     * @param  string  $rootId  The entry whose subtree is read
     * @return list<string> The descendant ids; empty when the entry is missing or is not in a structured collection
     */
    private function descendantIds(
        string $rootId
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

        // Flatten the subtree (children and below, excluding the root) and keep the usable ids
        $ids = [];
        /** @var iterable<int, Page> $descendantPages */
        $descendantPages = $page->flattenedPages();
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
