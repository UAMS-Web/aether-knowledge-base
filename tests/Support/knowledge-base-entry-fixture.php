<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Mockery\LegacyMockInterface;
use Spatie\Blink\Blink as SpatieBlink;
use Statamic\Entries\Collection;
use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Blink;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\Site;
use Statamic\Facades\Stache;
use Statamic\Facades\Structure as StructureFacade;
use Statamic\Facades\Term;
use Statamic\Stache\Indexes\Index;
use Statamic\Stache\Query\EntryQueryBuilder;
use Statamic\Stache\Query\TermQueryBuilder;
use Statamic\Stache\Stores\CollectionEntriesStore;
use Statamic\Stache\Stores\EntriesStore;
use Statamic\Structures\CollectionStructure;
use Statamic\Structures\Tree;
use Statamic\Taxonomies\LocalizedTerm;
use UAMSWebAetherKnowledgeBase\Entries\KnowledgeBaseEntry;

/**
 * The directory this test's Stache stores write under.
 *
 * @param  ?string  $set  The directory to remember, when the test is starting
 */
function kbStacheRoot(?string $set = null): string
{
    static $root = '';

    return $root = $set ?? $root;
}

/**
 * The directory holding this test's blueprints, so parallel workers never share one.
 *
 * @param  bool  $fresh  Whether to start a new directory for the test about to run
 */
function kbBlueprintDirectory(bool $fresh = false): string
{
    static $directory = null;

    if ($fresh || $directory === null) {
        $directory = sys_get_temp_dir().'/kb-entry-blueprints-'.uniqid('', true);
    }

    // Each test that uses the directory has it removed, and the next one makes it again
    File::ensureDirectoryExists(kbRemoveAfterTest($directory));

    return $directory;
}

/**
 * Build the structured `knowledge_bases` collection and its blueprints.
 *
 * @param  array<string, mixed>  $overrides  Collection setters to apply, by method name
 */
function kbSaveFixture(array $overrides = []): Collection
{
    $collection = mustBe(Collection::class, CollectionFacade::make('knowledge_bases'), 'the knowledge_bases collection');
    $collection->title('Knowledge Bases');
    $collection->routes('{parent_uri}/{slug}');
    $collection->sites(['default', 'health']);
    $collection->structureContents(['root' => false]);

    foreach ($overrides as $method => $value) {
        $collection->{$method}($value);
    }

    $collection->save();

    foreach (['knowledge_base', 'topic', 'article', 'glossary'] as $handle) {
        File::put(kbBlueprintDirectory()."/{$handle}.yaml", implode("\n", [
            "title: {$handle}",
            'tabs:',
            '  main:',
            '    sections:',
            '      -',
            '        fields:',
            '          -',
            '            handle: title',
            '            field:',
            '              type: text',
            '          -',
            '            handle: '.KnowledgeBaseEntry::MOUNT_FIELD,
            '            field:',
            '              type: entries',
            '              max_items: 1',
            '',
        ]));
    }

    Blueprint::addNamespace('collections.knowledge_bases', kbBlueprintDirectory());

    return $collection;
}

/**
 * End the current request: forget every Blink memo, as a new request starts with none.
 */
function kbNewRequest(): void
{
    Blink::flush();

    foreach (['entry-uris', 'structure-uris', 'structure-entries', 'collection-mounts'] as $store) {
        kbBlinkStore($store)->flush();
    }

    // The Stache keeps its tree objects between calls, and each memoizes the pages and URIs it built, which a
    // request in production would not carry over
    $structure = StructureFacade::findByHandle('collection::knowledge_bases');
    if ($structure instanceof CollectionStructure) {
        foreach (['default', 'health'] as $site) {
            $tree = $structure->in($site);
            if ($tree instanceof Tree) {
                $tree->flushCache();
            }
        }
    }
}

/**
 * A named Blink store.
 */
function kbBlinkStore(string $name): SpatieBlink
{
    return mustBe(SpatieBlink::class, Blink::store($name), "the {$name} Blink store");
}

/**
 * A spy on the log, for asserting what a save logged.
 */
function kbLogSpy(): LegacyMockInterface
{
    return mustBe(LegacyMockInterface::class, Log::spy(), 'the log spy');
}

/**
 * A collection the test has saved.
 */
function kbSaveCollection(string $handle = 'knowledge_bases'): Collection
{
    return mustBe(Collection::class, CollectionFacade::findByHandle($handle), "the {$handle} collection");
}

/**
 * Make (unsaved) a plain entry in another collection.
 */
function kbPlainEntry(string $id, string $collection, string $slug): StatamicEntry
{
    $entry = mustBe(StatamicEntry::class, EntryFacade::make(), 'a new entry');
    $entry->id($id);
    $entry->collection($collection);
    $entry->slug($slug);

    return $entry;
}

/**
 * The `uri` index of a collection's entries, freshly loaded.
 */
function kbUriIndex(string $collection): Index
{
    $index = mustBe(Index::class, kbEntriesStore($collection)->index('uri'), "the {$collection} uri index");
    $index->load();

    return $index;
}

/**
 * The Stache store holding a collection's entries.
 */
function kbEntriesStore(string $collection): CollectionEntriesStore
{
    $entries = mustBe(EntriesStore::class, Stache::store('entries'), 'the entries store');

    return mustBe(CollectionEntriesStore::class, $entries->store($collection), "the {$collection} entries store");
}

/**
 * Make (unsaved) a `knowledge_bases` entry.
 */
function kbSaveEntry(string $id, string $blueprint, string $slug, string $site = 'default'): KnowledgeBaseEntry
{
    $entry = new KnowledgeBaseEntry;
    $entry->id($id);
    $entry->collection('knowledge_bases');
    $entry->blueprint($blueprint);
    $entry->locale($site);
    $entry->slug($slug);
    $entry->data(['title' => ucfirst($slug)]);

    return $entry;
}

/**
 * Find a `knowledge_bases` entry that the test has saved.
 */
function kbFind(string $id): KnowledgeBaseEntry
{
    // A copy, as a request reads one: the Stache re-syncs the original of the instance it caches whenever the entry is
    // found again, which would leave a change the test made on that instance looking clean to the save
    return clone mustBe(KnowledgeBaseEntry::class, EntryFacade::find($id), "entry {$id}");
}

/**
 * Find any entry the test has saved, whatever its class.
 */
function kbAnyEntry(string $id): StatamicEntry
{
    return mustBe(StatamicEntry::class, EntryFacade::find($id), "entry {$id}");
}

/**
 * Make a localization of an entry with a fixed id, so tests can name it.
 */
function kbLocalize(StatamicEntry $entry, string $id, bool $cascade = false): StatamicEntry
{
    $localization = mustBe(StatamicEntry::class, $entry instanceof KnowledgeBaseEntry
        ? $entry->makeLocalization('health', $cascade)
        : $entry->makeLocalization('health'), "the localization {$id}");
    $localization->id($id);

    return $localization;
}

/**
 * The id of an entry's origin, or null when it has none.
 */
function kbOriginId(StatamicEntry $entry): mixed
{
    $origin = $entry->origin();

    return $origin instanceof StatamicEntry ? $origin->id() : null;
}

/**
 * The collection's tree for a site, read fresh.
 */
function kbTree(string $site = 'default'): Tree
{
    $structure = mustBe(CollectionStructure::class, kbSaveCollection()->structure(), 'the knowledge_bases structure');

    return mustBe(Tree::class, $structure->in($site), "the {$site} tree");
}

/**
 * The tree for a site as stored, before `validateTree()` adds the entries it is missing.
 *
 * @return array<array-key, mixed>
 */
function kbRawTree(string $site = 'default'): array
{
    kbNewRequest();

    return mustBeArray(new ReflectionProperty(Tree::class, 'tree')->getValue(kbTree($site)), "the stored {$site} tree");
}

/**
 * Store the default tree, then save the given entries quietly, each a separate request.
 *
 * @param  list<KnowledgeBaseEntry>  $entries
 * @param  array<int, array<string, mixed>>  $tree
 */
function kbSeed(array $entries, array $tree): void
{
    // The tree goes first, so each save finds its entry already placed and leaves it there
    kbStoreTree($tree);

    foreach ($entries as $entry) {
        $entry->saveQuietly();
        kbNewRequest();
    }

    // Then again, so the tree object the Stache holds drops the pages it memoized while an entry was missing
    kbStoreTree($tree);
}

/**
 * Store a site's tree, then end the request.
 *
 * @param  array<int, array<string, mixed>>  $tree
 */
function kbStoreTree(array $tree, string $site = 'default'): void
{
    $stored = kbTree($site);
    $stored->tree($tree);
    $stored->save();
    kbNewRequest();
}

/**
 * The default-site hierarchy the localization tests start from: root, topic, article.
 */
function kbSeedHierarchy(): KnowledgeBaseEntry
{
    kbSeed(
        [kbSaveEntry('kb-root', 'knowledge_base', 'kb'), kbSaveEntry('kb-topic', 'topic', 'topic'), kbSaveEntry('kb-article', 'article', 'article')],
        [['entry' => 'kb-root', 'children' => [['entry' => 'kb-topic', 'children' => [['entry' => 'kb-article']]]]]],
    );

    return kbFind('kb-root');
}

/**
 * Map a stored tree to the origin id of each entry, so a localized hierarchy reads like its source.
 *
 * @param  array<array-key, mixed>  $tree
 * @return array<array-key, array<string, mixed>>
 */
function kbTreeByOrigin(array $tree): array
{
    return array_map(function (mixed $node): array {
        $node = mustBeStringKeyed($node, 'a tree node');
        $mapped = ['origin' => kbOriginId(kbAnyEntry(mustBeString($node['entry'], 'a tree node entry')))];
        if (isset($node['children'])) {
            $mapped['children'] = kbTreeByOrigin(mustBeArray($node['children'], 'a tree node children'));
        }

        return $mapped;
    }, $tree);
}

/**
 * The ids of the `knowledge_bases` entries on a site whose origin is the given id.
 *
 * @return list<string>
 */
function kbLocalizationsOf(string $originId, string $site = 'health'): array
{
    kbNewRequest();

    $query = mustBe(EntryQueryBuilder::class, EntryFacade::query(), 'an entry query');
    $query->where('collection', 'knowledge_bases');
    $query->where('locale', $site);
    $query->where('origin', $originId);

    $entries = mustBe(Illuminate\Support\Collection::class, $query->get(), 'the queried entries');

    return array_values(array_map(
        fn (mixed $entry): string => mustBeString(mustBe(StatamicEntry::class, $entry, 'a queried entry')->id(), 'an entry id'),
        $entries->all(),
    ));
}

/**
 * The slugs of the `kb_tags` terms, as the term query sees them now.
 *
 * @return list<mixed>
 */
function kbTermSlugs(): array
{
    $terms = mustBe(TermQueryBuilder::class, Term::query(), 'a term query');
    $terms->where('taxonomy', 'kb_tags');

    return array_values(array_map(
        fn (mixed $term): mixed => mustBe(LocalizedTerm::class, $term, 'a term')->slug(),
        mustBe(Illuminate\Support\Collection::class, $terms->get(), 'the queried terms')->all(),
    ));
}
