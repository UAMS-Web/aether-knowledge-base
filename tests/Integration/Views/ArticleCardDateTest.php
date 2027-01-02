<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Statamic\Facades\Antlers;
use Statamic\Modifiers\Modifier;

/**
 * Which date an article card prints (UAMS-Web/aether-knowledge-base#192).
 *
 * The card follows the article page: "Updated on" when the save time differs from
 * the publish time or there is no publish time, and "Published on" when the two are
 * equal or there is no save time.
 *
 * @command php artisan test --compact tests/Integration/Views/ArticleCardDateTest.php
 */

/**
 * The host's `ap_style_date` modifier, as far as these cases need it.
 */
class KbCardApStyleDate extends Modifier
{
    /** @var string */
    protected static $handle = 'ap_style_date';

    public function index(string|DateTimeInterface $value): string
    {
        return Carbon::parse($value)->format('M. j, Y');
    }
}

// Stand in for the host's card partials and its `ap_style_date` modifier
beforeEach(function (): void {
    $this->directory = kbRemoveAfterTest(sys_get_temp_dir().'/kb-card-views-'.uniqid('', true));
    $components = $this->directory.'/page_builder/components';
    File::ensureDirectoryExists($components);

    foreach (['card_item', 'card_body', 'card_footer'] as $partial) {
        File::put($components."/_{$partial}.antlers.html", '{{ slot }}');
    }

    File::put($components.'/_card_title.antlers.html', '');
    View::prependLocation($this->directory);

    KbCardApStyleDate::register();
});

afterEach(function (): void {
    File::deleteDirectory($this->directory);
});

/**
 * Render the card's dates for the given publish and save times.
 */
function kbCardRender(?string $date, ?string $saved, bool $datesOn = true): string
{
    return (string) Antlers::parse(
        (string) file_get_contents(dirname(__DIR__, 3).'/resources/views/knowledge_bases/_article_card.antlers.html'),
        [
            'id' => 'a1',
            'title' => 'Title a1',
            'date' => $date === null ? null : Carbon::parse($date),
            'updated_at' => $saved === null ? null : Carbon::parse($saved),
            'topic_article_last_modified_query' => $datesOn,
        ],
        true
    );
}

it('reads "Updated on" with the save day when the save time differs from the publish time', function (?string $date, string $saved, string $day): void {
    expect(kbCardRender($date, $saved))
        ->toContain("Updated on {$day}</time>")
        ->not->toContain('Published on');
})->with([
    'saved days later' => ['2021-10-01 00:00:00', '2021-11-05 14:30:12', 'Nov. 5, 2021'],
    'saved seconds later' => ['2021-10-01 09:00:00', '2021-10-01 09:00:07', 'Oct. 1, 2021'],
    'no publish time' => [null, '2021-11-05 14:30:12', 'Nov. 5, 2021'],
]);

it('reads "Published on" when the times are equal or there is no save time', function (?string $saved): void {
    expect(kbCardRender('2021-10-01 09:00:00', $saved))
        ->toContain('Published on Oct. 1, 2021</time>')
        ->not->toContain('Updated on');
})->with(['equal' => '2021-10-01 09:00:00', 'no save time' => null]);

it('shows no date with article dates off', function (): void {
    expect(kbCardRender('2021-10-01 00:00:00', '2021-11-05 14:30:12', false))
        ->not->toContain('<time', 'Updated on', 'Published on');
});
