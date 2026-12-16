<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle;

use LazyAnts\IdempotencyBundle\Attribute\IdempotentResolver;
use LazyAnts\IdempotencyBundle\EventListener\IdempotencySubscriber;
use LazyAnts\IdempotencyBundle\Fingerprint\RequestFingerprinter;
use LazyAnts\IdempotencyBundle\Guard\IdempotencyGuard;
use LazyAnts\IdempotencyBundle\Key\KeyValidator;
use LazyAnts\IdempotencyBundle\Scope\GlobalScopeResolver;
use LazyAnts\IdempotencyBundle\Scope\ScopeResolver;
use LazyAnts\IdempotencyBundle\Scope\SecurityScopeResolver;
use LazyAnts\IdempotencyBundle\Storage\CacheResponseStore;
use LazyAnts\IdempotencyBundle\Storage\ResponseStore;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

final class LazyAntsIdempotencyBundle extends AbstractBundle
{
    protected string $extensionAlias = 'lazy_ants_idempotency';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->integerNode('ttl')
                    ->info('Seconds a stored response stays replayable when the attribute sets no ttl of its own.')
                    ->defaultValue(86400)->min(1)
                ->end()
                ->integerNode('lock_ttl')
                    ->info('Seconds a request may hold its key before a retry stops getting 409. Set it above your slowest endpoint.')
                    ->defaultValue(30)->min(1)
                ->end()
                ->integerNode('max_key_length')->defaultValue(255)->min(1)->max(1024)->end()
                ->integerNode('max_body_bytes')
                    ->info('Responses larger than this are not stored.')
                    ->defaultValue(1048576)->min(0)
                ->end()
                ->arrayNode('replayed_headers')
                    ->info('Response headers kept and replayed. Everything else is dropped.')
                    ->scalarPrototype()->cannotBeEmpty()->end()
                    ->defaultValue(['Content-Type', 'Location', 'Content-Language', 'Link'])
                ->end()
                ->scalarNode('cache_pool')->info('Service id of a PSR-6 pool.')->defaultValue('cache.app')->cannotBeEmpty()->end()
                ->scalarNode('lock_factory')->info('Service id of a Symfony LockFactory.')->defaultValue('lock.factory')->cannotBeEmpty()->end()
                ->enumNode('scope')
                    ->info('Whose keys these are: "security" separates users, "global" shares one namespace, "custom" uses the scope_resolver service.')
                    ->values(['security', 'global', 'custom'])->defaultValue('security')
                ->end()
                ->scalarNode('scope_resolver')->info('Service id of a ScopeResolver, used when scope is "custom".')->defaultNull()->end()
            ->end()
            ->validate()
                ->ifTrue(static fn (array $c): bool => 'custom' === $c['scope'] && null === $c['scope_resolver'])
                ->thenInvalid('"scope_resolver" is required when "scope" is "custom".')
            ->end()
            ->validate()
                ->ifTrue(static fn (array $c): bool => 'custom' !== $c['scope'] && null !== $c['scope_resolver'])
                ->thenInvalid('"scope_resolver" can only be set when "scope" is "custom".')
            ->end()
        ;
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $services = $container->services();
        $cachePool = \is_string($config['cache_pool']) ? $config['cache_pool'] : 'cache.app';
        $lockFactory = \is_string($config['lock_factory']) ? $config['lock_factory'] : 'lock.factory';

        $services->set('lazy_ants_idempotency.attribute_resolver', IdempotentResolver::class);
        $services->set('lazy_ants_idempotency.key_validator', KeyValidator::class)->args([$config['max_key_length']]);
        $services->set('lazy_ants_idempotency.fingerprinter', RequestFingerprinter::class);

        $services->set('lazy_ants_idempotency.store', CacheResponseStore::class)->args([service($cachePool)]);
        $services->alias(ResponseStore::class, 'lazy_ants_idempotency.store');

        $scopeId = 'custom' === $config['scope'] && \is_string($config['scope_resolver']) ? $config['scope_resolver'] : 'lazy_ants_idempotency.scope';
        if ('global' === $config['scope']) {
            $services->set($scopeId, GlobalScopeResolver::class);
        } elseif ('security' === $config['scope']) {
            $services->set($scopeId, SecurityScopeResolver::class)->args([service('security.token_storage')]);
        }
        $services->alias(ScopeResolver::class, $scopeId);

        $services->set('lazy_ants_idempotency.guard', IdempotencyGuard::class)->args([
            service('lazy_ants_idempotency.store'),
            service($lockFactory),
            $config['lock_ttl'],
            $config['replayed_headers'],
            $config['max_body_bytes'],
            service('logger')->nullOnInvalid(),
        ]);

        $services->set('lazy_ants_idempotency.subscriber', IdempotencySubscriber::class)
            ->args([
                service('lazy_ants_idempotency.attribute_resolver'),
                service('lazy_ants_idempotency.key_validator'),
                service($scopeId),
                service('lazy_ants_idempotency.fingerprinter'),
                service('lazy_ants_idempotency.guard'),
                $config['ttl'],
            ])
            ->tag('kernel.event_subscriber')
        ;
    }
}
