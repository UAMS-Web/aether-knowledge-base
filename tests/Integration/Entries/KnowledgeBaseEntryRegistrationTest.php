<?php

declare(strict_types=1);

use UAMSWeb\Aether\Shared\Entries\EntryClassRegistry;
use UAMSWebAetherKnowledgeBase\Entries\KnowledgeBaseEntry;
use UAMSWebAetherKnowledgeBase\ServiceProvider;

covers(ServiceProvider::class);

/**
 * The add-on registers its own entry class for `knowledge_bases` through `aether-shared`'s registry, which a
 * host reads to build each collection's entries (UAMS-Web/uams-statamic#1653).
 *
 * @command  vendor/bin/pest tests/Integration/Entries/KnowledgeBaseEntryRegistrationTest.php
 */
it('registers the knowledge base entry class for the knowledge_bases collection', function (): void {
    expect(app(EntryClassRegistry::class)->classFor('knowledge_bases'))->toBe(KnowledgeBaseEntry::class);
});

it('lists the knowledge base entry class among the registered classes', function (): void {
    expect(app(EntryClassRegistry::class)->classes())->toContain(KnowledgeBaseEntry::class);
});

it('registers no class for the tags collection, whose entries stay Statamic entries', function (): void {
    expect(app(EntryClassRegistry::class)->classFor('knowledge_base_tags'))->toBeNull();
});
