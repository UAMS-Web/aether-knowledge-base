<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;

/**
 * An article's rating is a toggle button, and its count is announced when it changes.
 *
 * @command  vendor/bin/pest tests/Integration/Views/InteractionStatisticViewTest.php
 */

/**
 * Render the rating card of one reaction.
 */
function renderInteractionStatistic(): string
{
    $template = (string) file_get_contents(dirname(__DIR__, 3).'/resources/views/knowledge_bases/_interaction_statistic.antlers.html');

    return (string) Antlers::parse($template, [
        'reaction' => 'like',
        'interaction_type' => 'https://schema.org/LikeAction',
        'icon_class' => 'fa fa-thumbs-up',
        'action_label' => 'Like This Article',
        'count_label' => 'Like',
        'count' => 1200,
        'article_id' => 'kb-1',
        'article_title' => 'Care',
        'item_id' => 'article-reactions-like',
    ], true);
}

it('prints a rating as a toggle button', function (): void {
    $html = renderInteractionStatistic();

    expect(preg_match('/<button\b[^>]*>\s*Like This Article\s*<\/button>/', $html, $button))->toBe(1)
        ->and($button[0] ?? '')->toContain('type="button"')
        ->toContain('aria-pressed="false"')
        ->toContain('data-kb-reaction')
        ->toContain('data-reaction="like"')
        ->toContain('data-article-id="kb-1"')
        ->and($html)->not->toContain('<a');
});

it('announces a new count, whole and politely', function (): void {
    expect(renderInteractionStatistic())
        ->toMatch('/<span class="count" aria-live="polite" aria-atomic="true">\s*<span[^>]*data-reaction-count="like">1,200<\/span>\s*<span[^>]*data-reaction-label="like"[^>]*>Likes<\/span>\s*<\/span>/');
});

it('keeps the structured data of the count', function (): void {
    expect(renderInteractionStatistic())
        ->toContain('itemprop="https://schema.org/interactionStatistic" itemscope itemtype="https://schema.org/InteractionCounter"')
        ->toContain('<link itemprop="https://schema.org/interactionType" href="https://schema.org/LikeAction">')
        ->toContain('<span itemprop="https://schema.org/userInteractionCount" data-reaction-count="like">1,200</span>');
});
