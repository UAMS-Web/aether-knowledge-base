The add-on cannot wire four things without replacing the host's own bindings or build, so a host that installs it supplies them. [`docs/DECISIONS.md`](https://github.com/UAMS-Web/aether-knowledge-base/blob/main/docs/DECISIONS.md) records why each stays in the host.

| Piece | What the host does |
| --- | --- |
| Entry class | Builds each collection's entries as the class the `uams-web/aether-shared` `EntryClassRegistry` names, on every read path (the entry contract binding and the Stache store). The add-on registers `UAMSWebAetherKnowledgeBase\Entries\KnowledgeBaseEntry` for `knowledge_bases` there. |
| Sitemap inclusion | Defines the sitemap inclusion computed field for `knowledge_bases`, which reads the host's orphaned-ancestor resolver. |
| Control Panel strings | Provides `messages.knowledge_bases_collection_create_entry`. |
| Engagement script and styles | Compiles the article engagement script and styles in the host's front-end build. See [The rating buttons](#the-rating-buttons). |

The add-on's blueprints and views also read these from the host:

- the `knowledge_bases` (with a tree) and `knowledge_base_tags` collections, and `pages` for mounting. Mounting works only when the route of `knowledge_bases` starts with `{mount_prefix}`, as `{mount_prefix}{parent_uri}/{slug}` does;
- a `files` asset container, for an article's attachments;
- the fieldsets `uamsweb_header_selector_basic`, `uamsweb_header_graphic`, `uamsweb_entry_meta`, `uamsweb_post_cover_image`, `uamsweb_post_creator_text` and `uamsweb_entry_site_navigation`;
- a `/search` page that passes the `kb_scope` query value to the `knowledge_base_subtree_articles` scope as `scope_root`, for the search bar.

The add-on also requires `uams-web/aether-page-builder` 0.1 or later (it registers a block with it, and its blueprints take the `article_with_sets` field from it), `uams-web/aether-publishing` 0.5.1 or later (its access gate enforces restricted content), `uams-web/aether-seo` 0.4.1 or later (its blueprints import the `uamsweb_entry_sitemap` fieldset), `uams-web/aether-shared` 0.15 or later (it registers its entry class on that add-on's registry, and its blueprints and block take the shared `uamsweb_common`, `uamsweb_common_status` and `uamsweb_common_block_footer_link` fields from it, so the site needs no copy of those fieldsets), and `uams-web/patches-statamic-cms` 1.4 or later in the host, which serves a collection's blueprints from an add-on.

## The rating buttons

Each rating on an article ("Like This Article", "Dislike This Article") is a `<button type="button">`. The host's script and styles find it by its attributes, never by its element:

| Selector | What it is |
| --- | --- |
| `[data-kb-reaction][data-reaction]` | A rating. `data-reaction` is `like` or `dislike`, and `data-article-id` is the article's id. The script sets `aria-pressed` to `true` on the visitor's own rating. |
| `[data-reaction-count]`, `[data-reaction-label]` | The count and its word ("2 Likes"), inside a live region. The script changes their text only when the count changes, so a screen reader announces a new count and nothing else. |

A script that looks for `a[data-kb-reaction]` finds no rating, and a click then records nothing. The host's styles give the button the look of a link, because the add-on ships no styles.
