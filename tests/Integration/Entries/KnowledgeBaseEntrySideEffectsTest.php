<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\Entries\Collection;
use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Events\EntryCreated;
use Statamic\Events\EntryCreating;
use Statamic\Events\EntrySaved;
use Statamic\Events\EntrySaving;
use Statamic\Facades\Blink;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\Site;
use Statamic\Facades\Stache;
use Statamic\Facades\Term;
use Statamic\Structures\CollectionStructure;
use Statamic\Structures\Tree;
use Statamic\Taxonomies\Taxonomy;
use UAMSWebAetherKnowledgeBase\Entries\KnowledgeBaseEntry;
use UAMSWebAetherKnowledgeBase\Services\KnowledgeBase\KnowledgeBaseMountUriRefresher;

require_once __DIR__.'/../../Support/knowledge-base-entry-fixture.php';

/**
 * Real saves and localizations of `UAMSWebAetherKnowledgeBase\Entries\KnowledgeBaseEntry` against an isolated
 * `knowledge_bases` fixture: a structured collection on the `default` and `health` sites
 * with the `knowledge_base`, `topic` and `article` blueprints, plus a `glossary`
 * blueprint that none of the localization rules name.
 *
 * Each Control Panel save is its own request, and Statamic memoizes per request what a
 * tree read returns, so {@see kbNewRequest()} marks the boundary between saves. The
 * placement tests read the tree as stored ({@see kbRawTree()}), because a validated read
 * adds every entry the tree is missing at the top level and so cannot show where one was
 * put. The localization cascade's own placement is covered by
 * `KnowledgeBaseEntryLocalizationTest.php`; this file covers the events and side effects of a save, the URIs it
 * re-stamps and the mount prefix in route data, and `KnowledgeBaseEntrySaveTest.php` covers placement and
 * localization. Both share the fixture in `tests/Support/knowledge-base-entry-fixture.php`.
 *
 * @command  vendor/bin/pest tests/Integration/Entries/KnowledgeBaseEntrySideEffectsTest.php
 */
uses(MockeryPHPUnitIntegration::class);
covers(KnowledgeBaseEntry::class);

beforeEach(function (): void {
    new ReflectionProperty(KnowledgeBaseEntry::class, 'localizedEntries')->setValue(null, []);

    // Nothing this test saves reaches a file another parallel worker reads
    kbStacheRoot(isolateStacheDirectories());

    // The host's two sites, which the collection spans, with multi-site on as the host has it
    config(['statamic.system.multisite' => true]);
    Site::setSites([
        'default' => ['name' => 'Default', 'url' => '/', 'locale' => 'en_US'],
        'health' => ['name' => 'Health', 'url' => '/health/', 'locale' => 'en_US'],
    ]);

    // Build entries as the host does, as this add-on's class, which a Stache read and a localization both go through
    app()->bind(EntryContract::class, fn (): StatamicEntry => new KnowledgeBaseEntry);

    kbBlueprintDirectory(fresh: true);
    kbSaveFixture();
});

afterEach(function (): void {
    File::deleteDirectory(kbBlueprintDirectory());
    removeIsolatedStache(kbStacheRoot());
});

describe('events and side effects of save', function (): void {
    it('cancels a new entry when EntryCreating returns false', function (): void {
        Event::listen(EntryCreating::class, fn (): false => false);
        $log = kbLogSpy();

        expect(kbSaveEntry('kb-root', 'knowledge_base', 'kb')->save())->toBeFalse()
            ->and(EntryFacade::find('kb-root'))->toBeNull();
        $log->shouldHaveReceived('notice')->with('KnowledgeBaseEntry::save: EntryCreating event returned false', ['entry_id' => 'kb-root'])->once();
    });

    it('cancels the save when EntrySaving returns false', function (): void {
        Event::listen(EntrySaving::class, fn (): false => false);
        $log = kbLogSpy();

        expect(kbSaveEntry('kb-root', 'knowledge_base', 'kb')->save())->toBeFalse()
            ->and(EntryFacade::find('kb-root'))->toBeNull();
        $log->shouldHaveReceived('notice')->with('KnowledgeBaseEntry::save: EntrySaving event returned false', ['entry_id' => 'kb-root'])->once();
    });

    it('does not ask EntryCreating about an entry that already exists', function (): void {
        kbSeed([kbSaveEntry('kb-root', 'knowledge_base', 'kb')], [['entry' => 'kb-root']]);
        Event::listen(EntryCreating::class, fn (): false => false);

        expect(kbFind('kb-root')->save())->toBeTrue();
    });

    it('dispatches EntryCreated for a new entry and EntrySaved for every save', function (): void {
        Event::fake([EntryCreated::class, EntrySaved::class]);

        kbSaveEntry('kb-root', 'knowledge_base', 'kb')->save();
        Event::assertDispatchedTimes(EntryCreated::class, 1);
        Event::assertDispatchedTimes(EntrySaved::class, 1);
        kbNewRequest();

        kbFind('kb-root')->save();
        Event::assertDispatchedTimes(EntryCreated::class, 1);
        Event::assertDispatchedTimes(EntrySaved::class, 2);
    });

    it('dispatches no events on a quiet save, and the next save is not quiet', function (): void {
        Event::fake([EntryCreating::class, EntrySaving::class, EntryCreated::class, EntrySaved::class]);

        $entry = kbSaveEntry('kb-root', 'knowledge_base', 'kb');
        expect($entry->saveQuietly())->toBeTrue();
        Event::assertNotDispatched(EntryCreating::class);
        Event::assertNotDispatched(EntrySaving::class);
        Event::assertNotDispatched(EntryCreated::class);
        Event::assertNotDispatched(EntrySaved::class);

        $entry->save();
        Event::assertDispatched(EntrySaving::class);
        Event::assertDispatched(EntrySaved::class);
    });

    it('sets an auto-generated title over a typed one', function (): void {
        kbSaveFixture(['titleFormats' => 'Generated title']);
        kbNewRequest();

        $entry = kbSaveEntry('kb-root', 'knowledge_base', 'kb');
        $entry->set('title', 'Typed');
        $entry->save();

        expect($entry->get('title'))->toBe('Generated title');
    });

    it('leaves the title of a localization whose generated title matches its origin', function (): void {
        kbSaveFixture(['titleFormats' => 'Generated title']);
        kbNewRequest();
        kbSeed([kbSaveEntry('kb-root', 'knowledge_base', 'kb')], [['entry' => 'kb-root']]);

        $localization = kbSaveEntry('kb-local', 'knowledge_base', 'kb', 'health');
        $localization->origin('kb-root');
        $localization->data([]);
        $localization->saveQuietly();

        expect(mustBe(Illuminate\Support\Collection::class, $localization->data(), 'the localization data')->has('title'))->toBeFalse();
    });

    it('clears the per-entry caches, the origin cache and the collection mounts', function (): void {
        kbSeed([kbSaveEntry('kb-root', 'knowledge_base', 'kb')], [['entry' => 'kb-root']]);
        kbLocalize(kbFind('kb-root'), 'kb-local')->saveQuietly();
        kbNewRequest();

        $local = kbFind('kb-local');
        foreach (['entry-uris', 'structure-uris', 'structure-entries'] as $store) {
            kbBlinkStore($store)->put('kb-local', 'stale');
        }

        kbBlinkStore('collection-mounts')->put('anything', 'stale');
        $originKey = mustBeString(new ReflectionMethod(StatamicEntry::class, 'getOriginBlinkKey')->invoke($local), 'the origin Blink key');
        $stale = kbSaveEntry('kb-stale', 'knowledge_base', 'stale');
        Blink::put($originKey, $stale);

        $local->saveQuietly();

        foreach (['entry-uris', 'structure-uris', 'structure-entries'] as $store) {
            expect(kbBlinkStore($store)->has('kb-local'))->toBeFalse();
        }

        // `origin()` reloads the key later in the save, so only the stale value must be gone
        expect(kbBlinkStore('collection-mounts')->has('anything'))->toBeFalse()
            ->and(Blink::get($originKey))->not->toBe($stale);
    });

    it('clears the descendant cache of the origin it was localized from', function (): void {
        // Glossary entries run no localization cascade, which would clear caches of its own
        kbSeed([kbSaveEntry('kb-glossary', 'glossary', 'glossary'), kbSaveEntry('kb-other', 'glossary', 'other')], [['entry' => 'kb-glossary'], ['entry' => 'kb-other']]);
        kbLocalize(kbFind('kb-glossary'), 'kb-local')->saveQuietly();
        kbNewRequest();
        $stale = collect();
        Blink::put('entry-descendants-kb-glossary', $stale);
        Blink::put('entry-descendants-kb-other', $stale);

        kbFind('kb-local')->saveQuietly();

        // A later read in the save may rebuild the key, so only the stale value must be gone
        expect(Blink::get('entry-descendants-kb-glossary'))->not->toBe($stale)
            ->and(Blink::get('entry-descendants-kb-other'))->toBe($stale);
    });

    it('saves the direct descendants, quietly on a quiet save', function (): void {
        kbSeed([kbSaveEntry('kb-root', 'knowledge_base', 'kb')], [['entry' => 'kb-root']]);
        kbLocalize(kbFind('kb-root'), 'kb-local')->saveQuietly();
        kbNewRequest();

        Event::fake([EntrySaved::class]);
        kbFind('kb-root')->save();
        Event::assertDispatched(EntrySaved::class, fn (EntrySaved $event): bool => mustBe(StatamicEntry::class, $event->entry, 'the saved entry')->id() === 'kb-local');

        kbNewRequest();
        Event::fake([EntrySaved::class]);
        kbFind('kb-root')->saveQuietly();
        Event::assertNotDispatched(EntrySaved::class);
    });

    it('does not save the descendants of an entry the cascade just localized', function (): void {
        kbSeed([kbSaveEntry('kb-root', 'knowledge_base', 'kb')], [['entry' => 'kb-root']]);
        kbLocalize(kbFind('kb-root'), 'kb-local')->saveQuietly();
        kbNewRequest();

        new ReflectionProperty(KnowledgeBaseEntry::class, 'localizedEntries')->setValue(null, ['kb-root' => true]);
        Event::fake([EntrySaved::class]);
        kbFind('kb-root')->save();

        Event::assertDispatched(EntrySaved::class, fn (EntrySaved $event): bool => mustBe(StatamicEntry::class, $event->entry, 'the saved entry')->id() === 'kb-root');
        Event::assertNotDispatched(EntrySaved::class, fn (EntrySaved $event): bool => mustBe(StatamicEntry::class, $event->entry, 'the saved entry')->id() === 'kb-local');
    });

    it('stores the slug normalized', function (): void {
        $entry = kbSaveEntry('kb-root', 'knowledge_base', 'kb');
        $entry->slug('Hello World');
        $entry->save();

        expect(new ReflectionProperty(StatamicEntry::class, 'slug')->getValue($entry))->toBe('hello-world');
    });

    it('falls back to the current structure parent when the parent in its data does not exist', function (): void {
        kbSeed([kbSaveEntry('kb-root', 'knowledge_base', 'kb')], [['entry' => 'kb-root']]);

        kbTree()->tree();
        $second = kbSaveEntry('kb-second', 'knowledge_base', 'second');
        $second->set('parent', 'kb-missing');

        expect($second->save())->toBeTrue()
            ->and(kbRawTree())->toBe([['entry' => 'kb-root'], ['entry' => 'kb-second']]);
    });

    it('syncs the taxonomy terms the entry names', function (): void {
        $taxonomy = mustBe(Taxonomy::class, Statamic\Facades\Taxonomy::make('kb_tags'), 'the kb_tags taxonomy');
        $taxonomy->sites(['default', 'health']);
        $taxonomy->save();
        kbSaveFixture(['taxonomies' => ['kb_tags']]);
        kbNewRequest();

        // Load the term associations first, so the save has to update them rather than a later rebuild
        expect(kbTermSlugs())->toBe([]);

        $entry = kbSaveEntry('kb-root', 'knowledge_base', 'kb');
        $entry->set('kb_tags', ['alpha']);
        $entry->saveQuietly();

        expect(kbTermSlugs())->toBe(['alpha']);
    });

    it('pops itself off the save initiator stack', function (): void {
        $entry = kbSaveEntry('kb-root', 'knowledge_base', 'kb');
        $entry->save();

        expect(Blink::get('entry-event-initiator-kb-root'))->toEqual(collect());
    });

    it('is clean after a save', function (): void {
        $entry = kbSaveEntry('kb-root', 'knowledge_base', 'kb');
        $entry->save();
        $entry->set('title', 'Changed');
        $entry->save();

        expect($entry->isDirty())->toBeFalse();
    });
});

describe('URIs on save', function (): void {
    it('re-stamps the child page URIs when a parent slug changes', function (): void {
        kbSeed(
            [kbSaveEntry('kb-root', 'knowledge_base', 'kb'), kbSaveEntry('kb-topic', 'topic', 'topic')],
            [['entry' => 'kb-root', 'children' => [['entry' => 'kb-topic']]]],
        );
        expect(kbUriIndex('knowledge_bases')->get('kb-topic'))->toBe('/kb/topic');
        // The rename is a later request, which does not see the URI the first read memoized
        kbNewRequest();

        $root = kbFind('kb-root');
        $root->slug('renamed');
        $root->save();

        expect(kbUriIndex('knowledge_bases')->get('kb-topic'))->toBe('/renamed/topic');
    });

    it('updates the entries of a collection mounted on the entry when its slug changes', function (): void {
        kbSeed([kbSaveEntry('kb-root', 'knowledge_base', 'kb')], [['entry' => 'kb-root']]);
        $mounted = mustBe(Collection::class, CollectionFacade::make('kb_mounted'), 'the kb_mounted collection');
        $mounted->routes('{mount}/{slug}');
        $mounted->mount('kb-root');
        $mounted->save();

        kbPlainEntry('mounted-one', 'kb_mounted', 'one')->saveQuietly();
        kbNewRequest();
        expect(kbUriIndex('kb_mounted')->get('mounted-one'))->toBe('/kb/one');
        // The rename is a later request, which does not see the URI the first read memoized
        kbNewRequest();

        $root = kbFind('kb-root');
        $root->slug('moved');
        $root->save();

        expect(kbUriIndex('kb_mounted')->get('mounted-one'))->toBe('/moved/one');
    });

    it('skips the child URI update when the collection is orderable, has no route, or the entry has no page or children', function (): void {
        $update = new ReflectionMethod(KnowledgeBaseEntry::class, 'updateChildPageUris');
        kbSeed(
            [kbSaveEntry('kb-root', 'knowledge_base', 'kb'), kbSaveEntry('kb-topic', 'topic', 'topic')],
            [['entry' => 'kb-root', 'children' => [['entry' => 'kb-topic']]]],
        );
        // Every case but the last has a page with children, so only its own condition stops the update
        $parentPage = kbFind('kb-root')->page();
        $leafPage = kbFind('kb-topic')->page();

        foreach ([[true, '{slug}', $parentPage], [false, null, $parentPage], [false, '{slug}', null], [false, '{slug}', $leafPage]] as [$orderable, $route, $entryPage]) {
            $collection = Mockery::mock(Collection::class);
            $collection->shouldReceive('orderable')->andReturn($orderable);
            $collection->shouldNotReceive('updateEntryUris');

            $entry = Mockery::mock(KnowledgeBaseEntry::class)->makePartial();
            $entry->shouldReceive('collection')->andReturn($collection);
            $entry->shouldReceive('route')->andReturn($route);
            $entry->shouldReceive('page')->andReturn($entryPage);

            $update->invoke($entry);
        }
    });

    it('re-stamps the mounted subtree when a root mount reference changes, and only then', function (): void {
        kbSeed([kbSaveEntry('kb-root', 'knowledge_base', 'kb'), kbSaveEntry('kb-topic', 'topic', 'topic')], [
            ['entry' => 'kb-root', 'children' => [['entry' => 'kb-topic']]],
        ]);
        $refresher = Mockery::mock(KnowledgeBaseMountUriRefresher::class);
        app()->instance(KnowledgeBaseMountUriRefresher::class, $refresher);
        $refresher->shouldReceive('restampSubtree')->once()->with(Mockery::on(fn (mixed $root): bool => $root instanceof KnowledgeBaseEntry && $root->id() === 'kb-root'));

        $root = kbFind('kb-root');
        $root->set(KnowledgeBaseEntry::MOUNT_FIELD, ['page-1']);
        $root->save();

        // An unchanged mount on the root, and a changed one on a topic: neither re-stamps
        $root->set('title', 'Again');
        $root->save();

        $topic = kbFind('kb-topic');
        $topic->set(KnowledgeBaseEntry::MOUNT_FIELD, ['page-1']);
        $topic->save();
    });
});

describe('the mount prefix in route data', function (): void {
    /**
     * A routed `kb_pages` collection with a `host` page and a structured `home` page at `/`.
     */
    function kbMountPages(): void
    {
        $pages = mustBe(Collection::class, CollectionFacade::make('kb_pages'), 'the kb_pages collection');
        $pages->routes('{parent_uri}/{slug}');
        $pages->structureContents(['root' => true]);
        $pages->save();

        kbPlainEntry('page-home', 'kb_pages', 'home')->saveQuietly();
        kbPlainEntry('page-host', 'kb_pages', 'host')->saveQuietly();
        kbNewRequest();

        $structure = mustBe(CollectionStructure::class, kbSaveCollection('kb_pages')->structure(), 'the kb_pages structure');
        $tree = mustBe(Tree::class, $structure->in('default'), 'the kb_pages tree');
        $tree->tree([['entry' => 'page-home'], ['entry' => 'page-host']]);
        $tree->save();
        kbNewRequest();
    }

    it('is the mount parent URI for a mounted root', function (mixed $mount): void {
        kbMountPages();

        $root = kbSaveEntry('kb-root', 'knowledge_base', 'kb');
        $root->set(KnowledgeBaseEntry::MOUNT_FIELD, $mount);

        expect($root->routeData()['mount_prefix'])->toBe('/host');
    })->with([
        'an entries-field list' => [['page-host']],
        'a single id' => ['page-host'],
    ]);

    it('is empty without a usable mount, or for a topic', function (string $blueprint, mixed $mount): void {
        kbMountPages();

        $entry = kbSaveEntry('kb-'.$blueprint, $blueprint, 'kb');
        $entry->set(KnowledgeBaseEntry::MOUNT_FIELD, $mount);

        expect($entry->routeData()['mount_prefix'])->toBe('');
    })->with([
        'no mount' => ['knowledge_base', null],
        'an empty list' => ['knowledge_base', []],
        'a missing entry' => ['knowledge_base', ['nope']],
        'a mount at the site root' => ['knowledge_base', ['page-home']],
        'a topic with a mount' => ['topic', ['page-host']],
    ]);
});

describe('what a save leaves behind', function (): void {
    it('leaves the saved entry with no unsaved change', function (): void {
        $entry = kbSaveEntry('kb-root', 'knowledge_base', 'kb');
        $entry->save();

        $entry->slug('renamed');

        expect($entry->isDirty('slug'))->toBeTrue();

        $entry->save();

        expect($entry->isDirty('slug'))->toBeFalse();
    });
});
