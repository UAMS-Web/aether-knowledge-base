<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Session;
use UAMSWebAetherKnowledgeBase\Services\KnowledgeBase\ArticleEngagementSession;

/**
 * The per-session record of a visitor's views and reactions (UAMS-Web/uams-statamic-archive#286, UAMS-Web/uams-statamic-archive#287), including how it
 * reads a session value another writer corrupted.
 *
 * @covers \UAMSWebAetherKnowledgeBase\Services\KnowledgeBase\ArticleEngagementSession
 *
 * @command vendor/bin/pest tests/Integration/Services/KnowledgeBase/ArticleEngagementSessionTest.php
 */
beforeEach(function (): void {
    Session::flush();
    $this->session = new ArticleEngagementSession;
});

describe('viewed articles', function (): void {
    it('reports no view for an article this session has not counted', function (): void {
        /** @var ArticleEngagementSession $session */
        $session = $this->session;

        expect($session->hasViewed('a'))->toBeFalse();
    });

    it('reports a view for the article it recorded and none for another', function (): void {
        /** @var ArticleEngagementSession $session */
        $session = $this->session;

        $session->markViewed('a');

        expect($session->hasViewed('a'))->toBeTrue()
            ->and($session->hasViewed('b'))->toBeFalse()
            ->and(Session::get('kb_engagement.viewed'))->toBe(['a']);
    });

    it('compares ids as strings, so numerically equal ids stay distinct', function (): void {
        /** @var ArticleEngagementSession $session */
        $session = $this->session;

        $session->markViewed('1e1');

        expect($session->hasViewed('10'))->toBeFalse();
    });

    it('keeps one entry for an article recorded twice and appends a different one', function (): void {
        /** @var ArticleEngagementSession $session */
        $session = $this->session;

        $session->markViewed('a');
        $session->markViewed('a');
        $session->markViewed('b');

        expect(Session::get('kb_engagement.viewed'))->toBe(['a', 'b']);
    });

    it('reads only the string ids of a corrupted list and renumbers them', function (): void {
        /** @var ArticleEngagementSession $session */
        $session = $this->session;
        Session::put('kb_engagement.viewed', [3 => 'a', 5, null, 'b']);

        expect($session->hasViewed('a'))->toBeTrue()
            ->and($session->hasViewed('5'))->toBeFalse();

        $session->markViewed('c');

        expect(Session::get('kb_engagement.viewed'))->toBe(['a', 'b', 'c']);
    });

    it('treats a list that is not an array as empty', function (): void {
        /** @var ArticleEngagementSession $session */
        $session = $this->session;
        Session::put('kb_engagement.viewed', 'a');

        expect($session->hasViewed('a'))->toBeFalse();

        $session->markViewed('a');

        expect(Session::get('kb_engagement.viewed'))->toBe(['a']);
    });
});

describe('reactions', function (): void {
    it('reports no reaction for an article the visitor has not voted on', function (): void {
        /** @var ArticleEngagementSession $session */
        $session = $this->session;

        expect($session->reactionFor('a'))->toBeNull();
    });

    it('stores a reaction per article and replaces it on a new vote', function (): void {
        /** @var ArticleEngagementSession $session */
        $session = $this->session;

        $session->setReaction('a', 'like');
        $session->setReaction('b', 'dislike');
        $session->setReaction('a', 'dislike');

        expect($session->reactionFor('a'))->toBe('dislike')
            ->and($session->reactionFor('b'))->toBe('dislike')
            ->and(Session::get('kb_engagement.reactions'))->toBe(['a' => 'dislike', 'b' => 'dislike']);
    });

    it("clears one article's reaction and leaves the others", function (): void {
        /** @var ArticleEngagementSession $session */
        $session = $this->session;
        $session->setReaction('a', 'like');
        $session->setReaction('b', 'like');

        $session->setReaction('a', null);

        expect($session->reactionFor('a'))->toBeNull()
            ->and(Session::get('kb_engagement.reactions'))->toBe(['b' => 'like']);
    });

    it('surfaces only a string reaction', function (): void {
        /** @var ArticleEngagementSession $session */
        $session = $this->session;
        Session::put('kb_engagement.reactions', ['a' => 5, 'b' => 'like']);

        expect($session->reactionFor('a'))->toBeNull()
            ->and($session->reactionFor('b'))->toBe('like');
    });

    it('drops a reaction map entry whose key is not a string when it writes the map back', function (): void {
        /** @var ArticleEngagementSession $session */
        $session = $this->session;
        Session::put('kb_engagement.reactions', [0 => 'like', 'a' => 'dislike']);

        $session->setReaction('b', 'like');

        expect(Session::get('kb_engagement.reactions'))->toBe(['a' => 'dislike', 'b' => 'like']);
    });

    it('treats a reaction map that is not an array as empty', function (): void {
        /** @var ArticleEngagementSession $session */
        $session = $this->session;
        Session::put('kb_engagement.reactions', 'like');

        expect($session->reactionFor('a'))->toBeNull();

        $session->setReaction('a', 'like');

        expect(Session::get('kb_engagement.reactions'))->toBe(['a' => 'like']);
    });
});
