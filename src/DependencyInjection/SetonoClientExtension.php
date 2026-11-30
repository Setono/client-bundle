<?php

declare(strict_types=1);

namespace Setono\ClientBundle\DependencyInjection;

use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader\XmlFileLoader;

final class SetonoClientExtension extends Extension
{
    public function load(array $configs, ContainerBuilder $container): void
    {
        /**
         * @var array{cookie: array{name: string, expiration: string}} $config
         */
        $config = $this->processConfiguration($this->getConfiguration([], $container), $configs);
        $loader = new XmlFileLoader($container, new FileLocator(__DIR__ . '/../../config'));

        $container->setParameter('setono_client.cookie.name', $config['cookie']['name']);
        $container->setParameter('setono_client.cookie.expiration', $config['cookie']['expiration']);

        $loader->load('services.xml');
    }
}
