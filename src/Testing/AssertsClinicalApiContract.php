<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\Testing;

use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Assert;
use Symfony\Component\HttpFoundation\Response;
use UAMSWeb\Aether\ClinicalApis\ClinicalApiRegistry;
use UAMSWeb\Aether\ClinicalApis\EndpointDefinition;

/**
 * Contract assertions for a clinical API endpoint's payload, for any test
 * suite that boots the add-on, a host's included: `use` the trait in a test
 * case or a Pest file and call the assertions.
 *
 * A response's payload is the `data` of its `{"version", "data"}` envelope,
 * decoded with JSON objects kept as objects, so an object keyed `"0"` is not
 * read as a list; an array is read as the payload itself. Every assertion also
 * fails when the payload holds a key `ContractShape::DENIED_KEYS` names, at
 * any depth.
 */
trait AssertsClinicalApiContract
{
    /**
     * Assert the payload holds only the keys the endpoint declares in `allowedKeys`, and no denied key.
     *
     * @param  TestResponse<Response>|array<array-key, mixed>  $payload  A response, or the payload itself.
     * @param  EndpointDefinition|string|array<array-key, mixed>  $allowedKeys  A definition, a registered endpoint's key, or the allowed keys as a definition takes them.
     */
    public function assertClinicalApiAllowedKeys(TestResponse|array $payload, EndpointDefinition|string|array $allowedKeys): void
    {
        $data = self::clinicalApiPayload($payload);
        self::clinicalApiRefuseDeniedKeys($data);

        $undeclared = ContractShape::undeclaredPaths($data, self::clinicalApiAllowedTree($allowedKeys));
        Assert::assertSame([], $undeclared, 'The clinical API payload holds keys its endpoint does not declare: '.implode(', ', $undeclared).'.');
    }

    /**
     * Assert the payload holds no key `ContractShape::DENIED_KEYS` names, at any depth.
     *
     * @param  TestResponse<Response>|array<array-key, mixed>  $payload  A response, or the payload itself.
     */
    public function assertClinicalApiNoDeniedKeys(TestResponse|array $payload): void
    {
        self::clinicalApiRefuseDeniedKeys(self::clinicalApiPayload($payload));
    }

    /**
     * Fail when a payload holds a denied key, naming each one's path.
     *
     * @param  mixed  $data  The payload, which may be a scalar.
     */
    private static function clinicalApiRefuseDeniedKeys(mixed $data): void
    {
        $denied = ContractShape::deniedPaths($data);
        Assert::assertSame([], $denied, 'The clinical API payload holds keys no endpoint may return: '.implode(', ', $denied).'.');
    }

    /**
     * Assert the payload's shape (key names and value types, not values) matches a stored snapshot, and it holds no denied key.
     *
     * A renamed, missing or added key, or a value of another type, fails; a
     * changed value does not, nor does a null or an empty list where the
     * snapshot records a type (see `ContractShape::mismatches()`). A missing
     * snapshot is written from the payload and the assertion fails, so a new
     * snapshot is reviewed and committed before it guards anything. To accept
     * a changed shape, delete the file and run the test again.
     *
     * @param  TestResponse<Response>|array<array-key, mixed>  $payload  A response, or the payload itself.
     * @param  string  $snapshot  The snapshot file's path; a relative one is read from the working directory, so pass `__DIR__.'/...'` or `base_path('...')`.
     */
    public function assertClinicalApiMatchesSnapshot(TestResponse|array $payload, string $snapshot): void
    {
        $data = self::clinicalApiPayload($payload);
        self::clinicalApiRefuseDeniedKeys($data);

        // Write a missing snapshot and fail, so it is reviewed before it is trusted
        if (! is_file($snapshot)) {
            $directory = \dirname($snapshot);
            $shape = json_encode(ContractShape::shape($data), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
            // The directory's mode is not observable through the assertion, and the umask narrows it anyway
            // @pest-mutate-ignore: DecrementInteger
            $written = (is_dir($directory) || @mkdir($directory, 0o777, true)) && @file_put_contents($snapshot, $shape) !== false;

            Assert::fail($written
                ? "The clinical API snapshot [{$snapshot}] did not exist and has been written; review it, commit it and run the test again."
                : "The clinical API snapshot [{$snapshot}] does not exist and could not be written.");
        }

        // Compare the payload with the stored shape, naming each departure
        // The file was just found, so the read gives a string, and no snapshot nests near the depth limit:
        // the cast's and the depth's mutants are equivalent
        // @pest-mutate-ignore: RemoveStringCast, DecrementInteger, IncrementInteger
        $stored = json_decode((string) file_get_contents($snapshot), false, 512, JSON_THROW_ON_ERROR);
        $mismatches = ContractShape::mismatches($stored, $data);
        Assert::assertSame(
            [],
            $mismatches,
            "The clinical API payload's shape no longer matches the snapshot [{$snapshot}]: ".implode('; ', $mismatches).'. If the change is intended, delete the snapshot and run the test again.',
        );
    }

    /**
     * The payload: a response's `data`, or the array given.
     *
     * @param  TestResponse<Response>|array<array-key, mixed>  $payload  A response, or the payload itself.
     * @return mixed The payload.
     */
    private static function clinicalApiPayload(TestResponse|array $payload): mixed
    {
        if (\is_array($payload)) {
            return $payload;
        }

        // Keep JSON objects as objects, so an object keyed `"0"` is not read as a list
        // A test response's content is a string, so the cast's mutant is equivalent
        // @pest-mutate-ignore: RemoveStringCast
        $body = json_decode((string) $payload->getContent(), false);
        if (! $body instanceof \stdClass || ! property_exists($body, 'data')) {
            Assert::fail('The response is not a clinical API envelope: its JSON has no `data`.');
        }

        return $body->data;
    }

    /**
     * The allowed-key tree a definition, a registered key or a declared list names.
     *
     * @param  EndpointDefinition|string|array<array-key, mixed>  $allowedKeys  The definition, its key, or the keys.
     * @return array<string, mixed> The tree.
     */
    private static function clinicalApiAllowedTree(EndpointDefinition|string|array $allowedKeys): array
    {
        // Read a declared list the way a definition reads it
        if (\is_array($allowedKeys)) {
            return EndpointDefinition::allowedKeyTree('given in the test', $allowedKeys, '');
        }

        // Find a registered endpoint by its key
        $definition = \is_string($allowedKeys)
            ? app(ClinicalApiRegistry::class)->find($allowedKeys) ?? Assert::fail("No clinical API endpoint is registered with the key [{$allowedKeys}].")
            : $allowedKeys;

        return $definition->allowedKeys ?? Assert::fail("The clinical API endpoint [{$definition->key}] declares no allowedKeys.");
    }
}
