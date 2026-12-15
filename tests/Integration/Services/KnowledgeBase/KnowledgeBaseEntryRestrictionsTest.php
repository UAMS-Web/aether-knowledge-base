<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Statamic\Contracts\Auth\User;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Entries\Entry;
use Statamic\Facades\Antlers;
use Statamic\Facades\Blink;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\Site;
use Statamic\Facades\User as UserFacade;
use Statamic\Query\Builder;
use Statamic\StaticCaching\Cacher;
use Statamic\Structures\CollectionStructure;
use Statamic\Structures\CollectionTree;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use UAMSWeb\Aether\Publishing\Http\Middleware\MarkProtectedEntryUncacheable;
use UAMSWeb\Aether\Publishing\Scopes\HideUnreadableEntries;
use UAMSWeb\Aether\Publishing\Support\Entries\EntryAccess;
use UAMSWeb\Aether\Publishing\Tags\CanViewEntry;
use UAMSWebAetherKnowledgeBase\Listeners\InvalidateRestrictedKnowledgeBasePages;
use UAMSWebAetherKnowledgeBase\Scopes\KnowledgeBaseSubtreeArticles;
use UAMSWebAetherKnowledgeBase\Services\KnowledgeBase\KnowledgeBaseEntryRestrictions;
use UAMSWebAetherKnowledgeBase\Services\KnowledgeBase\KnowledgeBaseSubtreeArticleIds;
use UAMSWebAetherKnowledgeBase\Tags\MountedKnowledgeBases;

covers(KnowledgeBaseEntryRestrictions::class, InvalidateRestrictedKnowledgeBasePages::class);

// The entries saved here are removed after each test, so no other file reads them
uses(PreventsSavingStacheItemsToDisk::class);

/**
 * What the publishing access gate is told about knowledge base entries, and that the
 * add-on's listings leave out what the visitor cannot read.
 *
 * The tree is: `kb` > `topic` > `subtopic` > `deep`, with `open` and `own` also under
 * `topic`, and `loose` under `plain`, a second topic of `kb`.
 */

/**
 * Stand-in blueprints: the shipped ones import host fieldsets the test application lacks.
 */
beforeEach(function (): void {
    // The publishing add-on's own provider is not booted here, so register what the views call
    CanViewEntry::register();
    HideUnreadableEntries::register();

    // A directory per test, so parallel workers never share one
    $this->blueprintDirectory = sys_get_temp_dir().'/kb-restriction-blueprints-'.uniqid('', true);
    File::ensureDirectoryExists($this->blueprintDirectory);

    foreach (['knowledge_base', 'topic', 'article'] as $handle) {
        File::put($this->blueprintDirectory."/{$handle}.yaml", "title: {$handle}\n");
    }

    Blueprint::addNamespace('collections.knowledge_bases', $this->blueprintDirectory);
});

afterEach(function (): void {
    File::deleteDirectory($this->blueprintDirectory);
});

/**
 * Save the knowledge base tree, with each entry's extra field values by id.
 *
 * @param  array<string, array<string, mixed>>  $fields
 */
function kbRestrictionTree(array $fields = []): void
{
    /** @var StatamicCollection $collection */
    $collection = Collection::make('knowledge_bases');
    $collection->routes('{parent_uri}/{slug}');
    $collection->structureContents(['max_depth' => 6]);
    $collection->save();

    $blueprints = [
        'kb' => 'knowledge_base',
        'topic' => 'topic',
        'subtopic' => 'topic',
        'plain' => 'topic',
        'deep' => 'article',
        'open' => 'article',
        'own' => 'article',
        'loose' => 'article',
    ];
    $parents = ['topic' => 'kb', 'plain' => 'kb', 'subtopic' => 'topic', 'deep' => 'subtopic', 'open' => 'topic', 'own' => 'topic', 'loose' => 'plain'];

    foreach ($blueprints as $id => $blueprint) {
        /** @var Entry $entry */
        $entry = EntryFacade::make();
        $entry->collection('knowledge_bases');
        $entry->blueprint($blueprint);
        $entry->id($id);
        $entry->slug($id);
        $entry->locale('default');
        $entry->published(true);
        $entry->data(array_filter(['title' => "Title {$id}", 'parent' => $parents[$id] ?? null]) + ($fields[$id] ?? []));
        $entry->saveQuietly();
    }

    /** @var CollectionStructure $structure */
    $structure = $collection->structure();
    /** @var CollectionTree $tree */
    $tree = $structure->in('default');
    $tree->tree([
        ['entry' => 'kb', 'children' => [
            ['entry' => 'topic', 'children' => [
                ['entry' => 'subtopic', 'children' => [['entry' => 'deep']]],
                ['entry' => 'open'],
                ['entry' => 'own'],
            ]],
            ['entry' => 'plain', 'children' => [['entry' => 'loose']]],
        ]],
    ]);
    $tree->save();

    Blink::flush();
}

/**
 * The field values that switch a restriction on and admit the named role.
 *
 * @return array<string, mixed>
 */
function kbRestrictedTo(string $role, string $switch = 'restriction_query'): array
{
    return [$switch => true, 'restriction_category' => ['user_roles'], 'restriction_user_roles' => [$role], 'restriction_message' => "For {$role}."];
}

/**
 * The knowledge base root's values that enable restriction and nothing else.
 *
 * @return array<string, mixed>
 */
function kbEnabled(): array
{
    return ['restriction_enabled' => true];
}

/**
 * Sign in a visitor holding the given roles, or a guest for null.
 *
 * @param  array<mixed>|null  $roles
 */
function kbVisitor(?array $roles): void
{
    $user = null;

    if ($roles !== null) {
        $user = Mockery::mock(User::class);
        $user->shouldReceive('getAuthIdentifier')->andReturn('visitor');
        $user->shouldReceive('isSuper')->andReturn(false);
        $user->shouldReceive('isInGroup')->andReturn(false);
        $user->shouldReceive('roles')->andReturn(collect($roles)->flip());
        $user->shouldReceive('hasPermission')->andReturn(false);
    }

    UserFacade::shouldReceive('current')->andReturn($user);
}

/**
 * Stand in for the list partials whose markup needs the host, showing each listed id.
 */
function kbStubListPartials(): void
{
    $stubs = sys_get_temp_dir().'/kb-restriction-views-'.uniqid('', true);
    File::ensureDirectoryExists($stubs.'/knowledge_bases');
    File::put($stubs.'/knowledge_bases/_article_list.antlers.html', '<h2>{{ heading }}</h2>{{ slot }}');
    File::put($stubs.'/knowledge_bases/_article_card.antlers.html', '[{{ id }}]');
    View::prependLocation($stubs);
}

/**
 * The entry with the given id.
 */
function kbRestrictionEntry(string $id): Entry
{
    $entry = EntryFacade::find($id);
    if (! $entry instanceof Entry) {
        throw new RuntimeException("No entry {$id}.");
    }

    return $entry;
}

/**
 * The ids of the tree the current visitor may read, asked through the publishing gate.
 *
 * @return list<string>
 */
function kbReadable(): array
{
    return array_values(array_filter(
        ['kb', 'topic', 'subtopic', 'deep', 'open', 'own', 'plain', 'loose'],
        fn (string $id): bool => app(EntryAccess::class)->canView(kbRestrictionEntry($id))
    ));
}

it('refuses a restricted article, and what sits under a restricted topic, to a visitor who is not allowed', function (?array $roles, array $readable): void {
    kbRestrictionTree([
        'kb' => kbEnabled(),
        'topic' => kbRestrictedTo('staff'),
        'own' => kbRestrictedTo('editors'),
    ]);
    kbVisitor($roles);

    expect(kbReadable())->toBe($readable);
})->with([
    'a guest' => [null, ['kb', 'plain', 'loose']],
    "the topic's role" => [['staff'], ['kb', 'topic', 'subtopic', 'deep', 'open', 'plain', 'loose']],
    "the article's own role, which replaces the topic's" => [['editors'], ['kb', 'own', 'plain', 'loose']],
]);

it('covers everything under a knowledge base with a global restriction, the root included', function (): void {
    kbRestrictionTree(['kb' => kbEnabled() + kbRestrictedTo('staff', 'restriction_global_query')]);
    kbVisitor(null);

    expect(kbReadable())->toBe([])
        ->and(app(KnowledgeBaseEntryRestrictions::class)->restrictionFor(kbRestrictionEntry('loose'))?->message)->toBe('For staff.');
});

it('restricts nothing while the knowledge base has restriction off', function (): void {
    kbRestrictionTree([
        'kb' => ['restriction_enabled' => false] + kbRestrictedTo('staff', 'restriction_global_query'),
        'topic' => kbRestrictedTo('staff'),
        'own' => kbRestrictedTo('editors'),
    ]);
    kbVisitor(null);

    expect(kbReadable())->toHaveCount(8)
        ->and(app(KnowledgeBaseEntryRestrictions::class)->restrictedEntryIds())->toBe([]);
});

it('names every restricted entry, so listings can drop it', function (): void {
    kbRestrictionTree(['kb' => kbEnabled(), 'topic' => kbRestrictedTo('staff')]);

    $ids = app(KnowledgeBaseEntryRestrictions::class)->restrictedEntryIds();
    sort($ids);

    expect($ids)->toBe(['deep', 'open', 'own', 'subtopic', 'topic']);
});

it('admits nobody through a list whose category is not selected', function (): void {
    kbRestrictionTree([
        'kb' => kbEnabled(),
        'own' => ['restriction_query' => true, 'restriction_user_roles' => ['staff'], 'restriction_users' => ['visitor']],
    ]);

    $restriction = app(KnowledgeBaseEntryRestrictions::class)->restrictionFor(kbRestrictionEntry('own'));

    expect($restriction)->not->toBeNull()
        ->and($restriction?->roles)->toBe([])
        ->and($restriction?->users)->toBe([]);
});

it('restricts nothing on a site without the collection', function (): void {
    expect(app(KnowledgeBaseEntryRestrictions::class)->restrictedEntryIds())->toBe([]);
});

it("leaves another collection's entries alone", function (): void {
    /** @var StatamicCollection $pages */
    $pages = Collection::make('pages');
    $pages->save();

    /** @var Entry $page */
    $page = EntryFacade::make();
    $page->collection('pages');
    $page->id('page');
    $page->slug('page');
    $page->data(['restriction_enabled' => true, 'restriction_global_query' => true]);
    $page->saveQuietly();

    expect(app(KnowledgeBaseEntryRestrictions::class)->restrictionFor(kbRestrictionEntry('page')))->toBeNull();
});

it('leaves what the visitor cannot read out of the topic box', function (): void {
    kbRestrictionTree(['kb' => kbEnabled(), 'own' => kbRestrictedTo('editors')]);
    kbVisitor(null);

    $html = (string) Antlers::parse(
        (string) file_get_contents(dirname(__DIR__, 4).'/resources/views/page_builder/components/_block_kb_topic_box.antlers.html'),
        ['id' => 'topic', 'title' => 'Title topic', 'query_scope' => 'knowledge_base_article_children', 'topic_article_limit' => 10],
        true
    );

    expect($html)->toContain('Title open')->not->toContain('Title own');
});

it('leaves what the visitor cannot read out of the in-context search', function (): void {
    kbRestrictionTree(['kb' => kbEnabled(), 'own' => kbRestrictedTo('editors')]);
    kbVisitor(null);

    $resolver = Mockery::mock(KnowledgeBaseSubtreeArticleIds::class);
    $resolver->shouldReceive('forRoot')->once()->with('topic')->andReturn(['own', 'open']);

    $query = Mockery::mock(Builder::class);
    $query->shouldReceive('whereIn')->once()->with('id', ['open'])->andReturnSelf();

    new KnowledgeBaseSubtreeArticles($resolver)->apply($query, ['scope_root' => 'topic']);
});

it('lists only the related articles the visitor may read, with no heading over none', function (): void {
    kbRestrictionTree(['kb' => kbEnabled(), 'own' => kbRestrictedTo('editors')]);
    kbVisitor(null);

    kbStubListPartials();

    $template = (string) file_get_contents(dirname(__DIR__, 4).'/resources/views/knowledge_bases/_article_list_field.antlers.html');
    $render = fn (string ...$ids): string => (string) Antlers::parse(
        $template,
        ['articles' => array_map(kbRestrictionEntry(...), $ids), 'heading' => 'Related'],
        true
    );

    expect($render('open', 'own'))->toContain('Related', '[open]')->not->toContain('[own]')
        ->and($render('own'))->not->toContain('Related');
});

it("keeps a signed-in visitor's page out of the static cache when the gate admits them to a restriction", function (?array $roles, ?bool $perVisitor): void {
    kbRestrictionTree(['kb' => kbEnabled(), 'own' => kbRestrictedTo('editors')]);
    kbVisitor($roles);

    app(EntryAccess::class)->canView(kbRestrictionEntry('own'));

    expect(request()->attributes->get(MarkProtectedEntryUncacheable::PER_VISITOR_ATTRIBUTE))->toBe($perVisitor);
})->with(['a guest' => [null, null], 'signed in' => [['editors'], true]]);

it("leaves what the visitor cannot read out of a topic's article list", function (): void {
    kbRestrictionTree(['kb' => kbEnabled(), 'own' => kbRestrictedTo('editors')]);
    kbVisitor(null);
    kbStubListPartials();

    $html = (string) Antlers::parse(
        (string) file_get_contents(dirname(__DIR__, 4).'/resources/views/knowledge_bases/_article_list_collection.antlers.html'),
        ['id' => 'topic', 'topic_article_label' => 'Articles'],
        true
    );

    expect($html)->toContain('[open]')->not->toContain('[own]');
});

it('leaves what the visitor cannot read out of the topic list query', function (): void {
    kbRestrictionTree(['kb' => kbEnabled(), 'subtopic' => kbRestrictedTo('editors')]);
    kbVisitor(null);

    // The query tag the topic list opens with, around a body that needs no host partial
    preg_match(
        '/\{\{ collection:knowledge_bases [^}]*as="topics"[^}]*\}\}/',
        (string) file_get_contents(dirname(__DIR__, 4).'/resources/views/knowledge_bases/_topic_list.antlers.html'),
        $match
    );
    $render = fn (string $id): string => (string) Antlers::parse(
        ($match[0] ?? '').'{{ topics }}[{{ id }}]{{ /topics }}{{ /collection:knowledge_bases }}',
        ['id' => $id],
        true
    );

    expect($render('kb'))->toContain('[topic]', '[plain]')
        ->and($render('topic'))->not->toContain('[subtopic]');
});

it('keeps a localization outside its knowledge base as restricted as its origin', function (): void {
    kbRestrictionTree(['kb' => kbEnabled(), 'own' => kbRestrictedTo('editors')]);

    Site::setSites([
        'default' => ['name' => 'Default', 'url' => '/', 'locale' => 'en_US'],
        'fr' => ['name' => 'French', 'url' => '/fr/', 'locale' => 'fr_FR'],
    ]);

    /** @var StatamicCollection $collection */
    $collection = Collection::findByHandle('knowledge_bases');
    $collection->sites(['default', 'fr']);
    $collection->save();

    /** @var CollectionStructure $structure */
    $structure = $collection->structure();

    /** @var CollectionTree $french */
    $french = $structure->makeTree('fr');
    $french->save();

    // A localization the other site's tree does not hold, as a quiet write can leave one:
    // the add-on's validators refuse to place an article outside a topic
    /** @var Entry $localization */
    $localization = EntryFacade::make();
    $localization->collection('knowledge_bases');
    $localization->blueprint('article');
    $localization->id('own-fr');
    $localization->slug('own-fr');
    $localization->locale('fr');
    $localization->origin(kbRestrictionEntry('own'));
    $localization->saveQuietly();
    Blink::flush();

    expect(app(KnowledgeBaseEntryRestrictions::class)->restrictionFor(kbRestrictionEntry('own-fr'))?->roles)->toBe(['editors']);
});

it('leaves a restricted knowledge base out of the mounted navigation', function (?array $roles, array $listed): void {
    kbRestrictionTree(['kb' => ['mount_parent' => 'page'] + kbEnabled() + kbRestrictedTo('editors', 'restriction_global_query')]);
    kbVisitor($roles);

    /** @var MountedKnowledgeBases $tag */
    $tag = app(MountedKnowledgeBases::class);
    $tag->setContext([]);
    $tag->setParameters(['under' => 'page', 'in' => 'default']);

    expect(array_map(fn (Entry $root): mixed => $root->id(), array_values($tag->index())))->toBe($listed);
})->with(['a guest' => [null, []], 'an allowed role' => [['editors'], ['kb']]]);

it('renders no subtopics block over hidden subtopics', function (): void {
    kbRestrictionTree(['kb' => kbEnabled(), 'subtopic' => kbRestrictedTo('editors')]);
    kbVisitor(null);

    // The query tag and the condition the topic list opens with
    $view = (string) preg_replace(
        '/\{\{#.*?#\}\}/s',
        '',
        (string) file_get_contents(dirname(__DIR__, 4).'/resources/views/knowledge_bases/_topic_list.antlers.html')
    );
    preg_match('/\{\{ collection:knowledge_bases [^}]*as="topics"[^}]*\}\}\s*\{\{ if [^}]*\}\}/', $view, $match);

    $render = fn (string $id): string => (string) Antlers::parse(
        ($match[0] ?? '').'BLOCK{{ /if }}{{ /collection:knowledge_bases }}',
        ['id' => $id, 'has_displayable_subtopics' => true],
        true
    );

    expect($render('kb'))->toContain('BLOCK')
        ->and($render('topic'))->not->toContain('BLOCK');
});

it('clears the static cache when a restriction may have changed', function (bool $enabled, string $saved, bool $cleared): void {
    kbRestrictionTree(['kb' => ['restriction_enabled' => $enabled]]);

    $flushes = 0;
    $cacher = Mockery::mock(Cacher::class);
    $cacher->shouldIgnoreMissing();
    $cacher->shouldReceive('flush')->andReturnUsing(function () use (&$flushes): void {
        $flushes++;
    });
    app()->instance(Cacher::class, $cacher);

    $entry = kbRestrictionEntry($saved);
    $entry->set('title', 'Changed');
    $entry->save();

    expect($flushes > 0)->toBe($cleared);
})->with([
    'an article while one restricts' => [true, 'own', true],
    'an article while none restricts' => [false, 'own', false],
    'a knowledge base that may have just opened' => [false, 'kb', true],
]);
