<?php

declare(strict_types=1);

namespace UAMSWebAetherKnowledgeBase;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Statamic\Facades\Blueprint;
use Statamic\Providers\AddonServiceProvider;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;
use UAMSWebAetherKnowledgeBase\Services\ComputedFields\Registration\ArticleEngagementComputedsRegistrar;
use UAMSWebAetherKnowledgeBase\Services\ComputedFields\Registration\KnowledgeBaseCollectionComputedsRegistrar;
use UAMSWebAetherKnowledgeBase\Services\KnowledgeBase\KnowledgeBaseMountUriRefresher;

/**
 * Service provider for the add-on.
 *
 * The host application discovers it through `extra.laravel.providers` in
 * `composer.json`. Statamic finds the tags (`src/Tags`), the query scopes (`src/Scopes`)
 * and the event listeners (`src/Listeners`) by their folders, and the fieldsets in
 * `resources/fieldsets`, so none is listed here. The routes are in `routes/web.php`.
 *
 * Wiring that needs the host application stays in the host: which entry class the
 * `knowledge_bases` collection is built as, the `knowledge_bases` sitemap inclusion
 * computed, and the Control Panel strings. `docs/DECISIONS.md` records the split.
 */
class ServiceProvider extends AddonServiceProvider
{
    /**
     * The collections whose blueprints this add-on serves, each as the collection's own.
     *
     * Each name is a directory of blueprints under `resources/collection-blueprints`
     * and the handle of the collection that reads them.
     */
    public const array COLLECTION_BLUEPRINT_DIRECTORIES = ['knowledge_bases', 'knowledge_base_tags'];

    /**
     * The handle of the block the add-on registers with the page builder.
     */
    public const string TOPICS_BLOCK = 'uamsweb_block_kb_topics';

    /**
     * The Vite build of the Control Panel assets. `input` and `publicDirectory`
     * must match `vite.config.js`; the built files are committed under
     * `resources/dist`.
     *
     * @var array{input: list<string>, publicDirectory: string}
     */
    // A property default holds no executable line, so coverage reports each item as uncovered
    // although tests/Unit/ViteBuildTest.php pins the whole array against vite.config.js.
    // @pest-mutate-ignore: RemoveArrayItem
    protected $vite = [
        'input' => [
            'resources/js/cp.js',
            'resources/css/cp.css',
        ],
        'publicDirectory' => 'resources/dist',
    ];

    /**
     * Share the mounted-knowledge-base URI refresher, and queue the block registration.
     *
     * The refresher is shared so its per-request re-entrancy guard spans every listener
     * invocation and the entry save hook. The block is registered once every provider has
     * booted, so a page builder release that still registers it under its own fieldset is
     * read first and wins (see {@see self::registerTopicsBlock()}).
     */
    #[\Override]
    public function register(): void
    {
        parent::register();

        // Share a single mounted-knowledge-base URI refresher across the request
        $this->app->singleton(KnowledgeBaseMountUriRefresher::class);

        // Register the block after the page builder has filled its registry
        $this->app->booted(fn () => $this->registerTopicsBlock());
    }

    /**
     * Boot the add-on once Statamic has booted.
     */
    public function bootAddon(): void
    {
        // Serve the blueprints as the collections' own, with their handles unchanged
        foreach (self::COLLECTION_BLUEPRINT_DIRECTORIES as $collection) {
            Blueprint::addNamespace("collections.{$collection}", self::collectionBlueprintPath($collection));
        }

        // Serve the knowledge base templates, partials and block views after the host's views, so a host copy wins
        View::addLocation(__DIR__.'/../resources/views');

        // Create the article engagement counts table when it is missing
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        // Bound the public engagement endpoints per client address, on top of the per-session repeat guard
        RateLimiter::for(
            'kb-engagement',
            fn (Request $request) => Limit::perMinute(60)->by($request->ip() ?: 'unknown')
        );

        // Register the knowledge_bases structural and ancestor-inherited computeds, then the article engagement computeds
        $this->app->make(KnowledgeBaseCollectionComputedsRegistrar::class)->register();
        $this->app->make(ArticleEngagementComputedsRegistrar::class)->register();
    }

    /**
     * The directory holding a collection's blueprints.
     *
     * @param  string  $collection  The collection handle.
     */
    public static function collectionBlueprintPath(string $collection): string
    {
        return \dirname(__DIR__)."/resources/collection-blueprints/{$collection}";
    }

    /**
     * Register the knowledge base topics block with the page builder.
     *
     * A page builder release that still ships the block registers it under its own copy of
     * the fieldset, and the registry refuses a second fieldset for a handle, so the block
     * is left alone then. Both copies define the same fields.
     */
    private function registerTopicsBlock(): void
    {
        // Leave the block to the page builder release that already registers it
        $registry = $this->app->make(BlockRegistry::class);
        if (in_array(self::TOPICS_BLOCK, $registry->handles(BlockRegistry::BLOCK), true)) {
            return;
        }

        // Register the block under this add-on's fieldset, with the picker entry the site shows today
        $registry->registerBlock(self::TOPICS_BLOCK, 'aether-knowledge-base::'.self::TOPICS_BLOCK, [
            'display' => 'Knowledge Base Topics',
            'instructions' => 'List of knowledge base topics',
            'icon' => 'hierarchy-vertical-nav-flow',
            'group' => 'interactive',
            'order' => 60,
        ]);
    }
}
