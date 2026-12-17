<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use Statamic\Entries\Entry;
use Statamic\Facades\Data;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\Site;
use UAMSWebAetherKnowledgeBase\Services\KnowledgeBase\KnowledgeBaseMountRedirector;

uses(MockeryPHPUnitIntegration::class);

/**
 * @covers \UAMSWebAetherKnowledgeBase\Services\KnowledgeBase\KnowledgeBaseMountRedirector
 *
 * Mutation: 100% on UAMSWebAetherKnowledgeBase\Services\KnowledgeBase\KnowledgeBaseMountRedirector (51 mutants, --covered-only).
 *
 * @command  vendor/bin/pest tests/Integration/Services/KnowledgeBase/KnowledgeBaseMountRedirectorTest.php
 */

/**
 * Stub the current site handle so the redirector scopes its lookups.
 */
function knowledgeBaseMountRedirectorFakeCurrentSite(string $handle = 'default'): void
{
    // Build a minimal site double exposing only handle().
    $site = Mockery::mock();
    $site->shouldReceive('handle')->andReturn($handle);

    // Make Site::current() return the double.
    Site::shouldReceive('current')->andReturn($site);
}

/**
 * Build a knowledge base root double with a slug and mount reference.
 *
 * @return Entry&MockInterface
 */
function knowledgeBaseMountRedirectorFakeRoot(string $slug, string $mountId): Entry
{
    // A root entry double exposing slug() and the raw mount reference.
    $root = Mockery::mock(Entry::class);
    $root->shouldReceive('slug')->andReturn($slug);
    $root->shouldReceive('get')->with('mount_parent')->andReturn([$mountId]);

    return $root;
}

/**
 * Stub Entry::query() to return the given mounted root entries.
 *
 * @param  array<int, Entry>  $roots  The mounted root entries to return
 * @param  string  $site  The site handle the query must be scoped to
 */
function knowledgeBaseMountRedirectorFakeMountedRoots(array $roots, string $site = 'default'): void
{
    // A query builder double that must be restricted to the collection, the root blueprint and the site.
    $builder = Mockery::mock();
    $builder->shouldReceive('where')->with('collection', 'knowledge_bases')->once()->andReturnSelf();
    $builder->shouldReceive('where')->with('blueprint', 'knowledge_base')->once()->andReturnSelf();
    $builder->shouldReceive('where')->with('site', $site)->once()->andReturnSelf();
    $builder->shouldReceive('get')->andReturn(collect($roots));

    // Entry::query() yields the builder double.
    EntryFacade::shouldReceive('query')->andReturn($builder);
}

it('redirects an old url to the mounted url', function (): void {
    knowledgeBaseMountRedirectorFakeCurrentSite('default');

    // A root with slug `kb` mounted under page `p1`.
    knowledgeBaseMountRedirectorFakeMountedRoots([knowledgeBaseMountRedirectorFakeRoot('kb', 'p1')]);

    // The mount parent page resolves to /about.
    $mountPage = Mockery::mock(Entry::class);
    $mountPage->shouldReceive('uri')->andReturn('/about');
    EntryFacade::shouldReceive('find')->with('p1')->andReturn($mountPage);

    // The old URL no longer resolves; the mounted URL does.
    Data::shouldReceive('findByUri')->with('/kb', 'default')->andReturn(null);
    Data::shouldReceive('findByUri')->with('/about/kb', 'default')->andReturn(Mockery::mock(Entry::class));

    $target = (new KnowledgeBaseMountRedirector)->target(Request::create('http://localhost/kb', 'GET'));

    expect($target)->toBe('/about/kb');
});

it('maps descendant old urls', function (): void {
    knowledgeBaseMountRedirectorFakeCurrentSite('default');
    knowledgeBaseMountRedirectorFakeMountedRoots([knowledgeBaseMountRedirectorFakeRoot('kb', 'p1')]);

    $mountPage = Mockery::mock(Entry::class);
    $mountPage->shouldReceive('uri')->andReturn('/about');
    EntryFacade::shouldReceive('find')->with('p1')->andReturn($mountPage);

    // A topic under the old root path maps to the mounted topic path.
    Data::shouldReceive('findByUri')->with('/kb/topic', 'default')->andReturn(null);
    Data::shouldReceive('findByUri')->with('/about/kb/topic', 'default')->andReturn(Mockery::mock(Entry::class));

    $target = (new KnowledgeBaseMountRedirector)->target(Request::create('http://localhost/kb/topic', 'GET'));

    expect($target)->toBe('/about/kb/topic');
});

it('returns null when no mounted kb matches', function (): void {
    knowledgeBaseMountRedirectorFakeCurrentSite('default');
    knowledgeBaseMountRedirectorFakeMountedRoots([knowledgeBaseMountRedirectorFakeRoot('kb', 'p1')]);

    // A URL that does not start with the root slug never matches.
    $target = (new KnowledgeBaseMountRedirector)->target(Request::create('http://localhost/something/else', 'GET'));

    expect($target)->toBeNull();
});

it('returns null when the old url still resolves', function (): void {
    knowledgeBaseMountRedirectorFakeCurrentSite('default');
    knowledgeBaseMountRedirectorFakeMountedRoots([knowledgeBaseMountRedirectorFakeRoot('kb', 'p1')]);

    $mountPage = Mockery::mock(Entry::class);
    $mountPage->shouldReceive('uri')->andReturn('/about');
    EntryFacade::shouldReceive('find')->with('p1')->andReturn($mountPage);

    // The old URL still resolves to content, so it must not be redirected.
    Data::shouldReceive('findByUri')->with('/kb', 'default')->andReturn(Mockery::mock(Entry::class));

    $target = (new KnowledgeBaseMountRedirector)->target(Request::create('http://localhost/kb', 'GET'));

    expect($target)->toBeNull();
});

it('ignores unsafe request methods', function (): void {
    // No facades should be consulted for a non-safe method.
    $target = (new KnowledgeBaseMountRedirector)->target(Request::create('http://localhost/kb', 'POST'));

    expect($target)->toBeNull();
});

it('consults no site or entry lookup for an unsafe request method', function (): void {
    Site::shouldReceive('current')->never();
    EntryFacade::shouldReceive('query')->never();

    expect((new KnowledgeBaseMountRedirector)->target(Request::create('http://localhost/kb', 'POST')))->toBeNull();
});

it('consults no site or entry lookup for the site root', function (): void {
    Site::shouldReceive('current')->never();
    EntryFacade::shouldReceive('query')->never();

    expect((new KnowledgeBaseMountRedirector)->target(Request::create('http://localhost/', 'GET')))->toBeNull();
});

it('trims a trailing slash left by a decoded path before matching', function (): void {
    knowledgeBaseMountRedirectorFakeCurrentSite('default');
    knowledgeBaseMountRedirectorFakeMountedRoots([knowledgeBaseMountRedirectorFakeRoot('kb', 'p1')]);

    $mountPage = Mockery::mock(Entry::class);
    $mountPage->shouldReceive('uri')->andReturn('/about');
    EntryFacade::shouldReceive('find')->with('p1')->andReturn($mountPage);

    // `%2F` decodes to a trailing slash that must not reach the lookups.
    Data::shouldReceive('findByUri')->with('/kb', 'default')->andReturn(null);
    Data::shouldReceive('findByUri')->with('/about/kb', 'default')->andReturn(Mockery::mock(Entry::class));

    expect((new KnowledgeBaseMountRedirector)->target(Request::create('http://localhost/kb%2F', 'GET')))->toBe('/about/kb');
});

it('does not claim a url that merely begins with the root slug', function (): void {
    knowledgeBaseMountRedirectorFakeCurrentSite('default');
    knowledgeBaseMountRedirectorFakeMountedRoots([knowledgeBaseMountRedirectorFakeRoot('kb', 'p1')]);

    // No mount page or content lookup may happen for `/kb-archive`.
    EntryFacade::shouldReceive('find')->never();
    Data::shouldReceive('findByUri')->never();

    expect((new KnowledgeBaseMountRedirector)->target(Request::create('http://localhost/kb-archive', 'GET')))->toBeNull();
});

it('returns null when the mount parent entry cannot be found', function (): void {
    knowledgeBaseMountRedirectorFakeCurrentSite('default');
    knowledgeBaseMountRedirectorFakeMountedRoots([knowledgeBaseMountRedirectorFakeRoot('kb', 'gone')]);

    EntryFacade::shouldReceive('find')->with('gone')->andReturn(null);
    Data::shouldReceive('findByUri')->never();

    expect((new KnowledgeBaseMountRedirector)->target(Request::create('http://localhost/kb', 'GET')))->toBeNull();
});

it('returns null without looking the mount parent up when the mount reference is empty', function (): void {
    knowledgeBaseMountRedirectorFakeCurrentSite('default');

    // A one-item list holding no id passes the root filter but names no mount parent.
    $root = Mockery::mock(Entry::class);
    $root->shouldReceive('slug')->andReturn('kb');
    $root->shouldReceive('get')->with('mount_parent')->andReturn([null]);
    knowledgeBaseMountRedirectorFakeMountedRoots([$root]);

    EntryFacade::shouldReceive('find')->never();
    Data::shouldReceive('findByUri')->never();

    expect((new KnowledgeBaseMountRedirector)->target(Request::create('http://localhost/kb', 'GET')))->toBeNull();
});

it('scopes the root query to the current site', function (): void {
    knowledgeBaseMountRedirectorFakeCurrentSite('health');
    knowledgeBaseMountRedirectorFakeMountedRoots([], 'health');

    expect((new KnowledgeBaseMountRedirector)->target(Request::create('http://localhost/kb', 'GET')))->toBeNull();
});
