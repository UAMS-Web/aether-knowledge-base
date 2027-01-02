<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Statamic\Entries\Collection as EntriesCollection;
use Statamic\Entries\Entry;
use Statamic\Facades\Antlers;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry as EntryFacade;

/**
 * The knowledge base views print an editor's plain text fields as text.
 *
 * @command  vendor/bin/pest tests/Integration/Views/PlainTextFieldsViewTest.php
 */

/**
 * Render one of the add-on's templates as a site's own template is rendered.
 *
 * @param  string  $view  The template's path under `resources/views`, without its extension.
 * @param  array<string, mixed>  $values  The values in scope.
 */
function plainTextRender(string $view, array $values): string
{
    $template = (string) file_get_contents(dirname(__DIR__, 3)."/resources/views/{$view}.antlers.html");

    return (string) Antlers::parse($template, $values, true);
}

it('prints the topic and article titles of a topic box as text', function (): void {
    // Give articles a blueprint of this test's own
    $blueprints = kbRemoveAfterTest(sys_get_temp_dir().'/kb-plain-text-'.uniqid('', true));
    File::ensureDirectoryExists($blueprints);
    File::put($blueprints.'/article.yaml', "title: Article\nsections:\n  main:\n    display: Main\n    fields:\n      - { handle: title, field: { type: text } }\n");
    Blueprint::addNamespace('collections.knowledge_bases', $blueprints);

    // Keep what this test saves in a folder no other worker reads
    $content = isolateStacheDirectories();

    // Save one article whose title holds typed markup and an entity
    /** @var EntriesCollection $collection */
    $collection = CollectionFacade::make('knowledge_bases');
    $collection->save();
    /** @var Entry $article */
    $article = EntryFacade::make();
    $article->collection('knowledge_bases');
    $article->blueprint('article');
    $article->id('marked');
    $article->slug('marked');
    $article->data(['title' => 'Article<b>x</b>&amp;']);
    $article->saveQuietly();

    $html = plainTextRender('page_builder/components/_block_kb_topic_box', [
        'id' => 'topic',
        'title' => 'Topic<b>x</b>',
        'topic_source' => 'all',
        'topic_article_limit' => 4,
    ]);

    removeIsolatedStache($content);

    // Expect both titles as typed, escaped once
    expect($html)->toContain('Topic&lt;b&gt;x&lt;/b&gt;')
        ->toContain('Article&lt;b&gt;x&lt;/b&gt;&amp;')
        ->not->toContain('<b>')
        ->not->toContain('&amp;amp;');
});

it('prints quotation marks in the search bar title and placeholder', function (): void {
    // Stand in for the page builder wrappers, which need the host's theme
    $stubs = kbRemoveAfterTest(sys_get_temp_dir().'/kb-plain-text-views-'.uniqid('', true));
    File::ensureDirectoryExists($stubs.'/page_builder/components');
    File::put($stubs.'/page_builder/_uamsweb_block.antlers.html', '{{ slot }}');
    File::put($stubs.'/page_builder/components/_container_row.antlers.html', '{{ slot }}');
    File::put($stubs.'/page_builder/components/_block_header.antlers.html', '');
    View::prependLocation($stubs);

    $html = plainTextRender('knowledge_bases/_search_bar', [
        'id' => 'topic',
        'current_blueprint' => 'topic',
        'topic_search_query' => true,
        'topic_search_bar_title' => 'Find "help"',
        'topic_search_placeholder' => 'Try "forms"',
    ]);

    // Expect the quotes as typed
    expect($html)->toContain('content="Find &quot;help&quot;"')
        ->toContain('placeholder="Try &quot;forms&quot;"');
});

it('prints the count labels of a topic card as text', function (int $count, string $subtopics, string $articles): void {
    // Take the two count strings from the topic card, without the rest of the card
    $template = (string) file_get_contents(dirname(__DIR__, 3).'/resources/views/knowledge_bases/_topic_card.antlers.html');
    $start = strpos($template, '{{ $topic_subtopic_count = null }}');
    $end = strpos($template, '{{# If there are nested subtopics or articles');
    expect($start)->toBeInt()->and($end)->toBeInt();
    $counts = substr($template, (int) $start, (int) $end - (int) $start);

    $html = (string) Antlers::parse($counts.'[{{ $topic_subtopic_count }}|{{ $topic_article_count }}]', [
        'direct_subtopic_count' => $count,
        'direct_article_count' => $count,
        'subtopic_label' => 'Topics & "more"',
        'subtopic_label_singular' => 'Topic & "one"',
        'topic_article_label' => 'Articles & "more"',
        'topic_article_label_singular' => 'Article & "one"',
    ], true);

    expect($html)->toContain("[{$subtopics}|{$articles}]");
})->with([
    'one of each' => [1, '1 Topic &amp; &quot;one&quot;', '1 Article &amp; &quot;one&quot;'],
    'more than a thousand' => [1200, '1,200 Topics &amp; &quot;more&quot;', '1,200 Articles &amp; &quot;more&quot;'],
]);
