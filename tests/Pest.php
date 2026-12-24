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

use UAMSWeb\Aether\ClinicalApis\Tests\TestCase;

require_once __DIR__.'/Support/TypeNarrowing.php';
require_once __DIR__.'/Support/FindADocFixtures.php';
require_once __DIR__.'/Support/WordPressFixtures.php';
require_once __DIR__.'/Support/GuideExamples.php';

pest()->extend(TestCase::class)->in('Integration');
