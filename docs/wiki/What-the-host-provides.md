Written against v0.1.1.

The add-on cannot wire four things without replacing the host's own bindings or build, so a host that installs it supplies them. [`docs/DECISIONS.md`](https://github.com/UAMS-Web/aether-knowledge-base/blob/main/docs/DECISIONS.md) records why each stays in the host.

| Piece | What the host does |
| --- | --- |
| Entry class | Builds `knowledge_bases` entries as `UAMSWebAetherKnowledgeBase\Entries\KnowledgeBaseEntry`, on every read path (the entry contract binding and the Stache store). |
| Sitemap inclusion | Defines the sitemap inclusion computed field for `knowledge_bases`, which reads the host's orphaned-ancestor resolver. |
| Control Panel strings | Provides `messages.knowledge_bases_collection_create_entry`. |
| Engagement script and styles | Compiles the article engagement script and styles in the host's front-end build. |

The add-on also requires `uams-web/aether-page-builder` (it registers a block with it) and `uams-web/patches-statamic-cms` 1.4 or later in the host, which serves a collection's blueprints from an add-on.
