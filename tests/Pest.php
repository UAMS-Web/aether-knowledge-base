<?php

/**
 * Pest configuration for the add-on.
 *
 * Integration tests boot a minimal Statamic through Orchestra Testbench via
 * `Tests\TestCase`; Unit tests stay on PHPUnit's own base class and boot
 * nothing. Shared helpers and custom expectations go here when the suite
 * grows them.
 */

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use UAMSWebAetherKnowledgeBase\Tests\TestCase;

require_once __DIR__.'/Support/helpers.php';

pest()->extend(TestCase::class)
    ->afterEach(function (): void {
        // Remove what the test created under the system temporary directory
        $directories = &kbTemporaryDirectories();
        foreach (array_keys($directories) as $directory) {
            File::deleteDirectory($directory);
        }
        $directories = [];
    })
    ->in('Integration');
