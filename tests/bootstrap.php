<?php

/**
 * PHPUnit's bootstrap: load Composer, then boot one application and discard it.
 *
 * The first boot in a process compiles the framework, which costs seconds. Without this it
 * lands in the time of whichever test class a parallel worker runs first, and that class's
 * share of summed test time then crosses the slowest-class ceiling on some runs and not
 * others (#173).
 */

declare(strict_types=1);

use UAMSWebAetherKnowledgeBase\Tests\TestCase;

require __DIR__.'/../vendor/autoload.php';

try {
    new class('warmUp') extends TestCase
    {
        public function warmUp(): void
        {
            $this->setUp();
            $this->tearDown();
        }
    }->warmUp();
} catch (Throwable) {
    // Not reported here: the first test boots the same application and fails with this error,
    // inside a test, where a mutation run can score it
}
