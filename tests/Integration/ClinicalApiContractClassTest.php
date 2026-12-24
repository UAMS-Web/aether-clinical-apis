<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\Tests\Integration;

use PHPUnit\Framework\Attributes\CoversTrait;
use UAMSWeb\Aether\ClinicalApis\Testing\AssertsClinicalApiContract;
use UAMSWeb\Aether\ClinicalApis\Tests\TestCase;

/**
 * The contract assertions in a class-based test case, as a host's PHPUnit
 * suite uses them: the trait and nothing else.
 *
 * @command vendor/bin/pest tests/Integration/ClinicalApiContractClassTest.php
 */
#[CoversTrait(AssertsClinicalApiContract::class)]
final class ClinicalApiContractClassTest extends TestCase
{
    use AssertsClinicalApiContract;

    /**
     * A registered endpoint's response passes its own allow-list and the denylist.
     */
    public function test_a_registered_endpoint_passes_its_allowed_keys(): void
    {
        $this->assertClinicalApiAllowedKeys($this->getJson('/api/v1/fixture/echo/a'), 'fixture.echo');
    }
}
