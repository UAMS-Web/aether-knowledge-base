<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Fields\Blueprint;
use UAMSWeb\Aether\Publishing\Support\Entries\EntryAccess;
use UAMSWebAetherKnowledgeBase\Services\KnowledgeBase\ArticleEngagementRequestResolver;
use UAMSWebAetherKnowledgeBase\Services\KnowledgeBase\KnowledgeBaseComputedFieldsService;

covers(ArticleEngagementRequestResolver::class);

uses(MockeryPHPUnitIntegration::class);

/**
 * Every gate the engagement endpoints rely on, one failing at a time, with doubles
 * so no content store is needed: the id, the entry type, the collection, the
 * blueprint, the status and the visitor's access, and the rating toggle.
 *
 * @command  php artisan test --compact tests/Integration/Services/KnowledgeBase/ArticleEngagementRequestResolverGateTest.php
 */

/**
 * An article entry double that passes every gate unless told otherwise.
 *
 * @param  string  $collection  The collection handle it reports
 * @param  string  $blueprintHandle  The blueprint handle it reports
 * @param  string  $status  The status it reports
 */
function engagementGateEntry(string $collection = 'knowledge_bases', string $blueprintHandle = 'article', string $status = 'published'): Entry&MockInterface
{
    $blueprint = Mockery::mock(Blueprint::class);
    $blueprint->shouldReceive('handle')->andReturn($blueprintHandle);

    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('collectionHandle')->andReturn($collection);
    $entry->shouldReceive('blueprint')->andReturn($blueprint);
    $entry->shouldReceive('status')->andReturn($status);

    return $entry;
}

/**
 * A resolver whose access gate answers the given way.
 */
function engagementGateResolver(bool $readable = true): ArticleEngagementRequestResolver
{
    $access = Mockery::mock(EntryAccess::class);
    $access->shouldReceive('canView')->andReturn($readable);

    return new ArticleEngagementRequestResolver(Mockery::mock(KnowledgeBaseComputedFieldsService::class), $access);
}

it('resolves a published, readable knowledge_bases article to the very entry', function (): void {
    $entry = engagementGateEntry();
    EntryFacade::shouldReceive('find')->once()->with('article-1')->andReturn($entry);

    expect(engagementGateResolver()->resolvePublishedArticle('article-1'))->toBe($entry);
});

it('resolves nothing for an absent or empty id, without looking an entry up', function (?string $id): void {
    EntryFacade::shouldReceive('find')->never();

    expect(engagementGateResolver()->resolvePublishedArticle($id))->toBeNull();
})->with([
    'null' => [null],
    'empty' => [''],
]);

it('resolves nothing for an id that names no entry', function (): void {
    EntryFacade::shouldReceive('find')->once()->with('missing')->andReturnNull();

    expect(engagementGateResolver()->resolvePublishedArticle('missing'))->toBeNull();
});

it('resolves nothing for an implementation that is not the Statamic entry class', function (): void {
    EntryFacade::shouldReceive('find')->once()->with('foreign')->andReturn(Mockery::mock(EntryContract::class));

    expect(engagementGateResolver()->resolvePublishedArticle('foreign'))->toBeNull();
});

it('resolves nothing for an entry in another collection', function (): void {
    EntryFacade::shouldReceive('find')->once()->with('post-1')->andReturn(engagementGateEntry(collection: 'posts'));

    expect(engagementGateResolver()->resolvePublishedArticle('post-1'))->toBeNull();
});

it('resolves nothing for a blueprint other than article', function (): void {
    EntryFacade::shouldReceive('find')->once()->with('topic-1')->andReturn(engagementGateEntry(blueprintHandle: 'topic'));

    expect(engagementGateResolver()->resolvePublishedArticle('topic-1'))->toBeNull();
});

it('resolves nothing for an article that is not published', function (string $status): void {
    EntryFacade::shouldReceive('find')->once()->with('article-2')->andReturn(engagementGateEntry(status: $status));

    expect(engagementGateResolver()->resolvePublishedArticle('article-2'))->toBeNull();
})->with(['draft', 'scheduled', 'expired']);

it('resolves nothing for an article the visitor may not read, as for an unknown id', function (): void {
    EntryFacade::shouldReceive('find')->once()->with('restricted')->andReturn(engagementGateEntry());

    expect(engagementGateResolver(readable: false)->resolvePublishedArticle('restricted'))->toBeNull();
});

it('asks the access gate about the article it resolved, and only after the cheaper gates', function (): void {
    $entry = engagementGateEntry(status: 'draft');
    EntryFacade::shouldReceive('find')->once()->with('draft-1')->andReturn($entry);
    $access = Mockery::mock(EntryAccess::class);
    $access->shouldReceive('canView')->never();

    $resolver = new ArticleEngagementRequestResolver(Mockery::mock(KnowledgeBaseComputedFieldsService::class), $access);

    expect($resolver->resolvePublishedArticle('draft-1'))->toBeNull();
});

it('hands the resolved article to the access gate', function (): void {
    $entry = engagementGateEntry();
    EntryFacade::shouldReceive('find')->once()->with('article-3')->andReturn($entry);
    $access = Mockery::mock(EntryAccess::class);
    $access->shouldReceive('canView')->once()->with($entry)->andReturnTrue();

    $resolver = new ArticleEngagementRequestResolver(Mockery::mock(KnowledgeBaseComputedFieldsService::class), $access);

    expect($resolver->resolvePublishedArticle('article-3'))->toBe($entry);
});

it('reports ratings enabled only for an ancestor toggle of exactly true, defaulting to off', function (mixed $stored, bool $expected): void {
    $article = Mockery::mock(Entry::class);
    $computed = Mockery::mock(KnowledgeBaseComputedFieldsService::class);
    $computed->shouldReceive('getKnowledgeBaseAncestorValue')
        ->once()
        ->with($article, 'article_rating_query', false)
        ->andReturn($stored);

    $resolver = new ArticleEngagementRequestResolver($computed, Mockery::mock(EntryAccess::class));

    expect($resolver->ratingEnabled($article))->toBe($expected);
})->with([
    'true' => [true, true],
    'false' => [false, false],
    'truthy string' => ['yes', false],
    'one' => [1, false],
]);
