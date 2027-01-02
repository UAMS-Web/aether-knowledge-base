<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Statamic\Facades\Blueprint;
use UAMSWebAetherKnowledgeBase\Services\KnowledgeBase\KnowledgeBaseComputedFieldsService;

covers(KnowledgeBaseComputedFieldsService::class);

/**
 * The ancestor computed fields read their defaults from the `knowledge_base` blueprint the
 * add-on serves (#41). The `collections.knowledge_bases.knowledge_base` handle resolves only
 * through a host copy of the blueprint, so once a host deleted its copy every default read
 * back as null; the namespaced handle resolves with or without one.
 *
 * The add-on's own blueprint imports host fieldsets the test application lacks, so a small
 * stand-in is served under the same namespace. The test application has no host copy, which
 * is the case under test.
 *
 * @command  php artisan test --compact tests/Integration/Services/KnowledgeBase/KnowledgeBaseBlueprintDefaultsTest.php
 */
beforeEach(function (): void {
    // A directory per test, so parallel workers never share one
    $this->blueprintDirectory = kbRemoveAfterTest(sys_get_temp_dir().'/kb-blueprint-defaults-'.uniqid('', true));
    File::ensureDirectoryExists($this->blueprintDirectory);

    // Serve a stand-in knowledge_base blueprint as the add-on's namespace does
    File::put($this->blueprintDirectory.'/knowledge_base.yaml', <<<'YAML'
        title: Knowledge Base
        tabs:
          main:
            sections:
              -
                fields:
                  -
                    handle: toc_label
                    field:
                      type: text
                      default: On this page
                  -
                    handle: topic_search_placeholder
                    field:
                      type: text
                      default: Search topics
                  -
                    handle: no_default
                    field:
                      type: text
        YAML);
    Blueprint::addNamespace('collections.knowledge_bases', $this->blueprintDirectory);
});

afterEach(function (): void {
    File::deleteDirectory($this->blueprintDirectory);
});

/**
 * Read a field's default through the service, which memoizes it per source handle.
 */
function kbBlueprintDefault(string $handle): mixed
{
    return new ReflectionMethod(KnowledgeBaseComputedFieldsService::class, 'knowledgeBaseFieldDefault')
        ->invoke(new KnowledgeBaseComputedFieldsService, $handle);
}

it('has no host copy of the blueprint, only the served one', function (): void {
    // Control: the served blueprint resolves through its namespace, the dotted handle does not
    expect(Blueprint::find('collections.knowledge_bases::knowledge_base'))->not->toBeNull()
        ->and(Blueprint::find('collections.knowledge_bases.knowledge_base'))->toBeNull();
});

it('returns the blueprint default for a computed field with no host copy', function (string $handle, string $default): void {
    expect(kbBlueprintDefault($handle))->toBe($default);
})->with([
    'toc_label' => ['toc_label', 'On this page'],
    'topic_search_placeholder' => ['topic_search_placeholder', 'Search topics'],
]);

it('keeps the host copy default when the host has its own blueprint', function (): void {
    // Serve a host copy where Statamic looks for the collection's own blueprints
    $hostDirectory = $this->blueprintDirectory.'/host';
    File::ensureDirectoryExists($hostDirectory.'/collections/knowledge_bases');
    File::put($hostDirectory.'/collections/knowledge_bases/knowledge_base.yaml', <<<'YAML'
        title: Knowledge Base
        tabs:
          main:
            sections:
              -
                fields:
                  -
                    handle: toc_label
                    field:
                      type: text
                      default: Host label
        YAML);
    $previous = Blueprint::directory();
    Blueprint::setDirectory($hostDirectory);

    try {
        // The host's own default answers, not the served blueprint's
        expect(kbBlueprintDefault('toc_label'))->toBe('Host label');
    } finally {
        Blueprint::setDirectory($previous);
    }
});

it('returns null for a field the blueprint gives no default', function (): void {
    expect(kbBlueprintDefault('no_default'))->toBeNull();
});

it('returns null for a field the blueprint does not have', function (): void {
    expect(kbBlueprintDefault('missing_field'))->toBeNull();
});
