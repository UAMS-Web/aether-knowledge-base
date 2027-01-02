<?php

declare(strict_types=1);

namespace UAMSWebAetherKnowledgeBase\Scopes;

use Statamic\Query\Builder;
use Statamic\Query\Scopes\Scope;
use UAMSWebAetherKnowledgeBase\Services\KnowledgeBase\KnowledgeBaseSubtreeArticleIds;

/**
 * A query scope that restricts a `knowledge_bases` query to the published `topic`
 * entries within one knowledge-base subtree.
 *
 * Applied by the Knowledge Base Topics block, which passes the chosen knowledge
 * base's id as `scope_root` and, to list only the topics directly below it,
 * `top_level`. Entries the visitor may not read are left to the
 * `hide_unreadable_entries` scope chained after this one.
 */
class KnowledgeBaseSubtreeTopics extends Scope
{
    /**
     * @param  KnowledgeBaseSubtreeArticleIds  $subtreeIds  Resolves the published entry ids within a subtree root
     */
    public function __construct(
        private readonly KnowledgeBaseSubtreeArticleIds $subtreeIds
    ) {}

    /**
     * Apply the scope to the query builder.
     *
     * @param  mixed  $query  The query builder (or any value when not bound to a query)
     * @param  mixed  $values  Tag parameters; carries `scope_root` and `top_level`
     */
    public function apply(
        mixed $query,
        mixed $values
    ): void {
        // Stop when the scope is not applied to a Statamic query builder
        if (! $query instanceof Builder) {
            return;
        }

        // Anything that cannot be read by key carries no parameters
        $values = is_array($values) || $values instanceof \ArrayAccess ? $values : [];
        $scopeRoot = $values['scope_root'] ?? null;
        $topLevel = (bool) ($values['top_level'] ?? false);

        // A query with no resolvable root matches nothing, never every knowledge base
        $topicIds = is_string($scopeRoot) && $scopeRoot !== ''
            ? $this->subtreeIds->topicsForRoot($scopeRoot, $topLevel)
            : [];

        $query->whereIn(
            'id',
            $topicIds
        );
    }
}
