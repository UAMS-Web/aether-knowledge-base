A knowledge base lives in the `knowledge_bases` collection, so by default it answers at a collection URL such as `/pediatric-radiology-resources`. Mounting serves it beneath a page in the `pages` structure instead.

## Steps

1. Open the knowledge base entry in the Control Panel.
2. In the sidebar, under **Mount Point**, set **Mount Under Page** (the `mount_parent` field) to the page it should sit under. Leave it empty to keep the default URL.
3. Save. The knowledge base, its topics and its articles now resolve at the page's URL followed by the knowledge base's slug. This needs the collection's route to start with `{mount_prefix}`; see [What the host provides](What-the-host-provides.md).
4. To list the mounted knowledge base in the page's subpage navigation, call the `{{ mounted_knowledge_bases under="<page id>" }}` tag from the template that builds that navigation.
5. To keep the old URLs working, add `{{ partial:errors/knowledge_base_mount_redirect }}` to the host's 404 template. This partial of the add-on's permanently redirects the old URL of a mounted knowledge base, or of one of its topics or articles, and renders nothing for any other URL. To write the redirect yourself, use the `{{ knowledge_base_mount_redirect }}` tag and its `target`.

## What the add-on keeps in step

Renaming, moving or deleting the mount-parent page changes the URL the knowledge base resolves at. A listener on `pages` entry and structure changes refreshes the stored URIs of mounted knowledge bases, so the change needs no second edit.

An empty knowledge base (no published article beneath it) is left out of `mounted_knowledge_bases`, matching the redirect of its own page to the site root.

## Reference

- [Reference](Reference.md): the `mounted_knowledge_bases` and `knowledge_base_mount_redirect` tags.
