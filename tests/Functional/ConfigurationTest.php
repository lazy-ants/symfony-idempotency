<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Tests\Functional;

use LazyAnts\IdempotencyBundle\Tests\Fixtures\CountingController;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;

final class ConfigurationTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidConfigurations(): iterable
    {
        yield 'custom scope without a resolver' => [['scope' => 'custom'], 'scope_resolver" is required'];
        yield 'resolver without the custom scope' => [['scope' => 'global', 'scope_resolver' => 'x'], 'can only be set'];
        yield 'unknown scope' => [['scope' => 'tenant'], 'scope'];
        yield 'zero ttl' => [['ttl' => 0], 'ttl'];
        yield 'negative lock ttl' => [['lock_ttl' => -1], 'lock_ttl'];
        yield 'zero key length' => [['max_key_length' => 0], 'max_key_length'];
        yield 'oversized key length' => [['max_key_length' => 5000], 'max_key_length'];
        yield 'negative body limit' => [['max_body_bytes' => -1], 'max_body_bytes'];
        yield 'empty header name' => [['replayed_headers' => ['']], 'replayed_headers'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('invalidConfigurations')]
    public function testRejectsInvalidConfiguration(array $config, string $expectedMessage): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage($expectedMessage);

        $this->boot($config);
    }

    public function testTheDefaultsBootAWorkingApplication(): void
    {
        $this->boot();

        self::assertSame(201, $this->send('/create', user: 'alice')->getStatusCode());
    }

    public function testALongerKeyIsAcceptedWhenTheLimitIsRaised(): void
    {
        $this->boot(['scope' => 'global', 'max_key_length' => 600]);

        self::assertSame(201, $this->send('/create', key: str_repeat('k', 400))->getStatusCode());
    }

    public function testALongKeyIsRejectedByTheDefaultLimit(): void
    {
        $this->boot(['scope' => 'global']);

        self::assertSame(400, $this->send('/create', key: str_repeat('k', 256))->getStatusCode());
        self::assertSame(0, CountingController::$runs);
    }

    public function testAResponseOverTheBodyLimitIsNotReplayed(): void
    {
        $this->boot(['scope' => 'global', 'max_body_bytes' => 5]);

        $this->send('/create');
        $this->send('/create');

        self::assertSame(2, CountingController::$runs);
    }

    public function testOnlyConfiguredHeadersAreReplayed(): void
    {
        $this->boot(['scope' => 'global', 'replayed_headers' => ['Content-Type']]);

        $this->send('/create');
        $replay = $this->send('/create');

        self::assertFalse($replay->headers->has('Location'));
        self::assertStringStartsWith('application/json', (string) $replay->headers->get('Content-Type'));
    }

    public function testTheDefaultHeadersIncludeLocation(): void
    {
        $this->boot(['scope' => 'global']);

        $this->send('/create');

        self::assertSame('/payments/1', $this->send('/create')->headers->get('Location'));
    }
}
