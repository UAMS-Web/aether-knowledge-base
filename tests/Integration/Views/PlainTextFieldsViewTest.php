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
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;

uses(PreventsSavingStacheItemsToDisk::class);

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
    $blueprints = sys_get_temp_dir().'/kb-plain-text-'.uniqid('', true);
    File::ensureDirectoryExists($blueprints);
    File::put($blueprints.'/article.yaml', "title: Article\nsections:\n  main:\n    display: Main\n    fields:\n      - { handle: title, field: { type: text } }\n");
    Blueprint::addNamespace('collections.knowledge_bases', $blueprints);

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

    // Expect both titles as typed, escaped once
    expect($html)->toContain('Topic&lt;b&gt;x&lt;/b&gt;')
        ->toContain('Article&lt;b&gt;x&lt;/b&gt;&amp;')
        ->not->toContain('<b>')
        ->not->toContain('&amp;amp;');
});

it('keeps the search bar title and placeholder inside their attributes', function (): void {
    // Stand in for the page builder wrappers, which need the host's theme
    $stubs = sys_get_temp_dir().'/kb-plain-text-views-'.uniqid('', true);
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

    // Expect the quotes escaped
    expect($html)->toContain('content="Find &quot;help&quot;"')
        ->toContain('placeholder="Try &quot;forms&quot;"');
});
