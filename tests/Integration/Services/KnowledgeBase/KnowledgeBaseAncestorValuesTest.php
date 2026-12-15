<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use Statamic\Entries\Entry;
use Statamic\Facades\Blink;
use Statamic\Facades\Blueprint as BlueprintFacade;
use Statamic\Facades\Collection;
use UAMSWebAetherKnowledgeBase\Services\KnowledgeBase\KnowledgeBaseComputedFieldsService;

covers(KnowledgeBaseComputedFieldsService::class);

uses(MockeryPHPUnitIntegration::class);

/**
 * The ancestor-inherited values of {@see KnowledgeBaseComputedFieldsService}: which
 * handle each computed field reads, what a knowledge_base entry and a topic or article
 * answer, the restriction toggle, and the structure walk's guard for an entry with no
 * structure. Doubles only, so no content store is needed.
 *
 * @command  php artisan test --compact tests/Integration/Services/KnowledgeBase/KnowledgeBaseAncestorValuesTest.php
 */
beforeEach(function (): void {
    Blink::flush();
});

/**
 * An entry double of the given blueprint handle whose stored values come from the map.
 *
 * @param  array<string, mixed>  $values  Stored values by field handle
 */
function ancestorValuesEntry(string $blueprintHandle, array $values = []): Entry&MockInterface
{
    $blueprint = Mockery::mock();
    $blueprint->shouldReceive('handle')->andReturn($blueprintHandle);

    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('blueprint')->andReturn($blueprint);
    $entry->shouldReceive('get')->andReturnUsing(fn (string $handle): mixed => $values[$handle] ?? null);

    return $entry;
}

/**
 * A service whose structure walk answers with the given ancestor.
 *
 * @return KnowledgeBaseComputedFieldsService&MockInterface
 */
function ancestorValuesService(?Entry $ancestor): KnowledgeBaseComputedFieldsService
{
    /** @var KnowledgeBaseComputedFieldsService&MockInterface $service */
    $service = Mockery::mock(KnowledgeBaseComputedFieldsService::class)->makePartial();
    $service->shouldReceive('findKnowledgeBaseAncestor')->andReturn($ancestor);

    return $service;
}

it('finds no ancestor, and never reads the page, for an entry with no structure', function (): void {
    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('hasStructure')->once()->andReturnFalse();
    $entry->shouldReceive('page')->never();
    $entry->shouldReceive('id')->never();

    expect((new KnowledgeBaseComputedFieldsService)->findKnowledgeBaseAncestor($entry))->toBeNull();
});

it('never walks to an ancestor for a knowledge_base root, whose restriction is its own', function (): void {
    /** @var KnowledgeBaseComputedFieldsService&MockInterface $service */
    $service = Mockery::mock(KnowledgeBaseComputedFieldsService::class)->makePartial();
    $service->shouldReceive('findKnowledgeBaseAncestor')->never();

    expect($service->resolveAncestorRestrictionEnabled(ancestorValuesEntry('knowledge_base', ['restriction_enabled' => true])))->toBeFalse();
});

it('reads the ancestor restriction toggle for a topic or article, true only when exactly true', function (string $blueprint, mixed $stored, bool $expected): void {
    $ancestor = ancestorValuesEntry('knowledge_base', ['restriction_enabled' => $stored]);
    $service = ancestorValuesService($ancestor);

    expect($service->resolveAncestorRestrictionEnabled(ancestorValuesEntry($blueprint)))->toBe($expected);
})->with([
    'article, on' => ['article', true, true],
    'topic, on' => ['topic', true, true],
    'article, off' => ['article', false, false],
    'article, unset' => ['article', null, false],
    'article, truthy string' => ['article', 'yes', false],
    'article, one' => ['article', 1, false],
]);

it('reports restriction off for a topic or article with no ancestor', function (): void {
    expect(ancestorValuesService(null)->resolveAncestorRestrictionEnabled(ancestorValuesEntry('article')))->toBeFalse();
});

it('answers a knowledge_base entry from its own stored value, else the default', function (): void {
    $service = new KnowledgeBaseComputedFieldsService;
    $own = ancestorValuesEntry('knowledge_base', ['toc_label' => 'Stored', 'zero' => 0, 'off' => false]);

    expect($service->getKnowledgeBaseAncestorValue($own, 'toc_label', 'Default'))->toBe('Stored')
        ->and($service->getKnowledgeBaseAncestorValue($own, 'missing', 'Default'))->toBe('Default')
        ->and($service->getKnowledgeBaseAncestorValue($own, 'zero', 'Default'))->toBe(0)
        ->and($service->getKnowledgeBaseAncestorValue($own, 'off', true))->toBeFalse()
        ->and($service->getKnowledgeBaseAncestorValue($own, 'missing'))->toBeNull();
});

it('answers a topic or article from its ancestor, else the default', function (): void {
    $ancestor = ancestorValuesEntry('knowledge_base', ['toc_label' => 'Inherited', 'zero' => 0]);
    $service = ancestorValuesService($ancestor);
    $article = ancestorValuesEntry('article', ['toc_label' => 'Own value is ignored']);

    expect($service->getKnowledgeBaseAncestorValue($article, 'toc_label', 'Default'))->toBe('Inherited')
        ->and($service->getKnowledgeBaseAncestorValue($article, 'missing', 'Default'))->toBe('Default')
        ->and($service->getKnowledgeBaseAncestorValue($article, 'zero', 'Default'))->toBe(0);
});

it('answers the default for a topic or article with no ancestor', function (): void {
    $article = ancestorValuesEntry('article', ['toc_label' => 'Own value is ignored']);

    expect(ancestorValuesService(null)->getKnowledgeBaseAncestorValue($article, 'toc_label', 'Default'))->toBe('Default');
});

it('reads a blueprint default once and remembers it, including a null one', function (): void {
    BlueprintFacade::shouldReceive('find')->twice()->andReturnNull();
    $service = new KnowledgeBaseComputedFieldsService;
    $read = new ReflectionMethod($service, 'knowledgeBaseFieldDefault');

    // Both blueprint handles are tried once, then the answer is remembered
    expect($read->invoke($service, 'toc_label'))->toBeNull()
        ->and($read->invoke($service, 'toc_label'))->toBeNull();
});

it('answers null when neither the host copy nor the served blueprint exists', function (): void {
    BlueprintFacade::shouldReceive('find')->with('collections.knowledge_bases.knowledge_base')->once()->andReturnNull();
    BlueprintFacade::shouldReceive('find')->with('collections.knowledge_bases::knowledge_base')->once()->andReturnNull();
    $service = new KnowledgeBaseComputedFieldsService;

    expect(new ReflectionMethod($service, 'blueprintFieldDefault')->invoke($service, 'toc_label'))->toBeNull();
});

it('registers each ancestor computed under its own handle, reading its own source field', function (): void {
    $expected = [
        'knowledge_base_title' => 'title',
        'knowledge_base_restriction_enabled' => 'restriction_enabled',
        'knowledge_base_restriction_global_query' => 'restriction_global_query',
        'knowledge_base_restriction_message' => 'restriction_message',
        'knowledge_base_restriction_category' => 'restriction_category',
        'knowledge_base_restriction_users' => 'restriction_users',
        'knowledge_base_restriction_user_roles' => 'restriction_user_roles',
        'knowledge_base_restriction_user_groups' => 'restriction_user_groups',
        'topic_label' => 'topic_label',
        'topic_label_singular' => 'topic_label_singular',
        'article_rating_query' => 'article_rating_query',
        'topic_search_query' => 'topic_search_query',
        'topic_search_bar_title' => 'topic_search_bar_title',
        'topic_search_placeholder' => 'topic_search_placeholder',
        'subtopic_label' => 'subtopic_label',
        'subtopic_label_singular' => 'subtopic_label_singular',
        'subtopic_limit' => 'subtopic_limit',
        'subtopic_description_query' => 'subtopic_description_query',
        'subtopic_image_query' => 'subtopic_image_query',
        'show_all_subtopics_label' => 'show_all_subtopics_label',
        'topic_article_label' => 'topic_article_label',
        'topic_article_label_singular' => 'topic_article_label_singular',
        'topic_article_count' => 'topic_article_count',
        'topic_article_show_all_label' => 'topic_article_show_all_label',
        'topic_article_last_modified_query' => 'topic_article_last_modified_query',
        'topic_article_description_query' => 'topic_article_description_query',
        'topic_article_image_query' => 'topic_article_image_query',
        'topic_article_view_count_query' => 'topic_article_view_count_query',
        'topic_article_like_count_query' => 'topic_article_like_count_query',
        'topic_article_dislike_count_query' => 'topic_article_dislike_count_query',
        'article_last_modified_query' => 'article_last_modified_query',
        'article_last_modified_label' => 'article_last_modified_label',
        'article_creator_query' => 'article_creator_query',
        'article_estimated_reading_time_query' => 'article_estimated_reading_time_query',
        'toc_query' => 'toc_query',
        'toc_heading_exclude' => 'toc_heading_exclude',
        'toc_label' => 'toc_label',
        'attachments_label' => 'attachments_label',
        'related_articles_query' => 'related_articles_query',
        'related_articles_label' => 'related_articles_label',
    ];

    $captured = [];
    $calls = 0;
    Collection::shouldReceive('computed')->andReturnUsing(
        function (string $collection, string $handle, callable $callback) use (&$captured, &$calls): void {
            $calls++;
            $captured[$handle] = ['collection' => $collection, 'callback' => $callback];
        }
    );
    BlueprintFacade::shouldReceive('find')->andReturnNull();

    (new KnowledgeBaseComputedFieldsService)->registerKnowledgeBaseComputedFieldsFromAncestor();

    // One registration per handle, none dropped or repeated
    expect($calls)->toBe(count($expected))
        ->and(array_keys($captured))->toBe(array_keys($expected));

    foreach ($expected as $computed => $source) {
        // A knowledge_base entry answers each computed from the one source field named for it
        $entry = ancestorValuesEntry('knowledge_base', [$source => 'value of '.$source]);

        expect($captured[$computed]['collection'])->toBe('knowledge_bases')
            ->and(($captured[$computed]['callback'])($entry))->toBe('value of '.$source);
    }
});
