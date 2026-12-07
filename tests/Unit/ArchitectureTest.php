<?php

declare(strict_types=1);

use UAMSWebAetherKnowledgeBase\ServiceProvider;

/**
 * Structural rules the add-on keeps (#55). Each rule is paired with a control showing its
 * matcher finds a known reference of the same kind, so a rule that can match nothing fails
 * the control rather than passing.
 *
 * `arch()` reads direct references only, and only to code Composer can load: a reference to a
 * class that does not exist is not seen. That is why there is no rule against the host's
 * `App` namespace: the test application loads no `App` class, so the rule could not fail.
 *
 * @command  vendor/bin/pest tests/Unit/ArchitectureTest.php
 */
arch('the add-on ships no debugging call')
    ->expect('UAMSWebAetherKnowledgeBase')
    ->not->toUse(['dd', 'dump', 'var_dump', 'print_r', 'ray']);

arch('the function check sees a function the add-on does call')
    ->expect(ServiceProvider::class)
    ->toUse('file_get_contents');
