<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use UAMSWebAetherKnowledgeBase\Http\Controllers\KnowledgeBase\ArticleReactionController;
use UAMSWebAetherKnowledgeBase\Http\Controllers\KnowledgeBase\ArticleViewController;

// Knowledge base article engagement endpoints (ratings and views). The article page posts here
// from JavaScript so the counters survive page static-caching (an in-render count cannot) and
// are attributable to a real request. Both are CSRF-exempt: the session they rely on is
// established by the request itself, so a first hit from a cached page has no token to send.
// Abuse is instead bounded by the per-session repeat guard, bot filtering and the
// `kb-engagement` rate limiter. `{id}` is validated against a published article by the
// controller, so a bad id 404s rather than touching any counter.
Route::post('/!/kb/articles/{id}/view', ArticleViewController::class)
    ->withoutMiddleware([PreventRequestForgery::class, ValidateCsrfToken::class])
    ->middleware('throttle:kb-engagement')
    ->name('kb.articles.view');
Route::post('/!/kb/articles/{id}/react', ArticleReactionController::class)
    ->withoutMiddleware([PreventRequestForgery::class, ValidateCsrfToken::class])
    ->middleware('throttle:kb-engagement')
    ->name('kb.articles.react');
