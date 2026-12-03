Written against v0.2.0.

One entry per symptom, as it is met: the message or behavior, its cause, and the fix.

- [Saving an entry is refused with a parent message](#saving-an-entry-is-refused-with-a-parent-message)
- [A rating request answers 403](#a-rating-request-answers-403)
- [A knowledge base redirects to the site root](#a-knowledge-base-redirects-to-the-site-root)
- [An old knowledge base URL answers 404 after mounting](#an-old-knowledge-base-url-answers-404-after-mounting)
- [Fixed](#fixed)

## Saving an entry is refused with a parent message

The Control Panel refuses the save with one of:

```text
Knowledge Base entries must be top-level (no parent).
Topic entries must have a Knowledge Base or Topic parent.
The parent of Topic entries must be a Knowledge Base or Topic.
Article entries must have a Topic parent.
```

**Cause:** the entry sits at a place the structure does not allow. A knowledge base is at the top, a topic is under a knowledge base or topic, and an article is under a topic.

**Fix:** create or move the entry under a parent of the right blueprint. The same rules apply when the collection tree is saved.

## A rating request answers 403

The article's rating buttons do nothing, and the browser shows a `403` from `/!/kb/articles/{id}/react` with `Ratings are not enabled for this article.`

**Cause:** the knowledge base has **Enable Article Ratings** off.

**Fix:** turn it on, as in [Turning on article ratings](Turning-on-article-ratings.md).

## A knowledge base redirects to the site root

Visiting a knowledge base sends the visitor to the site root.

**Cause:** a knowledge base with no published article beneath it is treated as empty.

**Fix:** publish at least one article under one of its topics.

## An old knowledge base URL answers 404 after mounting

After a knowledge base is mounted, its former collection URL answers `404`.

**Cause:** a mounted knowledge base no longer answers at its original URL, and the host's 404 template does not call `knowledge_base_mount_redirect`.

**Fix:** add the tag to the 404 template, as in [Mounting a knowledge base under a page](Mounting-a-knowledge-base-under-a-page.md).

## Fixed

Problems fixed in a release stay here, with the release that fixed them. None yet.
