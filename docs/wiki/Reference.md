Written against v0.1.3.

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
| `valid_article_parent` | entries with the `topic` blueprint (the article's parent field) | none |
| `knowledge_base_article_children` | `article` entries, and with `parent` set, the immediate children of that entry | `parent` |
| `knowledge_base_subtree_articles` | published articles inside one subtree, for the in-context search bar | `scope_root` (entry id) |

`knowledge_base_subtree_articles` returns nothing, never the whole index, when `scope_root` is blank.

## Tags

| Tag | Parameters | Returns |
| --- | --- | --- |
| `{{ mounted_knowledge_bases }}` | `under` (required, page id), `in` (site handle, defaults to the current site) | the non-empty knowledge base roots mounted directly under the page |
| `{{ knowledge_base_mount_redirect }}` | none | one `target` (the mounted URL) when the current URL is the old URL of a mounted knowledge base, otherwise nothing |

## Computed fields

On `knowledge_bases`: structural flags and counts, the settings a topic or article inherits from its ancestors (for example `article_rating_query`, restriction settings and labels), and the article engagement values `views`, `likes`, `dislikes` and `net`.

## Page builder block

`uamsweb_block_kb_topics` ("Knowledge Base Topics", group `interactive`) lists topics. The add-on registers it unless the installed page builder already registers a block of that handle.

## Engagement endpoints

Both are `POST`, exempt from CSRF verification, and limited by the `kb-engagement` limiter (60 requests per minute per client address).

| Route | Body | Responses |
| --- | --- | --- |
| `/!/kb/articles/{id}/view` (`kb.articles.view`) | none | the engagement snapshot; `404` when `id` is not a published article |
| `/!/kb/articles/{id}/react` (`kb.articles.react`) | `reaction`: `like` or `dislike` | the engagement snapshot; `404` unknown article; `403` ratings not enabled; `422` invalid reaction |

Counts are stored in the `article_engagement_counts` table, which the add-on's migration creates.
