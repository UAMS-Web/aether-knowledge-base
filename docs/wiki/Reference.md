The parts of the add-on a host or an editor can address by name. The add-on publishes a configuration file (`php artisan vendor:publish --tag=aether-knowledge-base-config`) but defines no setting in it yet.

## Blueprints

Served under each collection's own handle, so a host's collection finds them without a copy.

| Collection | Blueprints |
| --- | --- |
| `knowledge_bases` | `knowledge_base`, `topic`, `article` |
| `knowledge_base_tags` | `knowledge_base_tag` |

The structure is fixed: a knowledge base has no parent, a topic's parent is a knowledge base or a topic, and an article's parent is a topic. Both entry saves and collection tree saves in the Control Panel are checked.

## Query scopes

| Scope | Restricts to | Parameter |
| --- | --- | --- |
| `knowledge_base_only` | `knowledge_bases` entries with the `knowledge_base` blueprint | none |
| `knowledge_base_topic_only` | `knowledge_bases` entries with the `topic` blueprint | none |
| `valid_article_parent` | entries with the `topic` blueprint (the article's **Secondary Topic(s)** field uses it) | none |
| `knowledge_base_article_children` | `article` entries, and with `parent` set, the immediate children of that entry | `parent` |
| `knowledge_base_subtree_articles` | published articles inside one subtree, for the in-context search bar | `scope_root` (entry id) |

`knowledge_base_subtree_articles` returns nothing, never the whole index, when `scope_root` is blank.

## Tags

| Tag | Parameters | Returns |
| --- | --- | --- |
| `{{ mounted_knowledge_bases }}` | `under` (required, page id), `in` (site handle, defaults to the current site) | the non-empty knowledge base roots mounted directly under the page |
| `{{ knowledge_base_mount_redirect }}` | none | one `target` (the mounted URL) when the current URL is the old URL of a mounted knowledge base, or of one of its topics or articles, otherwise nothing |

## Computed fields

On `knowledge_bases`: structural flags and counts, the settings a topic or article inherits from its ancestors (for example `article_rating_query`, restriction settings and labels), and the article engagement values `view_count`, `like_count`, `dislike_count` and `like_count_net` (likes minus dislikes).

## Page builder block

`uamsweb_block_kb_topics` ("Knowledge Base Topics", group `interactive`) lists the topics or articles of the chosen knowledge base. The add-on registers it unless the installed page builder already registers a block of that handle.

## Engagement endpoints

Both are `POST`, exempt from CSRF verification, and limited by the `kb-engagement` limiter (60 requests per minute per client address).

| Route | Body | Responses |
| --- | --- | --- |
| `/!/kb/articles/{id}/view` (`kb.articles.view`) | none | the engagement snapshot; `404` when `id` is not a published article the visitor may read |
| `/!/kb/articles/{id}/react` (`kb.articles.react`) | `reaction`: `like` or `dislike` | the engagement snapshot; `404` unknown article or one the visitor may not read; `403` ratings not enabled; `422` invalid reaction |

The engagement snapshot holds `views`, `likes`, `dislikes`, `net` and the visitor's own `reaction`. Counts are stored in the `article_engagement_counts` table, which the add-on's migration creates.

## Restricted content

Restriction is set in the **Restrict Access** fields and enforced by the access gate in `uams-web/aether-publishing`, which refuses the page to a visitor who may not read it.

- Nothing is restricted unless the knowledge base has **Enable Content Restriction for This Knowledge Base** on.
- **Apply Global Content Restriction for This Knowledge Base** on the knowledge base covers the knowledge base and everything under it.
- A restriction on a topic covers that topic, its subtopics and their articles.
- Where an entry has its own restriction, that one applies in place of the one above it.
- A visitor is admitted by any of the selected users, roles or groups. A restriction with none selected admits only those the gate lets through anyway, such as publishers.

The add-on's topic lists, topic boxes, article lists, related articles and the search inside a knowledge base leave out what the visitor cannot read. A host that keeps its own copy of one of these views, or lists knowledge base entries elsewhere, has to filter them itself: `query_scope="hide_unreadable_entries"` on a listing or search, or `{{ can_view_entry :id="id" }}` for one entry. The site-wide search page, the sitemap, feeds and the REST and GraphQL APIs belong to the host and are not filtered by this add-on.

The `mounted_knowledge_bases` tag leaves out a knowledge base the visitor cannot read. A topic card's article and subtopic counts, and the `has_descendant_articles` and `has_displayable_subtopics` values, leave out entries the visitor cannot read, so a topic whose articles are all restricted is not listed and, opened directly, is treated as empty.

While any knowledge base has restriction on, saving any `knowledge_bases` entry or the collection's tree clears the whole static cache, because any page can list an entry. Saving a knowledge base itself always clears it, so that turning restriction off takes effect. The gate keeps a page that offers a restricted entry to an allowed visitor out of that cache.
