<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\Tests\Fixtures;

use Illuminate\Container\Attributes\Singleton;

/**
 * Counts the calls `CountingController` takes, in the application under test.
 *
 * A container singleton, so each test's fresh application starts at zero and
 * no count is shared between tests or workers.
 */
#[Singleton]
final class HandlerCalls
{
    /**
     * The calls taken so far.
     */
    public int $count = 0;
}
