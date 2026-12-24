# Decision log

The canonical record of **why** this repository is the way it is: the reasoning and the **rejected alternatives** behind decisions that have closed. It is the guard against silently reopening a settled decision.

**Consult it before acting.** Before proposing a change, reopening a question, or picking an approach, check here first: the path under consideration may already be a decided-and-recorded one, or an explicitly rejected one. If it is, follow the record (or make the case to revisit it); do not quietly re-decide.

**When a seam closes, record the verdict in both places.** Capture the *what*, *why* and rejected alternatives **here** (the cross-ticket index) **and** in the GitHub issue's `## Decision` section (the per-ticket record), keeping the two in sync. This file does not replace the issue tracker, which stays the system of record for a single ticket's status.

See the [`design-decision-forks`](../.claude/rules/design-decision-forks.md) rule for how a fork is surfaced and driven to resolution before its verdict lands here.

## How to add an entry

Oldest first, one entry per closed decision, so **a new entry is appended to the end of the file**. Keep it terse; the issue carries the depth. Each entry is preceded by exactly one blank line, which `.claude/skills/decision-log/scripts/check-decision-log-order.mjs` enforces along with the date order. The file is marked `merge=union` in `.gitattributes`, so two branches that each append an entry merge without a conflict.

```markdown
## YYYY-MM-DD: <short decision title> (<#issue or area>)

**Decision.** <what was decided, in a sentence or two>

**Why.** <the reasoning that settled it>

**Rejected.** <the alternatives considered, and why each lost>

**Companion.** <link to the GitHub issue holding the full reasoning>
```

---

## 2026-11-28: Knowledge bases and their tags are their own add-on (repository setup)

**Decision.** This repository, `UAMS-Web/aether-knowledge-base` (package `uams-web/aether-knowledge-base`, namespace `UAMSWebAetherKnowledgeBase`), holds `knowledge_bases` and `knowledge_base_tags`, which `UAMS-Web/uams-statamic#1608` marks as shared. It started from `UAMS-Web/statamic-addon-template@2b72202`, carries no synced files until the first sync, and is MIT licensed (`LICENSE`, `"license": "MIT"`) as the other add-ons are, ahead of the general decision from UAMS legal in `UAMS-Web/uams-statamic#261`, on the operator's approval of 2026-11-28.

**Why.** `UAMS-Web/uams-statamic#1608` classifies both as shared, belonging to none of the other Aether add-ons it lists. A shared content model belongs in an add-on the sites install, not in one site's code.

**Rejected.** Leaving them in the site, which the decision on `UAMS-Web/uams-statamic#1608` moves out. No other placement is recorded there.

**Companion.** `UAMS-Web/uams-statamic#1608`, `UAMS-Web/aether-knowledge-base#1`.

## 2026-11-28: What moves with the knowledge base collections, and what the host keeps (UAMS-Web/aether-knowledge-base#5)

**Decision.** The add-on takes the blueprints, views, topics block fieldset, query scopes, tags, listeners, computed field registrars, engagement endpoints, rate limiter and migration of `knowledge_bases` and `knowledge_base_tags`, read from `UAMS-Web/uams-statamic@0ebb46c`, every handle and route unchanged. Four things stay in the host: the binding that builds `knowledge_bases` entries as `KnowledgeBaseEntry` (the entry contract and the Stache store, which also build `people` entries), the `knowledge_bases` sitemap inclusion computed (it reads the host's orphaned-ancestor resolver), the Control Panel strings, and the engagement script and styles. The add-on registers `uamsweb_block_kb_topics` with the page builder under its own fieldset, and leaves the registration to the page builder when its registry holds the handle or its shipped `blocks.json` names it.

**Why.** Each item that stays reads a host class (`CollectionExtensions`, `CollectionEntriesStore`, `OrphanedAncestorResolver`) that other collections share, so moving it needs a contract between the add-on and the host that no ticket has set. The subtree article query carries its own small walk of a structure's descendants instead of the host's `ContentDescendantIds`, which eight other host classes use. The page builder v0.1.0 registers the block under `aether-page-builder::uamsweb_block_kb_topics` and its registry refuses a second fieldset for a handle, and the page builder fills its registry in its own boot, which can run after this add-on's. The registry alone cannot say whether the page builder will register the block, so the add-on also reads the page builder's shipped `blocks.json`. A host run of the first version, which read only the registry, failed at boot with the registry's refusal.

**Rejected.** Binding `KnowledgeBaseEntry` from the add-on, which would replace the host's binding for every collection. Moving `ContentDescendantIds` or the orphaned-ancestor resolver here, which are not knowledge base code. Registering the block unconditionally, or only when the registry is free, which throws at boot against page builder v0.1.0 when this add-on boots first. Waiting for a page builder release that drops the block, which leaves this add-on unable to ship.

**Companion.** `UAMS-Web/uams-statamic#1608`, `UAMS-Web/aether-knowledge-base#5`.

## 2026-11-29: The chain's mutation job runs as advisory until a file's coverage reaches 100% (UAMS-Web/aether-knowledge-base#10)

**Decision.** `.github/workflows/ci.yml` passes `mutate: true` and `mutate-advisory: true`. The chain mutates the PHP files under `src` that a pull request or push changes and reports the result as a warning, not a failure. A file moves to gating as its coverage rises.

**Why.** `src/` holds the knowledge base code, and a local `composer mutate` over it scored 55.00% (1051 mutants: 576 tested, 365 uncovered, 108 untested, 2 timeouts). The chain runs `--min=100` over each changed file, so a gating job would fail any pull request that touches a file below 100%. Advisory keeps the signal on every such change without that backlog blocking merges, and the repository is public, so the runner time is not billed.

**Rejected.** Keeping `mutate: false`, which gives no mutation signal for code that has tests to mutate and leaves the annotation audit off. Gating now (`mutate: true` alone), which needs about 470 non-killed mutants brought to a kill or an annotation before the next change to most files can merge.

**Companion.** `UAMS-Web/aether-knowledge-base#10`.

## 2026-12-03: The add-on registers its entry class on aether-shared's registry (UAMS-Web/uams-statamic#1653)

**Decision.** The provider registers `KnowledgeBaseEntry` for `knowledge_bases` on `uams-web/aether-shared`'s `EntryClassRegistry` while it registers, and the add-on requires `uams-web/aether-shared` 0.3 or later, the first release carrying the registry. The host still builds entries on every read path, now as the class the registry names, so the entry-class item of the 2026-11-28 entry stays in the host only as that binding.

**Why.** The host chose a registry in `aether-shared`, which every add-on can require, over its own registry in `App\Support`, which no add-on can (UAMS-Web/uams-statamic#1669). Registering here removes the host's registration on the add-on's behalf.

**Rejected.** Statamic's per-collection `entry_class`, ruled out on UAMS-Web/uams-statamic#1669: a class set in memory is lost on the next collection lookup, and `Entry::collection()` drops the initial path when it swaps an entry.

**Companion.** `UAMS-Web/uams-statamic#1653`, `UAMS-Web/aether-people#238`.

## 2026-12-14: The `statamic/cms` floor is `^6.43.2` (UAMS-Web/aether-knowledge-base#102)

**Decision.** `composer.json` requires `statamic/cms` `^6.43.2`. The repository owner set the same floor for every repository.

**Why.** `uams-web/patches-statamic-cms` pins an exact 6.43 release and the version in use is on the 6.43 or later line, so the older releases the former constraint allowed were not tested.

**Rejected.** Keeping `^6.35`, which states support for releases that no test runs.

**Companion.** `UAMS-Web/aether-knowledge-base#102`.

## 2026-12-14: Knowledge base restrictions are supplied to the publishing access gate (UAMS-Web/aether-knowledge-base#94)

**Decision.** The add-on requires `uams-web/aether-publishing` `^0.4` and tags a supplier of `SuppliesEntryRestrictions`. It decides who may read an entry from the "Restrict Access" fields; the gate does the refusing.

**Why.** The repository owner ruled that enforcement lives in `aether-publishing` only. A required dependency means a site cannot install this add-on and serve restricted articles to everyone for want of the gate.

**Rejected.** An optional dependency, under which the restriction fields would do nothing and say nothing on a site without the gate. A gate of this add-on's own, which would be a second set of access rules.

**Companion.** `UAMS-Web/uams-statamic#2056`.

## 2026-12-24: Require a full mutation score (UAMS-Web/aether-knowledge-base#10)

**Decision.** End the warning period from November 29. Use the shared workflow's default requirement of 100% for changed source files and full runs.

**Why.** The [December 21 run](https://github.com/UAMS-Web/aether-knowledge-base/actions/runs/50744235896/job/156586884802) and the [December 24 run](https://github.com/UAMS-Web/aether-knowledge-base/actions/runs/51668849587/job/159716615278) each caught 1,135 of 1,135 mutations across 28 files. The second run used the updated dependency lock.

**Rejected.** Keeping warnings would allow a regression. A list of individually enforced files would duplicate the full source selection.
