<?php

declare(strict_types=1);

namespace UAMSWebAetherKnowledgeBase\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use UAMSWebAetherKnowledgeBase\Services\KnowledgeBase\ArticleEngagementService;

/**
 * Sideband engagement tally for a single knowledge base article, keyed by the
 * article's entry id (UAMS-Web/uams-statamic-archive#286 ratings, UAMS-Web/uams-statamic-archive#287 views).
 *
 * One row per article entry id. The counters are mutated atomically by
 * {@see ArticleEngagementService} and surfaced through
 * the `article` blueprint's computed fields, never written onto the entry YAML.
 *
 * @property string $entry_id The knowledge_bases article entry id this row tallies
 * @property int $views Accumulated view count
 * @property int $likes Accumulated like count
 * @property int $dislikes Accumulated dislike count
 */
#[Fillable([
    // PCOV attributes no executed line to an attribute argument, so this reads as uncovered; removing it fails
    // `ArticleEngagementCountMutationTest`, which asserts the mass assignment sets this column
    // @pest-mutate-ignore: RemoveArrayItem
    'entry_id',
    // PCOV attributes no executed line to an attribute argument, so this reads as uncovered; removing it fails
    // `ArticleEngagementCountMutationTest`, which asserts the mass assignment sets this column
    // @pest-mutate-ignore: RemoveArrayItem
    'views',
    // PCOV attributes no executed line to an attribute argument, so this reads as uncovered; removing it fails
    // `ArticleEngagementCountMutationTest`, which asserts the mass assignment sets this column
    // @pest-mutate-ignore: RemoveArrayItem
    'likes',
    // PCOV attributes no executed line to an attribute argument, so this reads as uncovered; removing it fails
    // `ArticleEngagementCountMutationTest`, which asserts the mass assignment sets this column
    // @pest-mutate-ignore: RemoveArrayItem
    'dislikes',
])]
class ArticleEngagementCount extends Model
{
    /**
     * Attribute casts: the counters are always integers.
     *
     * @return array<string, string>
     */
    #[\Override]
    protected function casts(): array
    {
        return [
            'views' => 'integer',
            'likes' => 'integer',
            'dislikes' => 'integer',
        ];
    }
}
