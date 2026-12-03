Written against v0.1.3.

Article ratings let a visitor like or dislike an article, and the add-on counts views and reactions in its own table. They are off for a knowledge base until an editor turns them on.

## Steps

1. Open the knowledge base entry in the Control Panel.
2. Turn on **Enable Article Ratings** (`article_rating_query`) and save. Its topics and articles inherit the setting.
3. On a topic, choose what its article list shows: the rating (`topic_article_rating_query`) and the view count each have a switch, and the like and dislike counts have switches that appear once the list's rating is on.
4. Make sure the host's front-end build includes the engagement script, which posts to the endpoints below. The script and its styles stay in the host (see [What the host provides](What-the-host-provides.md)).

## How a visit is counted

The article page posts once on load to `/!/kb/articles/{id}/view`, and a rating posts to `/!/kb/articles/{id}/react`. Counting happens in a request rather than in the render, so the totals survive a statically cached page. A view counts at most once per session, a detected crawler is never counted, and a repeat of the same reaction toggles it off.

## Reference

- [Reference](Reference.md): the endpoints, their responses and the article computed fields.
