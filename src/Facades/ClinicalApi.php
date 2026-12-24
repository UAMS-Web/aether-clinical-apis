<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\Facades;

use Illuminate\Support\Facades\Facade;
use UAMSWeb\Aether\ClinicalApis\ClinicalApiRegistry;
use UAMSWeb\Aether\ClinicalApis\EndpointDefinition;

/**
 * Static access to the clinical API registry.
 *
 * @method static void register(EndpointDefinition $definition)
 * @method static list<EndpointDefinition> all()
 *
 * @see ClinicalApiRegistry
 */
final class ClinicalApi extends Facade
{
    /**
     * The container binding the facade resolves.
     *
     * @return string The registry's class name.
     */
    #[\Override]
    protected static function getFacadeAccessor(): string
    {
        return ClinicalApiRegistry::class;
    }
}
