Written against v0.3.0.

The add-on cannot wire four things without replacing the host's own bindings or build, so a host that installs it supplies them. [`docs/DECISIONS.md`](https://github.com/UAMS-Web/aether-knowledge-base/blob/main/docs/DECISIONS.md) records why each stays in the host.

| Piece | What the host does |
| --- | --- |
| Entry class | Builds each collection's entries as the class the `uams-web/aether-shared` `EntryClassRegistry` names, on every read path (the entry contract binding and the Stache store). The add-on registers `UAMSWebAetherKnowledgeBase\Entries\KnowledgeBaseEntry` for `knowledge_bases` there. |
| Sitemap inclusion | Defines the sitemap inclusion computed field for `knowledge_bases`, which reads the host's orphaned-ancestor resolver. |
| Control Panel strings | Provides `messages.knowledge_bases_collection_create_entry`. |
| Engagement script and styles | Compiles the article engagement script and styles in the host's front-end build. |

The add-on also requires `uams-web/aether-page-builder` (it registers a block with it, and its blueprints take the `article_with_sets` field from it), `uams-web/aether-shared` 0.3 or later (it registers its entry class on that add-on's registry, and its blueprints take the shared `uamsweb_common` and `uamsweb_common_block_footer_link` fields from it, so the site needs no copy of those fieldsets), and `uams-web/patches-statamic-cms` 1.4 or later in the host, which serves a collection's blueprints from an add-on.
