<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Fields\Blueprint;
use UAMSWeb\Aether\Publishing\Support\Entries\EntryAccess;
use UAMSWebAetherKnowledgeBase\Http\Controllers\KnowledgeBase\ArticleReactionController;
use UAMSWebAetherKnowledgeBase\Services\KnowledgeBase\ArticleEngagementRequestResolver;
use UAMSWebAetherKnowledgeBase\Services\KnowledgeBase\ArticleEngagementService;
use UAMSWebAetherKnowledgeBase\Services\KnowledgeBase\ArticleEngagementSession;
use UAMSWebAetherKnowledgeBase\Services\KnowledgeBase\CrawlerDetector;
use UAMSWebAetherKnowledgeBase\Services\KnowledgeBase\KnowledgeBaseComputedFieldsService;

covers(ArticleReactionController::class);

uses(MockeryPHPUnitIntegration::class);

/**
 * The react endpoint answers an article the visitor may not read as it answers an
 * unknown id, before it looks at ratings, the reaction or the counters, and still
 * counts a reaction from a visitor who may read the article.
 *
 * @command  php artisan test --compact tests/Integration/Http/Controllers/KnowledgeBase/ArticleReactionControllerAccessTest.php
 */

/**
 * A reaction controller whose resolver's access gate answers the given way.
 *
 * @return array{
 *     controller: ArticleReactionController,
 *     store: ArticleEngagementService&MockInterface,
 *     session: ArticleEngagementSession&MockInterface,
 *     computed: KnowledgeBaseComputedFieldsService&MockInterface
 * }
 */
function reactionAccessHarness(bool $readable): array
{
    /** @var ArticleEngagementService&MockInterface $store */
    $store = Mockery::mock(ArticleEngagementService::class);
    /** @var ArticleEngagementSession&MockInterface $session */
    $session = Mockery::mock(ArticleEngagementSession::class);
    /** @var CrawlerDetector&MockInterface $crawler */
    $crawler = Mockery::mock(CrawlerDetector::class);
    $crawler->shouldReceive('isBot')->andReturnFalse();
    /** @var KnowledgeBaseComputedFieldsService&MockInterface $computed */
    $computed = Mockery::mock(KnowledgeBaseComputedFieldsService::class);
    /** @var EntryAccess&MockInterface $access */
    $access = Mockery::mock(EntryAccess::class);
    $access->shouldReceive('canView')->andReturn($readable);

    EntryFacade::shouldReceive('find')->with('article-1')->andReturn(reactionAccessArticle());

    return [
        'controller' => new ArticleReactionController(
            $store,
            new ArticleEngagementRequestResolver($computed, $access),
            $session,
            $crawler,
        ),
        'store' => $store,
        'session' => $session,
        'computed' => $computed,
    ];
}

/**
 * A published knowledge_bases article double.
 */
function reactionAccessArticle(): Entry
{
    $blueprint = Mockery::mock(Blueprint::class);
    $blueprint->shouldReceive('handle')->andReturn('article');

    $article = Mockery::mock(Entry::class);
    $article->shouldReceive('collectionHandle')->andReturn('knowledge_bases');
    $article->shouldReceive('blueprint')->andReturn($blueprint);
    $article->shouldReceive('status')->andReturn('published');

    return $article;
}

it('answers 404 and counts nothing for an article the visitor may not read', function (): void {
    $harness = reactionAccessHarness(readable: false);
    $harness['computed']->shouldReceive('getKnowledgeBaseAncestorValue')->never();
    $harness['store']->shouldReceive('applyReaction')->never();
    $harness['store']->shouldReceive('counts')->never();
    $harness['session']->shouldReceive('setReaction')->never();

    $response = ($harness['controller'])(
        Request::create('/!/kb/articles/article-1/react', 'POST', ['reaction' => 'like']),
        'article-1',
    );

    expect($response->getStatusCode())->toBe(404)
        ->and($response->getData(true))->toBe(['error' => 'Article not found.']);
});

it('counts a reaction from a visitor who may read the article', function (): void {
    $harness = reactionAccessHarness(readable: true);
    $counts = ['views' => 3, 'likes' => 1, 'dislikes' => 0, 'net' => 1];
    $harness['computed']->shouldReceive('getKnowledgeBaseAncestorValue')->once()->andReturnTrue();
    $harness['store']->shouldReceive('isReaction')->with('like')->andReturnTrue();
    $harness['session']->shouldReceive('reactionFor')->with('article-1')->andReturn(null, 'like');
    $harness['store']->shouldReceive('applyReaction')->once()->with('article-1', null, 'like')->andReturn(['reaction' => 'like', 'counts' => $counts]);
    $harness['session']->shouldReceive('setReaction')->once()->with('article-1', 'like');

    $response = ($harness['controller'])(
        Request::create('/!/kb/articles/article-1/react', 'POST', ['reaction' => 'like']),
        'article-1',
    );

    expect($response->getStatusCode())->toBe(200)
        ->and($response->getData(true))->toBe(['views' => 3, 'likes' => 1, 'dislikes' => 0, 'net' => 1, 'reaction' => 'like']);
});
