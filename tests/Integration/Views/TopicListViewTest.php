<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Statamic\Facades\Antlers;

/**
 * The topic cards of a knowledge base or topic page, split at the limit the editor set
 * in "Number of Topics to Display" or "Number of Subtopics to Display"
 * (UAMS-Web/aether-knowledge-base#186).
 *
 * The limit and the label of the control that shows the rest were read into variables
 * nothing used, so every topic printed whatever the fields held.
 *
 * @command php artisan test --compact tests/Integration/Views/TopicListViewTest.php
 */

/**
 * Stand in for the host's card components, so the render shows the template's own split.
 */
function topicListStubComponents(): void
{
    $stubs = kbRemoveAfterTest(sys_get_temp_dir().'/kb-topic-list-views-'.uniqid('', true));
    File::ensureDirectoryExists($stubs.'/page_builder/components');
    File::put($stubs.'/page_builder/components/_card_list.antlers.html', '<div class="card-list">{{ slot }}</div>');
    File::put($stubs.'/page_builder/components/_card_item.antlers.html', '<article class="card-item" id="{{ card_id }}">{{ slot }}</article>');
    File::put($stubs.'/page_builder/components/_card_image.antlers.html', '');
    File::put($stubs.'/page_builder/components/_card_body.antlers.html', '{{ slot }}');
    File::put($stubs.'/page_builder/components/_card_title.antlers.html', '<h3>{{ heading }}</h3>');
    File::put($stubs.'/page_builder/components/_card_footer.antlers.html', '');
    View::prependLocation($stubs);
}

/**
 * Topics as the collection tag yields them: the first four displayed, plus one with no article below it.
 *
 * @return list<array<string, mixed>>
 */
function topicListTopics(int $displayed): array
{
    $topics = [];
    foreach (range(1, $displayed) as $number) {
        $topics[] = ['id' => "t{$number}", 'title' => "Topic {$number}", 'url' => "/t{$number}", 'has_descendant_articles' => true];
    }

    // A topic with nothing below it is never displayed or counted
    $topics[] = ['id' => 'empty', 'title' => 'Empty topic', 'url' => '/empty', 'has_descendant_articles' => false];

    return $topics;
}

/**
 * Render the cards template as the topic list partial calls it.
 *
 * @param  array<array-key, mixed>  $values  Values to add or replace.
 */
function topicListRender(int $displayed, array $values = []): string
{
    $template = (string) file_get_contents(dirname(__DIR__, 3).'/resources/views/knowledge_bases/_topic_cards.antlers.html');

    return trim((string) Antlers::parse($template, [
        'topics' => topicListTopics($displayed),
        'card_limit' => -1,
        'show_all_label' => 'Show All',
        'list_label' => 'Topics',
        'list_label_singular' => 'Topic',
        'show_image' => false,
        'show_description' => false,
        'list_position' => 'card_list_1',
        ...$values,
    ], true));
}

/**
 * The titles of the topics printed in the HTML, in order.
 *
 * @return list<string>
 */
function topicListTitles(string $html): array
{
    preg_match_all('#<h3>(.*?)</h3>#', $html, $matches);

    return $matches[1];
}

beforeEach(function (): void {
    topicListStubComponents();
});

it('prints the first topics up to the limit, then a control with the configured label that holds the rest', function (): void {
    $html = topicListRender(4, ['card_limit' => 2, 'show_all_label' => 'See every topic']);

    // Split at the control, which comes after the first two
    [$visible, $rest] = explode('<details', $html, 2);

    expect(topicListTitles($visible))->toBe(['Topic 1', 'Topic 2'])
        ->and(topicListTitles($rest))->toBe(['Topic 3', 'Topic 4'])
        ->and($rest)->toContain('<summary>See every topic</summary>')
        ->and(substr_count($html, '<details'))->toBe(1);
});

it('prints every topic and no control when the limit is -1 or no smaller than the number of topics', function (int $limit): void {
    $html = topicListRender(4, ['card_limit' => $limit]);

    expect(topicListTitles($html))->toBe(['Topic 1', 'Topic 2', 'Topic 3', 'Topic 4'])
        ->and($html)->not->toContain('<details')
        ->and($html)->not->toContain('<summary>');
})->with([
    'minus one' => [-1],
    'zero' => [0],
    'the number of topics' => [4],
    'more than the topics' => [9],
]);

it('counts only displayed topics toward the limit', function (): void {
    // The topic with no article below it sits first in the data and still takes no place
    $topics = [...array_reverse(topicListTopics(3))];

    $html = topicListRender(3, ['topics' => $topics, 'card_limit' => 2]);
    [$visible, $rest] = explode('<details', $html, 2);

    expect(topicListTitles($visible))->toBe(['Topic 3', 'Topic 2'])
        ->and(topicListTitles($rest))->toBe(['Topic 1'])
        ->and($html)->not->toContain('Empty topic');
});

it('prints a limit of an unset field as every topic', function (): void {
    $html = topicListRender(3, ['card_limit' => null]);

    expect(topicListTitles($html))->toHaveCount(3)
        ->and($html)->not->toContain('<details');
});

it('falls back to the words Show All when the label is unset, and prints the label as text', function (?string $label, string $expected): void {
    $html = topicListRender(3, ['card_limit' => 1, 'show_all_label' => $label]);

    expect($html)->toContain("<summary>{$expected}</summary>");
})->with([
    'unset' => [null, 'Show All'],
    'markup' => ['<b>All</b>', '&lt;b&gt;All&lt;/b&gt;'],
]);
