<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\Exceptions;

use LogicException;
use UAMSWeb\Aether\ClinicalApis\EndpointDefinition;

/**
 * A clinical API endpoint the registry refused, with a message naming every
 * definition involved.
 */
final class EndpointRegistrationException extends LogicException
{
    /**
     * Two definitions share a key.
     *
     * @param  EndpointDefinition  $existing  The definition registered first.
     * @param  EndpointDefinition  $incoming  The definition being registered.
     * @return self The exception.
     */
    public static function duplicateKey(EndpointDefinition $existing, EndpointDefinition $incoming): self
    {
        return new self("The clinical API endpoint {$incoming->describe()} reuses the key of {$existing->describe()}. Give each endpoint its own key.");
    }

    /**
     * Two definitions share a method and path.
     *
     * @param  EndpointDefinition  $existing  The definition registered first.
     * @param  EndpointDefinition  $incoming  The definition being registered.
     * @return self The exception.
     */
    public static function duplicateRoute(EndpointDefinition $existing, EndpointDefinition $incoming): self
    {
        return new self("The clinical API endpoint {$incoming->describe()} has the same method and path as {$existing->describe()}. Only one of them could be served.");
    }

    /**
     * A definition is not a GET endpoint.
     *
     * @param  EndpointDefinition  $definition  The definition being registered.
     * @return self The exception.
     */
    public static function notReadOnly(EndpointDefinition $definition): self
    {
        return new self("The clinical API endpoint {$definition->describe()} is not a GET endpoint. The registry serves read-only endpoints only.");
    }

    /**
     * A definition arrived after the routes were mounted.
     *
     * @param  EndpointDefinition  $definition  The definition being registered.
     * @return self The exception.
     */
    public static function afterMount(EndpointDefinition $definition): self
    {
        return new self("The clinical API endpoint {$definition->describe()} was registered after the endpoints were mounted, so it would never be served. Register it from a service provider's register() method.");
    }
}
