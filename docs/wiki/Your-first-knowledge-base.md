By the end of this page there is a knowledge base with one topic and one article, each saved through the Control Panel under the structure rules the add-on enforces.

It assumes the add-on is installed (see [Installation (README)](https://github.com/UAMS-Web/aether-knowledge-base#installation)) in a host application that has supplied what is listed in [What the host provides](What-the-host-provides.md), including the `knowledge_bases` collection.

## 1. Create the knowledge base

In the Control Panel, open the `knowledge_bases` collection and create an entry with the **Knowledge Base** blueprint. A knowledge base is always at the top of the collection tree: saving one with a parent is refused with `Knowledge Base entries must be top-level (no parent).`

Set the title, the excerpt under **Sharing Details**, which is required, and, under **Knowledge Base Settings**, the options the knowledge base page uses: the topics label, whether topic descriptions and images are shown, and whether the search bar is shown. **Number of Topics to Display** is how many topics the page lists before the rest: the others stay on the page behind a **Show All Topics Link Label** control, which opens them in place and works from the keyboard. Enter `-1` to list every topic with no control. A topic page has the same two settings for its subtopics, and the topics counted are the ones with an article below them. Leave **Enable Article Ratings** off for now; [Turning on article ratings](Turning-on-article-ratings.md) covers it.

## 2. Add a topic

Create an entry with the **Topic** blueprint as a child of the knowledge base. A topic's parent is a knowledge base or another topic, so topics can nest. Saving a topic with no parent is refused with `Topic entries must have a Knowledge Base or Topic parent.`

## 3. Add an article

Create an entry with the **Article** blueprint as a child of the topic. An article's parent has to be a topic, which its place in the collection tree sets. Saving one anywhere else is refused with `Article entries must have a Topic parent.`

## 4. View it

Visit the knowledge base's URL. The knowledge base page lists its topics, a topic page lists its subtopics and articles, and an article page shows its content. A knowledge base or topic with no published article the visitor may read is treated as empty and redirects to the site root, so publish the article before looking for the knowledge base.

**Note:** the views ship with the add-on and are served after the host's own views, so a host template of the same name replaces the add-on's.

## Go further

- [Mounting a knowledge base under a page](Mounting-a-knowledge-base-under-a-page.md): serve it beneath an existing page.
- [Reference](Reference.md): the blueprints and scopes the structure uses.
