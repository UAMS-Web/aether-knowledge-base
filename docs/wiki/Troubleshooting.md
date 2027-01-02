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

**Fix:** create or move the entry under a parent of the right blueprint. The same rules apply when the collection tree is saved, with messages that name the entry, such as `Article entry '<title>' must be the child of a Topic entry.`

## A rating request answers 403

A visitor uses the rating buttons on a page loaded before ratings were turned off, or on a host template that always shows them. Nothing happens, and the browser shows a `403` from `/!/kb/articles/{id}/react` with `Ratings are not enabled for this article.`

**Cause:** the knowledge base has **Enable Article Ratings** off.

**Fix:** turn it on, as in [Turning on article ratings](Turning-on-article-ratings.md).

## A knowledge base redirects to the site root

Visiting a knowledge base sends the visitor to the site root.

**Cause:** a knowledge base with no published article beneath it that the visitor may read is treated as empty. A topic is treated the same way.

**Fix:** publish at least one article under one of its topics.

## An old knowledge base URL answers 404 after mounting

After a knowledge base is mounted, its former collection URL answers `404`.

**Cause:** a mounted knowledge base no longer answers at its original URL, and the host's 404 template does not redirect it.

**Fix:** add the redirect to the 404 template, as in [Mounting a knowledge base under a page](Mounting-a-knowledge-base-under-a-page.md).

## Fixed

Problems fixed in a release stay here, with the release that fixed them.

### The Knowledge Base Topics block ignores its knowledge base or a setting

The block listed the topics and articles of every knowledge base, and **Show Only Top-Level Topics**, the number entered for dynamic topics and the switches for descriptions, article counts and article lists changed nothing.

**Fixed in v0.5.2:** the block lists the chosen knowledge base only and each setting works. The number field for dynamic topics is labeled **Number of Articles in Each Box**, and **Show Only Top-Level Topics** is offered for **All Topics** only. A block with **Show Topic Descriptions** on, which is its default, now prints each topic's excerpt.

### A typed character shows as something else

An ampersand, a quotation mark or an angle bracket typed in a topic or article title, an excerpt or a label was read as markup.

**Fixed in v0.5.1:** these fields print as typed. An HTML tag typed in one of them on purpose now shows as text.

### The Knowledge Base Topics block does not show

The block printed nothing when its link to the knowledge base page was off.

**Fixed in v0.4.3:** the block shows with the link on or off.

### Topics and articles ignore a setting's default

On a site with no copy of its own of the `knowledge_base` blueprint, a setting left at its default did not reach the topics and articles.

**Fixed in v0.1.3:** the default comes from the add-on's blueprint.
