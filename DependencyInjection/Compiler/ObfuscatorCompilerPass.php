<?php

declare(strict_types=1);

namespace Rezzza\SecurityBundle\DependencyInjection\Compiler;

use Rezzza\SecurityBundle\DataCollector\RequestDataCollector;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

class ObfuscatorCompilerPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        // request obfuscator or profiler is not enabled.
        if (!$container->getParameter('rezzza.security.request_obfuscator.enabled') || !$container->hasDefinition('data_collector.request')) {
            return;
        }

        $container->setParameter('data_collector.request.class', RequestDataCollector::class);

        $definition = $container->getDefinition('data_collector.request');
        $definition
            ->setClass(RequestDataCollector::class)
            ->setArguments([
                $definition->getArguments()[0] ?? null,
                new Reference('rezzza.security.request_obfuscator.obfuscator'),
                $container->has('annotation_reader') ? new Reference('annotation_reader') : null,
            ]);
    }
}
