<?php

declare(strict_types=1);

namespace UAMSWebAetherKnowledgeBase\Services\KnowledgeBase;

use Statamic\Entries\Entry;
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
        if (! $this->isRoot($root) || ! $this->isOn($root, 'restriction_enabled')) {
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
     * @return list<string> The restricted entry ids
     */
    public function restrictedEntryIds(): iterable
    {
        // Without an enabled knowledge base there is nothing to walk
        if (! $this->anyRestrictionEnabled()) {
            return [];
        }

        $ids = [];
        foreach ($this->entries() as $entry) {
            $id = $entry->id();

            if (is_string($id) && $this->restrictionFor($entry) instanceof Restriction) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * Whether any knowledge base, in any site, enables restriction.
     *
     * @return bool Whether one does
     */
    public function anyRestrictionEnabled(): bool
    {
        return array_any(
            $this->entries(),
            fn (Entry $entry): bool => $this->isRoot($entry) && $this->isOn($entry, 'restriction_enabled')
        );
    }

    /**
     * Every entry of the collection, in every site.
     *
     * @return list<Entry> The entries
     */
    public function entries(): array
    {
        $entries = [];

        // A query, so a site without the collection gets no entries rather than an exception
        /** @var Builder $query */
        $query = EntryFacade::query();
        $query->where('collection', self::COLLECTION);

        /** @var iterable<mixed> $found */
        $found = $query->get();

        foreach ($found as $entry) {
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

        $page = $entry->page();
        while ($page instanceof Page && ($page = $page->parent()) instanceof Page) {
            $parent = EntryFacade::find($page->id());

            if ($parent instanceof Entry) {
                $lineage[] = $parent;

                if ($this->isRoot($parent)) {
                    break;
                }
            }
        }

        return $lineage;
    }

    /**
     * Whether the entry is a knowledge base root.
     *
     * @param  Entry  $entry  The entry to check
     * @return bool Whether it is
     */
    private function isRoot(Entry $entry): bool
    {
        $blueprint = $entry->blueprint();

        return $blueprint instanceof Blueprint && $blueprint->handle() === self::ROOT_BLUEPRINT;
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
        $selected = fn (string $category, string $field): array => \in_array($category, $categories, true)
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
