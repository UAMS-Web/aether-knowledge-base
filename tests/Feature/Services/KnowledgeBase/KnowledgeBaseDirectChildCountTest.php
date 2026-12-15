<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Stache\Query\EntryQueryBuilder;
use Tests\Concerns\RequiresContentSubmodule;
use Tests\TestCase;
use UAMSWebAetherKnowledgeBase\Services\KnowledgeBase\KnowledgeBaseComputedFieldsService;

uses(TestCase::class, RequiresContentSubmodule::class);

/**
 * @covers \UAMSWebAetherKnowledgeBase\Services\KnowledgeBase\KnowledgeBaseComputedFieldsService
 *
 * The host-bound half of the direct child counts (UAMS-Web/uams-statamic-archive#886): the topic list
 * reads the precomputed counts, and they match the old per-card queries on real
 * content. The structure-walk cases run in the standalone suite, in
 * tests/Integration/Services/KnowledgeBase/KnowledgeBaseDirectChildCountTest.php.
 *
 * @command  php artisan test --compact tests/Feature/Services/KnowledgeBase/KnowledgeBaseDirectChildCountTest.php
 */
it('replaces the per-card count queries in the topic list with the precomputed computeds', function (): void {
    // The topic-list partial that renders each topic card's footer counts.
    $template = File::get(base_path('vendor/uams-web/aether-knowledge-base/resources/views/knowledge_bases/_topic_list.antlers.html'));

    // The per-card subtopic/article count queries must be gone (they caused the N+1).
    expect($template)->not->toContain('blueprint:is="topic" :parent:is="id" as="topic_children"');
    expect($template)->not->toContain('blueprint:is="article" :parent:is="id" as="article_children"');

    // The footer now reads the precomputed counts instead.
    expect($template)->toContain('direct_subtopic_count');
    expect($template)->toContain('direct_article_count');

    // The single topics-loop query that drives the list is unchanged.
    expect($template)->toContain('blueprint:is="topic" :parent:is="id" as="topics"');
});

it('matches the old per-card published parent query count on real content', function (): void {
    // Parity on real data: the new in-memory counts must equal the queries the old
    // template ran — collection:knowledge_bases blueprint:is="topic"|"article"
    // :parent:is="id" (published by the collection tag default). This exercises the
    // REAL Page::entry() / Tree::entry() resolution path (not a mock), proving both
    // the count parity and that the structure walk resolves entries on real content.
    $this->requireContentCollection('knowledge_bases');

    // Real published topics whose direct-child counts we compare.
    // `Entry::query()` is typed as the contract `QueryBuilder`; narrow each fluent
    // hop to the concrete `EntryQueryBuilder` (whose builder methods return mixed).
    /** @var EntryQueryBuilder $query */
    $query = EntryFacade::query();
    /** @var EntryQueryBuilder $query */
    $query = $query->where('collection', 'knowledge_bases');
    /** @var EntryQueryBuilder $query */
    $query = $query->where('blueprint', 'topic');
    /** @var EntryQueryBuilder $query */
    $query = $query->whereStatus('published');
    /** @var Collection<int, Entry> $topics */
    $topics = $query->get();
    $topics = $topics->take(25);

    // Skip when no published topic exists — an editorial fact, not a defect.
    $this->skipWithoutQualifyingContentEntry($topics->first(), 'published knowledge_bases topics');

    $service = new KnowledgeBaseComputedFieldsService;

    $topics->each(function (Entry $topic) use ($service): void {
        $id = $topic->id();

        // The query the old template ran per card (published default), by blueprint.
        /** @var EntryQueryBuilder $subtopicQuery */
        $subtopicQuery = EntryFacade::query();
        /** @var EntryQueryBuilder $subtopicQuery */
        $subtopicQuery = $subtopicQuery->where('collection', 'knowledge_bases');
        /** @var EntryQueryBuilder $subtopicQuery */
        $subtopicQuery = $subtopicQuery->where('parent', $id);
        /** @var EntryQueryBuilder $subtopicQuery */
        $subtopicQuery = $subtopicQuery->where('blueprint', 'topic');
        /** @var EntryQueryBuilder $subtopicQuery */
        $subtopicQuery = $subtopicQuery->whereStatus('published');
        /** @var int $expectedSubtopics */
        $expectedSubtopics = $subtopicQuery->count();

        /** @var EntryQueryBuilder $articleQuery */
        $articleQuery = EntryFacade::query();
        /** @var EntryQueryBuilder $articleQuery */
        $articleQuery = $articleQuery->where('collection', 'knowledge_bases');
        /** @var EntryQueryBuilder $articleQuery */
        $articleQuery = $articleQuery->where('parent', $id);
        /** @var EntryQueryBuilder $articleQuery */
        $articleQuery = $articleQuery->where('blueprint', 'article');
        /** @var EntryQueryBuilder $articleQuery */
        $articleQuery = $articleQuery->whereStatus('published');
        /** @var int $expectedArticles */
        $expectedArticles = $articleQuery->count();

        // The new precomputed counts must equal the queries they replaced.
        expect($service->resolveDirectSubtopicCount($topic))->toBe($expectedSubtopics);
        expect($service->resolveDirectArticleCount($topic))->toBe($expectedArticles);
    });
});
