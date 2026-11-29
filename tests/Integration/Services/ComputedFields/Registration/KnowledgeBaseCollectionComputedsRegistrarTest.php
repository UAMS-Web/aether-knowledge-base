<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use UAMSWebAetherKnowledgeBase\Services\ComputedFields\Registration\KnowledgeBaseCollectionComputedsRegistrar;
use UAMSWebAetherKnowledgeBase\Services\KnowledgeBase\KnowledgeBaseComputedFieldsService;

covers(KnowledgeBaseCollectionComputedsRegistrar::class);

uses(MockeryPHPUnitIntegration::class);

/**
 * The registrar adds the structural computeds to `knowledge_bases` and delegates the ancestor
 * field map to the service. The sitemap-inclusion computed is not among them: it reads the
 * host's orphaned-ancestor resolver, so the host registers it.
 *
 * @command  vendor/bin/pest tests/Integration/Services/ComputedFields/Registration/KnowledgeBaseCollectionComputedsRegistrarTest.php
 */
it('registers the five knowledge_bases computeds and the ancestor field map', function (): void {
    $service = Mockery::mock(KnowledgeBaseComputedFieldsService::class);

    // The ancestor-inherited configuration computeds are registered via the service,
    // not Collection::computed, so assert that delegation happens exactly once.
    $service->shouldReceive('registerKnowledgeBaseComputedFieldsFromAncestor')->once();

    $captured = [];
    $callCount = 0;
    Collection::shouldReceive('computed')->andReturnUsing(
        function (mixed $collection, string $handle) use (&$captured, &$callCount): void {
            $callCount++;
            $captured[$handle] = $collection;
        }
    );

    new KnowledgeBaseCollectionComputedsRegistrar($service)->register();

    $expectedHandles = [
        'ancestor_restriction_enabled',
        'has_descendant_articles',
        'has_displayable_subtopics',
        'direct_subtopic_count',
        'direct_article_count',
    ];

    // Exactly one registration per handle (a duplicate would collapse in the keyed map).
    expect($callCount)->toBe(count($expectedHandles))
        ->and(array_keys($captured))->toEqualCanonicalizing($expectedHandles);

    // Every structural computed targets the knowledge_bases collection.
    foreach ($expectedHandles as $handle) {
        expect($captured[$handle])->toBe('knowledge_bases');
    }
});

it('delegates each structural computed to the resolver on the injected service', function (): void {
    $service = Mockery::mock(KnowledgeBaseComputedFieldsService::class);
    $service->shouldReceive('registerKnowledgeBaseComputedFieldsFromAncestor');

    $entry = Mockery::mock(Entry::class);

    // Each captured callback must forward the entry to its matching resolver.
    $service->shouldReceive('resolveHasDescendantArticles')->once()->with($entry)->andReturn(true);
    $service->shouldReceive('resolveDirectSubtopicCount')->once()->with($entry)->andReturn(4);

    $captured = [];
    Collection::shouldReceive('computed')->andReturnUsing(
        function (mixed $collection, string $handle, callable $callback) use (&$captured): void {
            $captured[$handle] = $callback;
        }
    );

    new KnowledgeBaseCollectionComputedsRegistrar($service)->register();

    expect(($captured['has_descendant_articles'])($entry, null))->toBeTrue()
        ->and(($captured['direct_subtopic_count'])($entry, null))->toBe(4);
});
