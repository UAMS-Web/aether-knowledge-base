<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Query\Builder;
use UAMSWebAetherKnowledgeBase\Scopes\ValidArticleParent;

uses(MockeryPHPUnitIntegration::class);

/**
 * @covers \UAMSWebAetherKnowledgeBase\Scopes\ValidArticleParent
 *
 * Mutation: 100% on UAMSWebAetherKnowledgeBase\Scopes\ValidArticleParent (1 mutants, --covered-only).
 *
 * @command  php artisan test --compact tests/Unit/Scopes/ValidArticleParentScopeTest.php
 */
it('restricts the query to the topic blueprint when applied', function (): void {
    $scope = new ValidArticleParent;
    $query = Mockery::mock(Builder::class);
    $query->shouldReceive('where')
        ->once()
        ->with(
            'blueprint',
            'topic'
        )
        ->andReturnSelf();

    $scope->apply(
        $query,
        []
    );
});
