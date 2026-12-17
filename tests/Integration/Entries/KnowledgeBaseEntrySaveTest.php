<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\Entries\Collection;
use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Site;
use Statamic\Facades\Stache;
use Statamic\Structures\Tree;
use UAMSWebAetherKnowledgeBase\Entries\KnowledgeBaseEntry;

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
 * `KnowledgeBaseEntryLocalizationTest.php`; this file covers structure placement, localization on save and
 * `makeLocalization()`, and `KnowledgeBaseEntrySideEffectsTest.php` covers the rest of the class. The two share the
 * fixture in `tests/Support/knowledge-base-entry-fixture.php`, and are separate classes so that parallel workers
 * share their time between them.
 *
 * @command  vendor/bin/pest tests/Integration/Entries/KnowledgeBaseEntrySaveTest.php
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

describe('structure placement on save', function (): void {
    it('appends a new entry under the parent in its data, against a tree read before the entry existed', function (): void {
        kbSeed([kbSaveEntry('kb-root', 'knowledge_base', 'kb')], [['entry' => 'kb-root']]);

        // The request's first tree read happens before the topic exists
        kbTree()->tree();
        $topic = kbSaveEntry('kb-topic', 'topic', 'topic');
        $topic->set('parent', 'kb-root');

        expect($topic->save())->toBeTrue()
            ->and(kbRawTree())->toBe([['entry' => 'kb-root', 'children' => [['entry' => 'kb-topic']]]]);
    });

    it('appends a new entry with no parent at the top level, against a tree read before it existed', function (): void {
        kbSeed([kbSaveEntry('kb-root', 'knowledge_base', 'kb')], [['entry' => 'kb-root']]);

        kbTree()->tree();
        kbSaveEntry('kb-second', 'knowledge_base', 'second')->save();

        expect(kbRawTree())->toBe([['entry' => 'kb-root'], ['entry' => 'kb-second']]);
    });

    it('keeps an entry with no parent in its data under its current structure parent', function (): void {
        kbSeed(
            [kbSaveEntry('kb-root', 'knowledge_base', 'kb'), kbSaveEntry('kb-topic', 'topic', 'topic')],
            [['entry' => 'kb-root', 'children' => [['entry' => 'kb-topic']]]],
        );

        $topic = kbFind('kb-topic');
        $topic->set('title', 'Renamed');

        expect($topic->save())->toBeTrue()
            ->and(kbRawTree())->toBe([['entry' => 'kb-root', 'children' => [['entry' => 'kb-topic']]]]);
    });

    it('appends a new entry under its parent whatever the request read first', function (): void {
        kbSeed([kbSaveEntry('kb-root', 'knowledge_base', 'kb')], [['entry' => 'kb-root']]);

        $topic = kbSaveEntry('kb-topic', 'topic', 'topic');
        $topic->set('parent', 'kb-root');
        $topic->save();

        expect(kbRawTree())->toBe([['entry' => 'kb-root', 'children' => [['entry' => 'kb-topic']]]]);
    });

    it('skips an after-save callback that is not callable', function (): void {
        $entry = kbSaveEntry('kb-root', 'knowledge_base', 'kb');
        $calls = [];
        new ReflectionProperty(StatamicEntry::class, 'afterSaveCallbacks')
            ->setValue($entry, ['not a function', function ($saved) use (&$calls): void {
                $calls[] = mustBe(StatamicEntry::class, $saved, 'the saved entry')->id();
            }]);

        expect($entry->save())->toBeTrue()
            ->and($calls)->toBe(['kb-root']);
    });

    it('adds nothing to the tree of an orderable collection', function (): void {
        kbSaveFixture(['structureContents' => ['root' => false, 'max_depth' => 1]]);
        kbNewRequest();

        $addToStructure = new ReflectionMethod(KnowledgeBaseEntry::class, 'addToStructure');

        expect($addToStructure->invoke(kbSaveEntry('kb-root', 'knowledge_base', 'kb'), 'default'))->toBeNull();
    });

    it('adds nothing to the tree of a collection with no structure', function (): void {
        kbSaveFixture(['structure' => null]);
        kbNewRequest();

        $addToStructure = new ReflectionMethod(KnowledgeBaseEntry::class, 'addToStructure');
        $entry = kbSaveEntry('kb-root', 'knowledge_base', 'kb');

        expect($addToStructure->invoke($entry, 'default'))->toBeNull()
            ->and($entry->save())->toBeTrue();
    });
});

describe('localization on save', function (): void {
    /**
     * Seed a root with a topic and a glossary child, the glossary with a child of its own.
     * The tree validator names no rule for `glossary`, so a localization of one may stay
     * unplaced in the target tree without the validator rejecting the next tree save.
     */
    function kbSeedWithGlossary(): KnowledgeBaseEntry
    {
        kbSeed(
            [
                kbSaveEntry('kb-root', 'knowledge_base', 'kb'),
                kbSaveEntry('kb-topic', 'topic', 'topic'),
                kbSaveEntry('kb-glossary', 'glossary', 'glossary'),
                kbSaveEntry('kb-glossary-child', 'glossary', 'glossary-child'),
            ],
            [['entry' => 'kb-root', 'children' => [
                ['entry' => 'kb-topic'],
                ['entry' => 'kb-glossary', 'children' => [['entry' => 'kb-glossary-child']]],
            ]]],
        );

        return kbFind('kb-root');
    }

    it('does not localize the subtree twice when the localized root is saved again', function (): void {
        kbLocalize(kbSeedHierarchy(), 'kb-root-health')->save();
        kbNewRequest();

        kbFind('kb-root-health')->save();

        expect(kbLocalizationsOf('kb-topic'))->toHaveCount(1)
            ->and(kbLocalizationsOf('kb-article'))->toHaveCount(1);
    });

    it('saves a localized topic again, which only a new direct localization is refused', function (): void {
        kbLocalize(kbSeedHierarchy(), 'kb-root-health')->save();
        kbNewRequest();

        expect(kbFind(kbLocalizationsOf('kb-topic')[0])->save())->toBeTrue();
    });

    it('does not cascade from a second localization of a root already localized in the target site', function (): void {
        kbLocalize(kbSeedHierarchy(), 'kb-root-health')->save();
        kbNewRequest();

        kbLocalize(kbFind('kb-root'), 'kb-root-health-2')->save();

        $placed = json_encode(kbRawTree('health'));
        expect(kbLocalizationsOf('kb-root'))->toHaveCount(2)
            ->and(kbLocalizationsOf('kb-topic'))->toHaveCount(1)
            ->and($placed)->not->toContain('kb-root-health-2');
    });

    it('skips a child already localized in the target site, with its subtree', function (): void {
        kbSeedWithGlossary();
        kbLocalize(kbFind('kb-glossary'), 'kb-glossary-health', true)->saveQuietly();
        kbNewRequest();

        kbLocalize(kbFind('kb-root'), 'kb-root-health')->save();

        expect(kbLocalizationsOf('kb-topic'))->toHaveCount(1)
            ->and(kbLocalizationsOf('kb-glossary'))->toBe(['kb-glossary-health'])
            ->and(kbLocalizationsOf('kb-glossary-child'))->toBe([]);
    });

    it('logs and skips a child page whose entry cannot be found, and goes on to its siblings', function (): void {
        kbSeedWithGlossary();
        $ghost = kbSaveEntry('kb-ghost', 'glossary', 'ghost');
        kbSeed([$ghost], [['entry' => 'kb-root', 'children' => [
            ['entry' => 'kb-ghost'],
            ['entry' => 'kb-topic'],
            ['entry' => 'kb-glossary', 'children' => [['entry' => 'kb-glossary-child']]],
        ]]]);
        $root = kbFind('kb-root');

        // Memoize the tree with the child in it, then remove the entry behind it
        kbTree()->tree();
        kbEntriesStore('knowledge_bases')->delete($ghost);
        $log = kbLogSpy();

        kbLocalize($root, 'kb-root-health')->save();

        $log->shouldHaveReceived('warning')->with(
            'KnowledgeBaseEntry::localizeDescendantsFromStructure: Child entry not found in structure',
            ['child_id' => 'kb-ghost', 'parent_id' => 'kb-root-health'],
        )->once();
        expect(kbLocalizationsOf('kb-topic'))->toHaveCount(1)
            ->and(kbLocalizationsOf('kb-glossary-child'))->toHaveCount(1);
    });

    it('saves the localized root of an orderable collection, which has no tree to add it to', function (): void {
        kbSaveFixture(['structureContents' => ['root' => false, 'max_depth' => 1]]);
        kbNewRequest();
        kbSeed([kbSaveEntry('kb-root', 'knowledge_base', 'kb')], [['entry' => 'kb-root']]);

        expect(kbLocalize(kbFind('kb-root'), 'kb-root-health')->save())->toBeTrue()
            ->and(kbLocalizationsOf('kb-root'))->toBe(['kb-root-health']);
    });

    it('rejects saving a new topic or article localization made directly, and logs it', function (string $origin, string $blueprint): void {
        kbSeedHierarchy();
        $log = kbLogSpy();

        $localization = kbSaveEntry('kb-local', $blueprint, 'local', 'health');
        $localization->origin($origin);

        expect(fn (): bool => $localization->save())->toThrow(
            Exception::class,
            sprintf("Only Knowledge Base entries can be localized. '%s' entries are not allowed to be localized directly.", $blueprint),
        );
        $log->shouldHaveReceived('error')->with(
            'KnowledgeBaseEntry::save: Throwing exception due to invalid blueprint',
            ['entry_id' => 'kb-local', 'blueprint' => $blueprint],
        )->once();
    })->with([['kb-topic', 'topic'], ['kb-article', 'article']]);

    it('saves a glossary localization, which no rule names', function (): void {
        kbSeed([kbSaveEntry('kb-origin', 'glossary', 'origin')], [['entry' => 'kb-origin']]);

        $localization = kbSaveEntry('kb-local', 'glossary', 'origin', 'health');
        $localization->origin('kb-origin');

        expect($localization->save())->toBeTrue()
            ->and(kbLocalizationsOf('kb-origin'))->toBe(['kb-local']);
    });
});

describe('makeLocalization', function (): void {
    it('copies the collection, origin, site, published state and slug', function (): void {
        $root = kbSeedHierarchy();
        $root->published(false);

        $localization = $root->makeLocalization('health');

        expect($localization->collectionHandle())->toBe('knowledge_bases')
            ->and(kbOriginId($localization))->toBe('kb-root')
            ->and($localization->locale())->toBe('health')
            ->and($localization->published())->toBeFalse()
            ->and($localization->slug())->toBe('kb');
    });

    it('rejects a direct topic or article localization and logs it', function (string $blueprint): void {
        $entry = kbSaveEntry('kb-'.$blueprint, $blueprint, $blueprint);
        $log = kbLogSpy();

        expect(fn (): StatamicEntry => $entry->makeLocalization('health'))->toThrow(
            Exception::class,
            sprintf("Only Knowledge Base entries can be localized. '%s' entries are not allowed to be localized directly.", $blueprint),
        );
        $log->shouldHaveReceived('error')->with(
            'KnowledgeBaseEntry::makeLocalization: Throwing exception due to invalid blueprint',
            ['entry_id' => 'kb-'.$blueprint, 'blueprint' => $blueprint],
        )->once();
    })->with(['topic', 'article']);

    it('allows a topic localization made for a descendant cascade', function (): void {
        kbSeedHierarchy();

        $localization = kbFind('kb-topic')->makeLocalization('health', true);

        expect($localization->locale())->toBe('health')
            ->and(kbOriginId($localization))->toBe('kb-topic');
    });

    it('places a glossary localization at the top when its parent has no localization in the target tree', function (): void {
        kbSeed([kbSaveEntry('kb-root', 'knowledge_base', 'kb'), kbSaveEntry('kb-glossary', 'glossary', 'glossary')], [
            ['entry' => 'kb-root', 'children' => [['entry' => 'kb-glossary']]],
        ]);

        kbLocalize(kbFind('kb-glossary'), 'kb-glossary-health')->save();

        expect(kbRawTree('health'))->toBe([['entry' => 'kb-glossary-health']]);
    });

    it('places a glossary localization at the top when its parent localization is not in the stored target tree', function (): void {
        kbSeed([kbSaveEntry('kb-parent', 'glossary', 'parent'), kbSaveEntry('kb-child', 'glossary', 'child')], [
            ['entry' => 'kb-parent', 'children' => [['entry' => 'kb-child']]],
        ]);
        kbLocalize(kbFind('kb-parent'), 'kb-parent-health')->save();
        kbNewRequest();
        kbStoreTree([], 'health');

        kbLocalize(kbFind('kb-child'), 'kb-child-health')->save();

        expect(kbRawTree('health'))->toBe([['entry' => 'kb-child-health']]);
    });

    it('finds an entry in a stored tree past a branch that is not an array', function (): void {
        $contains = new ReflectionMethod(KnowledgeBaseEntry::class, 'storedTreeContains');

        expect($contains->invoke(null, ['not a branch', ['entry' => 'a', 'children' => [['entry' => 'b']]]], 'b'))->toBeTrue()
            ->and($contains->invoke(null, ['not a branch', ['entry' => 'a']], 'b'))->toBeFalse();
    });

    it('places nothing in a site the collection has no tree in', function (): void {
        kbSeed([kbSaveEntry('kb-glossary', 'glossary', 'glossary')], [['entry' => 'kb-glossary']]);
        $glossary = kbFind('kb-glossary');

        $append = new ReflectionMethod(KnowledgeBaseEntry::class, 'addToStructure')->invoke($glossary, 'health_ar_impact');
        expect($append)->toBeInstanceOf(Closure::class);
        mustBe(Closure::class, $append, 'the structure append')($glossary);

        expect(kbRawTree())->toBe([['entry' => 'kb-glossary']]);
    });

    it('places a top-level glossary localization at the top of the target tree', function (): void {
        kbSeed([kbSaveEntry('kb-glossary', 'glossary', 'glossary')], [['entry' => 'kb-glossary']]);

        kbLocalize(kbFind('kb-glossary'), 'kb-glossary-health')->save();

        expect(kbRawTree('health'))->toBe([['entry' => 'kb-glossary-health']]);
    });

    it('registers no callback for a knowledge base root or a cascade localization', function (): void {
        kbSeedHierarchy();
        $callbacks = new ReflectionProperty(StatamicEntry::class, 'afterSaveCallbacks');

        expect($callbacks->getValue(kbFind('kb-root')->makeLocalization('health')))->toBe([])
            ->and($callbacks->getValue(kbSaveEntry('kb-glossary', 'glossary', 'glossary')->makeLocalization('health', true)))->toBe([]);
    });
});

describe('the entry a localization is built as', function (): void {
    it('asks the container for the copy of this collection, naming the collection', function (): void {
        kbSeed([kbSaveEntry('kb-root', 'knowledge_base', 'kb')], [['entry' => 'kb-root']]);
        $asked = [];
        app()->bind(function (mixed $app, array $parameters) use (&$asked): EntryContract {
            $asked[] = $parameters;

            return new KnowledgeBaseEntry;
        });

        kbFind('kb-root')->makeLocalization('health');

        expect($asked)->toBe([['collectionHandle' => 'knowledge_bases']]);
    });
});
