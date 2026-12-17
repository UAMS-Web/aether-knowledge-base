<?php

declare(strict_types=1);

use UAMSWebAetherKnowledgeBase\Services\KnowledgeBase\CrawlerDetector;

/**
 * The best-effort bot filter keeping automated traffic from inflating engagement
 * counts (UAMS-Web/uams-statamic-archive#286, UAMS-Web/uams-statamic-archive#287).
 *
 * @covers \UAMSWebAetherKnowledgeBase\Services\KnowledgeBase\CrawlerDetector
 *
 * @command php artisan test --compact tests/Unit/Services/KnowledgeBase/CrawlerDetectorTest.php
 */
beforeEach(function (): void {
    $this->detector = new CrawlerDetector;
});

it('treats a missing or blank User-Agent as a bot', function (string $userAgent): void {
    /** @var CrawlerDetector $detector */
    $detector = $this->detector;
    expect($detector->isBot($userAgent === 'NULL' ? null : $userAgent))->toBeTrue();
})->with([
    'null' => ['NULL'],
    'empty' => [''],
    'whitespace' => ['   '],
]);

it('flags known crawler / automated-client signatures', function (string $userAgent): void {
    /** @var CrawlerDetector $detector */
    $detector = $this->detector;
    expect($detector->isBot($userAgent))->toBeTrue();
})->with([
    'googlebot' => ['Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'],
    'bingbot' => ['Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)'],
    'facebook' => ['facebookexternalhit/1.1'],
    'curl' => ['curl/8.4.0'],
    'python' => ['python-requests/2.31.0'],
    'headless' => ['Mozilla/5.0 HeadlessChrome/120.0.0.0'],
    'uptime' => ['UptimeRobot/2.0'],
]);

/*
 * One agent per signature, each carrying that signature and no other, so removing a
 * signature from the list is the only change that lets the agent through. `facebot` and
 * `uptimerobot` are absent: both contain `bot`, so neither signature is observable
 * (the two are annotated in the source).
 */
it('flags an agent that carries only one signature', function (string $userAgent): void {
    /** @var CrawlerDetector $detector */
    $detector = $this->detector;
    expect($detector->isBot($userAgent))->toBeTrue();
})->with([
    'crawl' => ['Mozilla/5.0 (compatible; ExampleCrawler/1.0)'],
    'spider' => ['Mozilla/5.0 (compatible; ExampleSpider/1.0)'],
    'slurp' => ['Mozilla/5.0 (compatible; Yahoo! Slurp; http://help.yahoo.com/help/us/ysearch/slurp)'],
    'mediapartners' => ['Mediapartners-Google'],
    'embedly' => ['Mozilla/5.0 (compatible; Embedly/0.2; +http://support.embed.ly/)'],
    'quora link preview' => ['Quora Link Preview/1.0'],
    'pinterest' => ['Pinterest/0.2 (+http://www.pinterest.com/)'],
    'google snippet' => ['Mozilla/5.0 (+https://developers.google.com/+/web/snippet/)'],
    'feedfetcher' => ['FeedFetcher-Google; (+http://www.google.com/feedfetcher.html)'],
    'phantomjs' => ['Mozilla/5.0 PhantomJS/2.1.1 Safari/538.1'],
    'wget' => ['Wget/1.21.4'],
    'go-http-client' => ['Go-http-client/1.1'],
    'apache-httpclient' => ['Apache-HttpClient/4.5.14 (Java/17)'],
    'okhttp' => ['okhttp/4.12.0'],
    'axios' => ['axios/1.6.2'],
    'guzzlehttp' => ['GuzzleHttp/7.8.1 PHP/8.4'],
    'lighthouse' => ['Mozilla/5.0 Chrome-Lighthouse'],
    'pingdom' => ['Pingdom 1.0'],
    'monitoring' => ['Example monitoring agent 1.0'],
]);

it('matches a signature whatever the case of the agent', function (): void {
    /** @var CrawlerDetector $detector */
    $detector = $this->detector;

    expect($detector->isBot('WGET/1.21.4'))->toBeTrue();
});

it('does not flag a real browser User-Agent', function (string $userAgent): void {
    /** @var CrawlerDetector $detector */
    $detector = $this->detector;
    expect($detector->isBot($userAgent))->toBeFalse();
})->with([
    'chrome' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36'],
    'safari' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Safari/605.1.15'],
    'firefox' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:121.0) Gecko/20100101 Firefox/121.0'],
]);
