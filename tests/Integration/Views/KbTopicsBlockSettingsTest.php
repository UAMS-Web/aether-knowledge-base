<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Entries\Entry;
use Statamic\Facades\Antlers;
use Statamic\Facades\Blink;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\Stache;
use Statamic\Facades\User as UserFacade;
use Statamic\Fields\Value;
use Statamic\Fieldtypes\Toggle;
use Statamic\Query\Builder;
use Statamic\Structures\CollectionStructure;
use Statamic\Structures\CollectionTree;
use Symfony\Component\Yaml\Yaml;
use UAMSWeb\Aether\Publishing\Scopes\HideUnreadableEntries;
use UAMSWeb\Aether\Publishing\Tags\CanViewEntry;
use UAMSWebAetherKnowledgeBase\Scopes\KnowledgeBaseSubtreeTopics;
use UAMSWebAetherKnowledgeBase\Services\KnowledgeBase\KnowledgeBaseSubtreeArticleIds;

/**
 * The knowledge base topics block by its chosen knowledge base and its settings
 * (UAMS-Web/aether-knowledge-base#190).
 *
 * Two knowledge bases. `one` holds topic `alpha` (with subtopic `nested`) and
 * `beta`; `two` holds `gamma`. `alpha` has six articles, each other topic one.
 *
 * @command php artisan test --compact tests/Integration/Views/KbTopicsBlockSettingsTest.php
 */
covers(KnowledgeBaseSubtreeTopics::class, KnowledgeBaseSubtreeArticleIds::class);

beforeEach(function (): void {
    CanViewEntry::register();
    HideUnreadableEntries::register();
    UserFacade::shouldReceive('current')->andReturnNull();

    // Stand-in blueprints and page builder wrappers, in a directory per test
    $this->directory = kbRemoveAfterTest(sys_get_temp_dir().'/kb-topics-settings-'.uniqid('', true));
    File::ensureDirectoryExists($this->directory.'/blueprints');
    File::ensureDirectoryExists($this->directory.'/views/page_builder/components');

    foreach (['knowledge_base', 'topic', 'article'] as $handle) {
        File::put($this->directory."/blueprints/{$handle}.yaml", "title: {$handle}\n");
    }

    Blueprint::addNamespace('collections.knowledge_bases', $this->directory.'/blueprints');

    $views = $this->directory.'/views/page_builder';
    File::put($views.'/_uamsweb_block.antlers.html', '<section>{{ slot }}</section>');
    File::put($views.'/components/_container_row.antlers.html', '{{ slot }}');
    File::put($views.'/components/_block_header.antlers.html', '');
    File::put($views.'/components/_block_more.antlers.html', '');
    File::copy(
        dirname(__DIR__, 3).'/resources/views/page_builder/components/_block_kb_topic_box.antlers.html',
        $views.'/components/_block_kb_topic_box.antlers.html'
    );
    View::prependLocation($this->directory.'/views');

    // Keep what this file saves in the test's own directory. Statamic's
    // `PreventsSavingStacheItemsToDisk` shares one directory between parallel workers
    Stache::stores()->each(fn ($store) => $store->directory($this->directory.'/stache/'.$store->key()));

    kbTwoBases();
});

afterEach(function (): void {
    File::deleteDirectory($this->directory);
});

/**
 * Save the two knowledge bases and their tree.
 */
function kbTwoBases(): void
{
    /** @var StatamicCollection $collection */
    $collection = Collection::make('knowledge_bases');
    $collection->routes('{parent_uri}/{slug}');
    $collection->structureContents(['max_depth' => 6]);
    $collection->save();

    $articles = ['alpha' => ['a1', 'a2', 'a3', 'a4', 'a5', 'a6'], 'nested' => ['n1'], 'beta' => ['b1'], 'gamma' => ['g1']];
    $entries = ['one' => 'knowledge_base', 'two' => 'knowledge_base', 'alpha' => 'topic', 'nested' => 'topic', 'beta' => 'topic', 'gamma' => 'topic'];

    foreach ($articles as $ids) {
        $entries += array_fill_keys($ids, 'article');
    }

    foreach ($entries as $id => $blueprint) {
        /** @var Entry $entry */
        $entry = EntryFacade::make();
        $entry->collection('knowledge_bases');
        $entry->blueprint($blueprint);
        $entry->id($id);
        $entry->slug($id);
        $entry->locale('default');
        $entry->published(true);
        $entry->data(['title' => "Title {$id}"] + ($blueprint === 'topic' ? ['excerpt' => "About {$id}"] : []));
        $entry->saveQuietly();
    }

    $leaves = fn (string $topic): array => array_map(fn (string $id): array => ['entry' => $id], $articles[$topic]);

    /** @var CollectionStructure $structure */
    $structure = $collection->structure();
    /** @var CollectionTree $tree */
    $tree = $structure->in('default');
    $tree->tree([
        ['entry' => 'one', 'children' => [
            ['entry' => 'alpha', 'children' => [['entry' => 'nested', 'children' => $leaves('nested')], ...$leaves('alpha')]],
            ['entry' => 'beta', 'children' => $leaves('beta')],
        ]],
        ['entry' => 'two', 'children' => [['entry' => 'gamma', 'children' => $leaves('gamma')]]],
    ]);
    $tree->save();

    Blink::flush();
}

/**
 * Render the block for knowledge base `one`, with its settings as a saved block
 * that lacks them would give them to the template unless overridden.
 *
 * @param  array<string, mixed>  $overrides
 */
function kbSettingsRender(array $overrides = []): string
{
    // What Statamic hands the template for a toggle the block has no value for
    $unset = fn (string $handle): Value => new Value(null, $handle, new Toggle);

    $fields = [
        'knowledge_base' => EntryFacade::find('one'),
        'block_heading' => 'Topics',
        'block_description' => 'Find an answer.',
        'background_color' => 'white',
        'topic_graphic' => 'icon',
        'topic_source' => 'all',
        'hide_children_query' => $unset('hide_children_query'),
        'topic_description_query' => $unset('topic_description_query'),
        'topic_article_count_query' => $unset('topic_article_count_query'),
        'topic_article_query' => $unset('topic_article_query'),
        'topic_article_all_query' => $unset('topic_article_all_query'),
        'topic_article_limit' => null,
        'topic_limit' => null,
    ];

    return (string) Antlers::parse(
        (string) file_get_contents(dirname(__DIR__, 3).'/resources/views/page_builder/_uamsweb_block_kb_topics.antlers.html'),
        [...$fields, ...$overrides],
        true
    );
}

/**
 * The topic box titles of a render, in order.
 *
 * @return list<string>
 */
function kbBoxTitles(string $html): array
{
    preg_match_all('/kb-topic__title-icon"><span[^>]*><\/span><\/span>\s*([^<]*?)\s*</', $html, $matches);

    return $matches[1];
}

/**
 * The ids of the articles a render lists, in order.
 *
 * @return list<string>
 */
function kbListed(string $html): array
{
    preg_match_all('/list-article-title">Title (\w+)</', $html, $matches);

    return $matches[1];
}

it('shows only the topics of the chosen knowledge base, at every depth', function (): void {
    $titles = kbBoxTitles(kbSettingsRender());
    sort($titles);

    expect($titles)->toBe(['Title alpha', 'Title beta', 'Title nested']);
});

it('shows only the topics directly below the knowledge base when asked', function (): void {
    $titles = kbBoxTitles(kbSettingsRender(['hide_children_query' => true]));
    sort($titles);

    expect($titles)->toBe(['Title alpha', 'Title beta']);
});

it('lists only articles of the chosen knowledge base in each kind of dynamic box', function (string $kind): void {
    $html = kbSettingsRender(['topic_source' => 'dynamic', 'topic_dynamic' => [$kind], 'topic_limit' => 100]);

    expect(kbListed($html))->toHaveCount(8)->not->toContain('g1');
})->with(['recently_published', 'recently_updated', 'top_views', 'top_likes']);

it('lists as many articles in a dynamic box as the editor entered, four by default', function (?int $limit, int $listed): void {
    $html = kbSettingsRender(['topic_source' => 'dynamic', 'topic_dynamic' => ['top_views'], 'topic_limit' => $limit]);

    expect(kbListed($html))->toHaveCount($listed);
})->with([[2, 2], [7, 7], [null, 4]]);

it('behaves as each default says on a block saved without the settings', function (): void {
    $html = kbSettingsRender();

    expect($html)->toContain('About&nbsp;alpha', '6 articles', 'Title a4')
        ->not->toContain('Title a5');
});

it('shows or leaves out the description, the count and the list by their settings', function (): void {
    $html = kbSettingsRender(['topic_description_query' => false]);
    expect($html)->not->toContain('About&nbsp;alpha')->toContain('6 articles', 'Title a1');

    $html = kbSettingsRender(['topic_article_count_query' => false]);
    expect($html)->not->toContain('kb-topic__count')->toContain('About&nbsp;alpha', 'Title a1');

    $html = kbSettingsRender(['topic_article_query' => false]);
    expect(kbListed($html))->toBe([])
        ->and($html)->toContain('About&nbsp;alpha', '6 articles')->not->toContain('<ul>');
});

it('lists every article of a topic when asked', function (): void {
    expect(kbListed(kbSettingsRender(['topic_article_all_query' => true])))
        ->toContain('a1', 'a2', 'a3', 'a4', 'a5', 'a6');
});

it('keeps the chosen topics in the chosen order, with their settings', function (): void {
    $html = kbSettingsRender([
        'topic_source' => 'list',
        'topic_list' => [['value' => 'beta'], ['value' => 'alpha']],
        'topic_article_count_query' => false,
    ]);

    expect(kbBoxTitles($html))->toBe(['Title beta', 'Title alpha'])
        ->and($html)->toContain('About&nbsp;beta')->not->toContain('kb-topic__count', 'Title a5');
});

it('matches no topic when there is no knowledge base to read', function (): void {
    expect(kbBoxTitles(kbSettingsRender(['knowledge_base' => ['url' => '/gone']])))->toBe([]);
});

it('offers the top-level setting for all topics only, and names the article limit', function (): void {
    /** @var array{fields: list<array{handle: string, field: array<string, mixed>}>} $fieldset */
    $fieldset = Yaml::parseFile(dirname(__DIR__, 3).'/resources/fieldsets/uamsweb_block_kb_topics.yaml');
    $fields = array_column($fieldset['fields'], 'field', 'handle');

    expect($fields['hide_children_query']['if'])->toBe(['topic_source' => 'equals all'])
        ->and($fields['topic_limit']['display'])->toBe('Number of Articles in Each Box');
});

it('keeps what a visitor may not read out of both kinds of list', function (): void {
    $restrictions = [
        'one' => ['restriction_enabled' => true],
        'beta' => ['restriction_query' => true, 'restriction_category' => ['user_roles'], 'restriction_user_roles' => ['editors']],
    ];

    foreach ($restrictions as $id => $values) {
        /** @var Entry $entry */
        $entry = EntryFacade::find($id);
        $entry->merge($values);
        $entry->saveQuietly();
    }

    Blink::flush();

    expect(kbBoxTitles(kbSettingsRender()))->not->toContain('Title beta')->toContain('Title alpha')
        ->and(kbListed(kbSettingsRender(['topic_source' => 'dynamic', 'topic_dynamic' => ['top_views'], 'topic_limit' => 100])))
        ->not->toContain('b1')->toContain('a1');
});

/**
 * Apply the topics scope and return the ids it restricts the query to.
 *
 * @return array<mixed>
 */
function kbScopedTopicIds(mixed $values): array
{
    $ids = [];
    $query = Mockery::mock(Builder::class);
    $query->shouldReceive('whereIn')->once()->andReturnUsing(function (string $column, array $matched) use (&$ids, $query) {
        $ids = $matched;

        return $query;
    });
    app(KnowledgeBaseSubtreeTopics::class)->apply($query, $values);

    return $ids;
}

it('leaves anything that is not a query builder alone', function (): void {
    app(KnowledgeBaseSubtreeTopics::class)->apply(new stdClass, ['scope_root' => 'one']);
})->throwsNoExceptions();

it('matches nothing for parameters that cannot be read by key', function (): void {
    expect(kbScopedTopicIds(new stdClass))->toBe([]);
});

it('lists topics at every depth unless the top level is asked for', function (): void {
    expect(kbScopedTopicIds(['scope_root' => 'one']))->toEqualCanonicalizing(['alpha', 'nested', 'beta']);
    expect(kbScopedTopicIds(new ArrayObject(['scope_root' => 'one', 'top_level' => 1])))->toEqualCanonicalizing(['alpha', 'beta']);
});

it('does not look for topics under an empty root', function (): void {
    $this->mock(KnowledgeBaseSubtreeArticleIds::class)->shouldNotReceive('topicsForRoot');

    expect(kbScopedTopicIds(['scope_root' => '']))->toBe([]);
});

it('reads every depth by default, and nothing under a leaf', function (): void {
    $subtree = app(KnowledgeBaseSubtreeArticleIds::class);

    expect($subtree->topicsForRoot('one'))->toEqualCanonicalizing(['alpha', 'nested', 'beta'])
        ->and($subtree->topicsForRoot('a1'))->toBe([]);
});
