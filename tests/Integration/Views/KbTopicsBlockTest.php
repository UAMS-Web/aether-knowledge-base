<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Statamic\Facades\Antlers;

/**
 * Whether the knowledge base topics block renders, by its "Include a link to the
 * knowledge base page?" switch (UAMS-Web/aether-knowledge-base#154).
 *
 * The template treats `more_query` as required with `more_query != null`. Antlers
 * compares loosely, so an off switch (`false`) and an unset one (`null`) both read as
 * missing and hid the whole block, with no message for the editor. The switch is
 * optional: only a block with it on needs the link heading, text and URL.
 *
 * @command php artisan test --compact tests/Integration/Views/KbTopicsBlockTest.php
 */

/**
 * Stand in for the page builder wrappers the block is drawn inside, which need the
 * host's theme, so the template's own conditions are what the render shows.
 */
function kbTopicsStubWrappers(): void
{
    $stubs = kbRemoveAfterTest(sys_get_temp_dir().'/kb-topics-views-'.uniqid('', true));
    File::ensureDirectoryExists($stubs.'/page_builder/components');
    File::put($stubs.'/page_builder/_uamsweb_block.antlers.html', '<section class="{{ block_class }}">{{ slot }}</section>');
    File::put($stubs.'/page_builder/components/_container_row.antlers.html', '{{ slot }}');
    File::put($stubs.'/page_builder/components/_block_header.antlers.html', '<h2>{{ block_heading }}</h2>');
    File::put($stubs.'/page_builder/components/_block_more.antlers.html', '{{ if more_query }}<a class="more" href="{{ more_button_url }}">{{ more_button_text }}</a>{{ /if }}');
    File::put($stubs.'/page_builder/components/_block_kb_topic_box.antlers.html', '<div class="box"></div>');
    View::prependLocation($stubs);
}

/**
 * Render the block template with every required field filled in, plus the overrides.
 *
 * @param  array<array-key, mixed>  $overrides  Field values to add or replace.
 */
function kbTopicsRender(array $overrides = []): string
{
    // Read the template as the host would load it
    $template = (string) file_get_contents(dirname(__DIR__, 3).'/resources/views/page_builder/_uamsweb_block_kb_topics.antlers.html');

    // Fill in the required fields, with dynamic topics so no collection is needed
    $fields = [
        'knowledge_base' => ['url' => '/help'],
        'block_heading' => 'Help topics',
        'block_description' => 'Find an answer.',
        'background_color' => 'white',
        'topic_source' => 'dynamic',
        'topic_dynamic' => ['recent'],
        'topic_limit' => 4,
        'topic_graphic' => 'icon',
        'more_heading' => 'View the Full List of Topics',
        'more_button_text' => 'All topics',
        'more_button_url' => '/ignored',
    ];

    return trim((string) Antlers::parse($template, [...$fields, ...$overrides], true));
}

beforeEach(function (): void {
    kbTopicsStubWrappers();
});

it('renders the block when the link switch is off or unset, and prints no link', function (array $overrides): void {
    $html = kbTopicsRender($overrides);

    expect($html)->toContain('<section class="mkb-home-topics">', '<h2>Help topics</h2>')
        ->not->toContain('class="more"')
        ->not->toContain('All topics');
})->with([
    'the switch off' => [['more_query' => false]],
    'the value unset' => [[]],
]);

it('renders the block and the link to the knowledge base when the switch is on', function (): void {
    expect(kbTopicsRender(['more_query' => true]))
        ->toContain('<section class="mkb-home-topics">', '<a class="more" href="/help">All topics</a>');
});

it('hides the block when the switch is on and a link field is missing', function (string $field): void {
    expect(kbTopicsRender(['more_query' => true, $field => '']))->toBe('');
})->with(['more_heading', 'more_button_text', 'more_button_url']);

it('hides the block when a field it always needs is missing', function (string $field): void {
    expect(kbTopicsRender([$field => '']))->toBe('');
})->with(['block_heading', 'block_description', 'background_color', 'topic_source', 'topic_graphic']);
