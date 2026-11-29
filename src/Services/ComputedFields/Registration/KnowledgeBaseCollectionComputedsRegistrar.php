<?php

declare(strict_types=1);

namespace UAMSWebAetherKnowledgeBase\Services\ComputedFields\Registration;

use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use UAMSWebAetherKnowledgeBase\Services\KnowledgeBase\KnowledgeBaseComputedFieldsService;

/**
 * Registers `knowledge_bases` collection computeds: structural flags and ancestor-
 * inherited configuration fields resolved by KnowledgeBaseComputedFieldsService.
 */
final readonly class KnowledgeBaseCollectionComputedsRegistrar
{
    /**
     * @param  KnowledgeBaseComputedFieldsService  $knowledgeBaseComputedFields  Resolves ancestor values, topic flags, and ancestor field map registrations.
     */
    public function __construct(
        private KnowledgeBaseComputedFieldsService $knowledgeBaseComputedFields
    ) {}

    /**
     * Register structural computeds then ancestor-mirrored configuration computeds.
     */
    public function register(): void
    {
        // Alias the injected services for shorter computed callbacks
        $kb = $this->knowledgeBaseComputedFields;

        // Register whether ancestor-driven content restriction applies to this entry
        Collection::computed(
            'knowledge_bases',
            'ancestor_restriction_enabled',
            fn (Entry $entry, mixed $_stored): bool => $kb->resolveAncestorRestrictionEnabled($entry)
        );

        // Register whether a topic has descendant articles for navigation or display
        Collection::computed(
            'knowledge_bases',
            'has_descendant_articles',
            fn (Entry $entry, mixed $_stored): bool => $kb->resolveHasDescendantArticles($entry)
        );

        // Register whether child topics expose displayable subtopic navigation
        Collection::computed(
            'knowledge_bases',
            'has_displayable_subtopics',
            fn (Entry $entry, mixed $_stored): bool => $kb->entryHasDisplayableSubtopics($entry)
        );

        // Register precomputed direct child counts for the topic-card footer. These
        // replace the per-card collection queries in _topic_list.antlers.html so the
        // listing's query count stays bounded regardless of how many cards render.
        Collection::computed(
            'knowledge_bases',
            'direct_subtopic_count',
            fn (Entry $entry, mixed $_stored): int => $kb->resolveDirectSubtopicCount($entry)
        );

        Collection::computed(
            'knowledge_bases',
            'direct_article_count',
            fn (Entry $entry, mixed $_stored): int => $kb->resolveDirectArticleCount($entry)
        );

        // Register ancestor-inherited knowledge base configuration computeds
        $kb->registerKnowledgeBaseComputedFieldsFromAncestor();
    }
}
