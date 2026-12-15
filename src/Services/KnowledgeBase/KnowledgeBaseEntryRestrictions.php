<?php

declare(strict_types=1);

namespace UAMSWebAetherKnowledgeBase\Services\KnowledgeBase;

use Statamic\Entries\Entry;
use Statamic\Facades\Blink;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Fields\Blueprint;
use Statamic\Query\Builder;
use Statamic\Structures\Page;
use UAMSWeb\Aether\Publishing\Contracts\SuppliesEntryRestrictions;
use UAMSWeb\Aether\Publishing\Support\Entries\Restriction;

/**
 * Tells the publishing access gate who may read a knowledge base, topic or article,
 * from the "Restrict Access" fields of the entry and the entries above it.
 *
 * Nothing is restricted unless the entry's knowledge base enables restriction. The
 * entry's own restriction applies first, then the nearest topic's above it, then
 * the knowledge base's global one.
 */
final class KnowledgeBaseEntryRestrictions implements SuppliesEntryRestrictions
{
    /**
     * The collection whose entries this supplier restricts.
     */
    private const string COLLECTION = 'knowledge_bases';

    /**
     * The blueprint of a knowledge base root entry.
     */
    private const string ROOT_BLUEPRINT = 'knowledge_base';

    /**
     * The request-long memo of the restricted entry ids.
     */
    private const string IDS_MEMO = 'aether-knowledge-base.restricted-entry-ids';

    /**
     * The request-long memo of whether any knowledge base restricts.
     */
    private const string ENABLED_MEMO = 'aether-knowledge-base.restriction-enabled';

    /**
     * The restriction on an entry, or null when it is open to everyone.
     *
     * @param  Entry  $entry  The entry being read
     * @return Restriction|null Who may read it
     */
    public function restrictionFor(Entry $entry): ?Restriction
    {
        // Other collections are not this supplier's to restrict
        if ($entry->collectionHandle() !== self::COLLECTION) {
            return null;
        }

        // Restrictions apply only under a knowledge base that enables them
        $lineage = $this->lineage($entry);
        $root = $lineage[\count($lineage) - 1];
        // A localization placed outside its knowledge base in its own site's tree
        // keeps the restriction of the entry it localizes
        if (! $this->isRoot($root)) {
            $origin = $entry->origin();

            return $origin instanceof Entry ? $this->restrictionFor($origin) : null;
        }

        if (! $this->isOn($root, 'restriction_enabled')) {
            return null;
        }

        // Take the first restriction switched on, from the entry upward
        foreach ($lineage as $node) {
            if ($this->isOn($node, $this->isRoot($node) ? 'restriction_global_query' : 'restriction_query')) {
                return $this->restrictionOf($node);
            }
        }

        return null;
    }

    /**
     * The ids of every restricted entry, in every site.
     *
     * Every filtered listing asks, so the answer is worked out once a request.
     *
     * @return list<string> The restricted entry ids
     */
    public function restrictedEntryIds(): iterable
    {
        /** @var list<string> $ids */
        $ids = Blink::once(self::IDS_MEMO, fn (): array => $this->findRestrictedEntryIds());

        return $ids;
    }

    /**
     * Whether any knowledge base, in any site, enables restriction.
     *
     * @return bool Whether one does
     */
    public function anyRestrictionEnabled(): bool
    {
        return Blink::once(self::ENABLED_MEMO, fn (): bool => array_any(
            $this->entries(self::ROOT_BLUEPRINT),
            fn (Entry $root): bool => $this->isOn($root, 'restriction_enabled')
        )) === true;
    }

    /**
     * Forget what was worked out, after the collection changed.
     */
    public function forget(): void
    {
        Blink::forget(self::IDS_MEMO);
        Blink::forget(self::ENABLED_MEMO);
    }

    /**
     * Whether the entry is a knowledge base root.
     *
     * @param  Entry  $entry  The entry to check
     * @return bool Whether it is
     */
    public function isRoot(Entry $entry): bool
    {
        $blueprint = $entry->blueprint();

        // An entry always has a blueprint; the check narrows the untyped return
        // @pest-mutate-ignore: InstanceOfToTrue
        return $blueprint instanceof Blueprint && $blueprint->handle() === self::ROOT_BLUEPRINT;
    }

    /**
     * Work out the ids of every restricted entry.
     *
     * @return list<string> The restricted entry ids
     */
    private function findRestrictedEntryIds(): array
    {
        // Without an enabled knowledge base there is nothing to walk
        // Only saves time: with none enabled, every entry below is open anyway
        // @pest-mutate-ignore: RemoveEarlyReturn
        if (! $this->anyRestrictionEnabled()) {
            return [];
        }

        $ids = [];
        foreach ($this->entries() as $entry) {
            $id = $entry->id();

            // Some entry drivers number their entries; the file driver's ids are already
            // strings, so the cast changes nothing under test
            if (is_scalar($id) && $this->restrictionFor($entry) instanceof Restriction) {
                // @pest-mutate-ignore: RemoveStringCast
                $ids[] = (string) $id;
            }
        }

        return $ids;
    }

    /**
     * The entries of the collection, in every site.
     *
     * @param  string|null  $blueprint  Only the entries of this blueprint
     * @return list<Entry> The entries
     */
    private function entries(?string $blueprint = null): array
    {
        // A query, so a site without the collection gets no entries rather than an exception
        /** @var Builder $query */
        $query = EntryFacade::query();
        $query->where('collection', self::COLLECTION);

        if ($blueprint !== null) {
            $query->where('blueprint', $blueprint);
        }

        /** @var iterable<mixed> $found */
        $found = $query->get();

        $entries = [];
        foreach ($found as $entry) {
            // The query returns entries; the check narrows the untyped result
            // @pest-mutate-ignore: InstanceOfToTrue
            if ($entry instanceof Entry) {
                $entries[] = $entry;
            }
        }

        return $entries;
    }

    /**
     * The entry followed by the entries above it, ending at its knowledge base.
     *
     * @param  Entry  $entry  The entry to start from
     * @return non-empty-list<Entry> The entry and its ancestors, nearest first
     */
    private function lineage(Entry $entry): array
    {
        $lineage = [$entry];

        // A knowledge base root has nothing above it that restricts it
        if ($this->isRoot($entry)) {
            return $lineage;
        }

        // Walk up the tree; an entry with no page has nothing above it
        $page = $entry->page();
        $first = $page instanceof Page ? $page->parent() : null;
        for ($page = $first; $page instanceof Page; $page = $page->parent()) {
            $parent = EntryFacade::find($page->id());

            // A structure tree drops references to entries that do not exist, so the
            // check only narrows the untyped result
            // @pest-mutate-ignore: InstanceOfToTrue
            if ($parent instanceof Entry) {
                $lineage[] = $parent;

                // The nearest knowledge base governs, even one placed under another
                if ($this->isRoot($parent)) {
                    break;
                }
            }
        }

        return $lineage;
    }

    /**
     * Whether a yes-or-no field is on, falling back to the origin entry's value.
     *
     * @param  Entry  $entry  The entry holding the field
     * @param  string  $field  The field handle
     * @return bool Whether it is on
     */
    private function isOn(Entry $entry, string $field): bool
    {
        return filter_var($entry->value($field), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * The restriction an entry's fields describe.
     *
     * A list counts only when its category is selected, so a list left over from an
     * earlier choice admits nobody.
     *
     * @param  Entry  $entry  The entry whose restriction is switched on
     * @return Restriction Who may read what it covers
     */
    private function restrictionOf(Entry $entry): Restriction
    {
        $categories = $this->strings($entry->value('restriction_category'));
        $selected = fn (string $category, string $field): array => in_array($category, $categories, true)
            ? $this->strings($entry->value($field))
            : [];

        $message = $entry->value('restriction_message');

        return new Restriction(
            users: $selected('users', 'restriction_users'),
            roles: $selected('user_roles', 'restriction_user_roles'),
            groups: $selected('user_groups', 'restriction_user_groups'),
            message: is_string($message) ? $message : '',
        );
    }

    /**
     * A stored field value as a list of strings.
     *
     * @param  mixed  $value  One value, a list of them, or nothing
     * @return list<string> The non-empty strings
     */
    private function strings(mixed $value): array
    {
        $strings = [];

        foreach ((array) $value as $item) {
            if (is_scalar($item) && (string) $item !== '') {
                $strings[] = (string) $item;
            }
        }

        return $strings;
    }
}
