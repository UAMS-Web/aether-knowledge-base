<?php

declare(strict_types=1);

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as IlluminateRoute;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\View\FileViewFinder;
use Statamic\Events\CollectionTreeSaved;
use Statamic\Events\CollectionTreeSaving;
use Statamic\Events\EntryDeleted;
use Statamic\Events\EntrySaved;
use Statamic\Events\EntrySaving;
use Statamic\Facades\Addon;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Scope;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;
use UAMSWeb\Aether\Publishing\Contracts\SuppliesEntryRestrictions;
use UAMSWebAetherKnowledgeBase\Listeners\RefreshKnowledgeBaseMountUris;
use UAMSWebAetherKnowledgeBase\Listeners\ValidateKnowledgeBaseEntry;
use UAMSWebAetherKnowledgeBase\Listeners\ValidateKnowledgeBaseTree;
use UAMSWebAetherKnowledgeBase\ServiceProvider;
use UAMSWebAetherKnowledgeBase\Services\KnowledgeBase\KnowledgeBaseEntryRestrictions;
use UAMSWebAetherKnowledgeBase\Services\KnowledgeBase\KnowledgeBaseMountUriRefresher;

/**
 * The sets the registry offers in the interactive group, by handle.
 *
 * @return array<string, array<string, mixed>>
 */
function blockSets(BlockRegistry $registry): array
{
    $group = $registry->grouped(BlockRegistry::BLOCK)['interactive'] ?? [];

    /** @var array<string, array<string, mixed>> $sets */
    $sets = Arr::array($group, 'sets', []);

    return $sets;
}

/**
 * Run the provider's topics block registration, as it runs once every provider has registered.
 *
 * @param  string|null  $directory  A page builder registry directory to read instead of the installed one.
 */
function runTopicsBlockRegistration(?string $directory = null): void
{
    $provider = app()->getProvider(ServiceProvider::class);
    if (! $provider instanceof ServiceProvider) {
        throw new RuntimeException('The add-on provider is not registered.');
    }

    if ($directory !== null) {
        new ReflectionProperty($provider, 'pageBuilderRegistryDirectory')->setValue($provider, $directory);
    }

    new ReflectionMethod($provider, 'registerTopicsBlock')->invoke($provider);
}

/**
 * The add-on boots inside a minimal Statamic.
 *
 * @command  vendor/bin/pest tests/Integration/ServiceProviderTest.php
 */
it('is discovered by Statamic as an add-on', function (): void {
    // Expect the add-on among those Statamic booted
    expect(Addon::all()->map->package()->all())->toContain('uams-web/aether-knowledge-base');
});

it('publishes its config file under the tag the README names', function (): void {
    // Read the paths published under the config tag
    $paths = ServiceProvider::pathsToPublish(null, 'aether-knowledge-base-config');

    // Expect the package config to publish to the app's config directory
    expect(array_map(realpath(...), array_keys($paths)))->toBe([realpath(__DIR__.'/../../config/aether-knowledge-base.php')])
        ->and(array_values($paths))->toBe([config_path('aether-knowledge-base.php')]);
});

/**
 * The provider shares one mounted-knowledge-base URI refresher per application, so its
 * re-entry guard spans every listener call and the entry save hook.
 */
it('shares one URI refresher across every resolution', function (): void {
    // Resolve the refresher twice
    $first = app(KnowledgeBaseMountUriRefresher::class);

    // Expect the binding to be shared and both resolutions to be the same instance
    expect(app()->isShared(KnowledgeBaseMountUriRefresher::class))->toBeTrue()
        ->and(app(KnowledgeBaseMountUriRefresher::class))->toBe($first);
});

/**
 * The blueprints are served as each collection's own, so the handles the host and the
 * content already use keep resolving.
 */
it("serves each collection blueprint under the collection's own namespace", function (string $collection, array $blueprints): void {
    // Read the handles of the blueprints found for the collection
    $handles = Blueprint::in("collections/{$collection}")->map->handle()->values()->all();

    // Expect exactly the blueprints the add-on ships for it
    expect($handles)->toEqualCanonicalizing($blueprints);
})->with([
    'knowledge_bases' => ['knowledge_bases', ['article', 'knowledge_base', 'topic']],
    'knowledge_base_tags' => ['knowledge_base_tags', ['knowledge_base_tag']],
]);

it("serves the knowledge base views after the host's own", function (): void {
    // Read the view locations in lookup order
    $finder = View::getFinder();
    $paths = array_map(realpath(...), $finder instanceof FileViewFinder ? $finder->getPaths() : []);

    // Expect the add-on's views among them, and a template of its own to resolve
    expect($paths)->toContain(realpath(__DIR__.'/../../resources/views'))
        ->and(View::exists('knowledge_bases.default'))->toBeTrue()
        ->and(View::exists('page_builder._uamsweb_block_kb_topics'))->toBeTrue();
});

it('registers the article engagement routes, throttled and exempt from the CSRF check', function (string $name, string $uri): void {
    // Find the route by name
    $route = Route::getRoutes()->getByName($name);
    if (! $route instanceof IlluminateRoute) {
        throw new RuntimeException("The route {$name} is not registered.");
    }

    // Expect the same URI, the throttle and no CSRF middleware on it
    expect($route)->not->toBeNull()
        ->and($route->uri())->toBe($uri)
        ->and($route->methods())->toContain('POST')
        ->and($route->gatherMiddleware())->toContain('throttle:kb-engagement')
        ->and($route->excludedMiddleware())->toContain(PreventRequestForgery::class);
})->with([
    'view' => ['kb.articles.view', '!/kb/articles/{id}/view'],
    'react' => ['kb.articles.react', '!/kb/articles/{id}/react'],
]);

it('limits the engagement endpoints to 60 requests a minute per client address', function (): void {
    // Resolve the limiter the routes name
    $limiter = RateLimiter::limiter('kb-engagement');
    if (! $limiter instanceof Closure) {
        throw new RuntimeException('The kb-engagement limiter is not registered.');
    }

    // Expect one limit of 60 a minute, keyed by the address
    $limit = $limiter(Request::create('/', 'POST', server: ['REMOTE_ADDR' => '203.0.113.9']));
    if (! $limit instanceof Limit) {
        throw new RuntimeException('The limiter did not return a limit.');
    }

    expect($limit->maxAttempts)->toBe(60)
        ->and($limit->decaySeconds)->toBe(60)
        ->and($limit->key)->toBe('203.0.113.9');
});

it('loads the article engagement migration', function (): void {
    // Read the migration paths the migrator knows
    $paths = array_map(realpath(...), app()->make('migrator')->paths());

    // Expect the add-on's directory among them
    expect($paths)->toContain(realpath(__DIR__.'/../../database/migrations'));
});

it('registers its listeners on the events they handle', function (string $event, string $listener): void {
    // Read the class each registered listener closure was built for
    $registered = collect(Event::getListeners($event))
        ->map(fn (mixed $closure): mixed => $closure instanceof Closure ? new ReflectionFunction($closure)->getStaticVariables()['listener'] ?? null : null)
        ->filter(fn (mixed $target): bool => is_string($target))
        ->map(fn (string $target): string => explode('@', $target)[0])
        ->all();

    // Expect the event to reach the listener
    expect($registered)->toContain($listener);
})->with([
    'entry saving' => [EntrySaving::class, ValidateKnowledgeBaseEntry::class],
    'tree saving' => [CollectionTreeSaving::class, ValidateKnowledgeBaseTree::class],
    'entry saved' => [EntrySaved::class, RefreshKnowledgeBaseMountUris::class],
    'entry deleted' => [EntryDeleted::class, RefreshKnowledgeBaseMountUris::class],
    'tree saved' => [CollectionTreeSaved::class, RefreshKnowledgeBaseMountUris::class],
]);

it('leaves the topics block to a page builder whose shipped list names it', function (): void {
    // Give the container an empty registry, as when this provider runs before the page builder fills it
    $registry = new BlockRegistry;
    app()->instance(BlockRegistry::class, $registry);

    // Point the provider at a block list that names the block, as the page builder's v0.1.0 list did
    $directory = kbRemoveAfterTest(sys_get_temp_dir().'/kb-pb-'.uniqid());
    mkdir($directory);
    file_put_contents($directory.'/blocks.json', '{"uamsweb_block_kb_topics": {"display": "Knowledge Base Topics"}}');

    // Run the registration
    runTopicsBlockRegistration($directory);
    unlink($directory.'/blocks.json');
    rmdir($directory);

    // Expect no registration here, so the page builder's own default registers without a collision
    expect($registry->handles(BlockRegistry::BLOCK))->not->toContain('uamsweb_block_kb_topics');
});

it('registers the topics block under its own fieldset once the page builder no longer ships it', function (): void {
    // Point the provider at a page builder block list that omits the block
    $directory = kbRemoveAfterTest(sys_get_temp_dir().'/kb-pb-'.uniqid());
    mkdir($directory);
    file_put_contents($directory.'/blocks.json', '{}');
    $registry = new BlockRegistry;
    app()->instance(BlockRegistry::class, $registry);

    // Run the registration
    runTopicsBlockRegistration($directory);
    unlink($directory.'/blocks.json');
    rmdir($directory);

    // Expect this add-on's fieldset and the picker entry the site shows today
    expect(blockSets($registry)['uamsweb_block_kb_topics'] ?? null)->toBe([
        'display' => 'Knowledge Base Topics',
        'instructions' => 'List of knowledge base topics',
        'icon' => 'hierarchy-vertical-nav-flow',
        'fields' => [['import' => 'aether-knowledge-base::uamsweb_block_kb_topics']],
    ]);
});

it('leaves the block alone when the registry already holds it', function (): void {
    // Give the container a registry already holding a page builder registration of the block
    $registry = new BlockRegistry;
    $registry->registerBlock('uamsweb_block_kb_topics', 'aether-page-builder::uamsweb_block_kb_topics', ['display' => 'Knowledge Base Topics', 'group' => 'interactive']);

    app()->instance(BlockRegistry::class, $registry);

    // Run the registration again against a block list that omits it, so only the registry can stop it
    $directory = kbRemoveAfterTest(sys_get_temp_dir().'/kb-pb-'.uniqid());
    mkdir($directory);
    file_put_contents($directory.'/blocks.json', '{}');
    runTopicsBlockRegistration($directory);
    unlink($directory.'/blocks.json');
    rmdir($directory);

    // Expect the page builder's fieldset to stand, and no exception from a refused second fieldset
    expect(blockSets($registry)['uamsweb_block_kb_topics']['fields'] ?? null)->toBe([['import' => 'aether-page-builder::uamsweb_block_kb_topics']]);
});
it('lists the topics block after a sibling at order 59 and before one at 61', function (): void {
    // Give the registry siblings either side of the order the block asks for, named so a tie would sort the other way
    $registry = new BlockRegistry;
    $registry->registerBlock('zzz_before', 'x::zzz_before', ['display' => 'Zzz', 'order' => 59]);
    $registry->registerBlock('aaa_after', 'x::aaa_after', ['display' => 'Aaa', 'order' => 61]);

    app()->instance(BlockRegistry::class, $registry);

    // Run the registration against a page builder list that omits the block
    $directory = kbRemoveAfterTest(sys_get_temp_dir().'/kb-pb-'.uniqid());
    mkdir($directory);
    file_put_contents($directory.'/blocks.json', '{}');
    runTopicsBlockRegistration($directory);
    unlink($directory.'/blocks.json');
    rmdir($directory);

    // Expect the block between them, which only order 60 gives
    expect(array_keys(blockSets($registry)))->toBe(['zzz_before', 'uamsweb_block_kb_topics', 'aaa_after']);
});

it('queues the topics block registration for when every provider has booted', function (): void {
    // Count how often the registry is resolved
    $resolved = 0;
    app()->bind(function () use (&$resolved): BlockRegistry {
        $resolved++;

        return new BlockRegistry;
    });

    // Register the provider again; the application is booted, so the queued callback runs at once
    $provider = app()->getProvider(ServiceProvider::class);
    if (! $provider instanceof ServiceProvider) {
        throw new RuntimeException('The add-on provider is not registered.');
    }
    $provider->register();

    // Expect the callback to have resolved the registry
    expect($resolved)->toBeGreaterThan(0);
});

it('registers the knowledge base and article engagement computeds when it boots', function (): void {
    // Record the computeds registered while the provider boots
    $handles = new ArrayObject;
    Collection::shouldReceive('computed')->andReturnUsing(function (mixed $collection, string $handle) use ($handles): void {
        $handles[] = $handle;
    });

    // Boot the add-on's own wiring again
    $provider = app()->getProvider(ServiceProvider::class);
    if (! $provider instanceof ServiceProvider) {
        throw new RuntimeException('The add-on provider is not registered.');
    }
    $provider->bootAddon();

    // Expect one computed from each registrar
    expect($handles->getArrayCopy())->toContain('has_descendant_articles', 'view_count');
});

it('registers the query scopes under the handles the blueprints name', function (string $handle): void {
    // Expect Statamic to resolve the scope by its handle
    expect(Scope::find($handle))->not->toBeNull();
})->with([
    'knowledge_base_only',
    'knowledge_base_topic_only',
    'knowledge_base_article_children',
    'knowledge_base_subtree_articles',
    'valid_article_parent',
]);

it('registers the tags under the handles the templates use', function (string $handle): void {
    // Expect Statamic's tag registry to hold the tag
    expect(app('statamic.tags'))->toHaveKey($handle);
})->with([
    'mounted_knowledge_bases',
    'knowledge_base_mount_redirect',
]);

it('tags the supplier the publishing access gate asks', function (): void {
    $suppliers = iterator_to_array(app()->tagged(SuppliesEntryRestrictions::TAG), false);

    expect(array_any($suppliers, fn (mixed $supplier): bool => $supplier instanceof KnowledgeBaseEntryRestrictions))->toBeTrue();
});

it('finds the registry data the page builder ships', function (): void {
    $provider = app()->getProvider(ServiceProvider::class);
    $directory = new ReflectionProperty(ServiceProvider::class, 'pageBuilderRegistryDirectory')->getValue($provider);

    if (! is_string($directory)) {
        throw new RuntimeException('The provider holds no registry directory.');
    }

    expect(str_replace('\\', '/', $directory))->toEndWith('/aether-page-builder/resources/registry')
        ->and(is_dir($directory))->toBeTrue();
});
