# Decision log

The canonical record of **why** this repository is the way it is: the reasoning and the **rejected alternatives** behind decisions that have closed. It is the guard against silently relitigating a settled decision.

**Consult it before acting.** Before proposing a change, reopening a question, or picking an approach, check here first: the path under consideration may already be a decided-and-recorded one, or an explicitly rejected one. If it is, follow the record (or make the case to revisit it); do not quietly re-decide.

**When a seam closes, record the verdict in both places.** Capture the *what*, *why* and rejected alternatives **here** (the cross-ticket index) **and** in the GitHub issue's `## Decision` section (the per-ticket record), keeping the two in sync. This file does not replace the issue tracker, which stays the system of record for a single ticket's status.

See the [`design-decision-forks`](../.claude/rules/design-decision-forks.md) rule for how a fork is surfaced and driven to resolution before its verdict lands here.

## How to add an entry

Oldest first, one entry per closed decision, so **a new entry is appended to the end of the file**. Keep it terse; the issue carries the depth. Each entry is preceded by exactly one blank line, which `scripts/check-decision-log-order.mjs` enforces along with the date order. The file is marked `merge=union` in `.gitattributes`, so two branches that each append an entry merge without a conflict.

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
