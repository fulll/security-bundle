<?php

declare(strict_types=1);

namespace Rezzza\SecurityBundle\Tests\Units\DependencyInjection\Compiler;

use atoum\atoum;
use Rezzza\SecurityBundle\DataCollector\RequestDataCollector;
use Rezzza\SecurityBundle\DependencyInjection\Compiler\ObfuscatorCompilerPass as TestedClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\DataCollector\RequestDataCollector as BaseRequestDataCollector;

class ObfuscatorCompilerPass extends atoum\test
{
    public function testReplaceRequestCollector(): void
    {
        $container = $this->createContainer();
        $container->register('data_collector.request', BaseRequestDataCollector::class)
            ->addArgument(new Reference('request_stack'));

        $this
            ->if((new TestedClass())->process($container))
            ->and($definition = $container->getDefinition('data_collector.request'))
            ->then
                ->string($definition->getClass())->isEqualTo(RequestDataCollector::class)
                ->array($definition->getArguments())->isEqualTo([
                    new Reference('request_stack'),
                    new Reference('rezzza.security.request_obfuscator.obfuscator'),
                    null,
                ])
            ->if($container->register('annotation_reader', \stdClass::class))
            ->and((new TestedClass())->process($container))
            ->then
                ->object($definition->getArgument(2))->isEqualTo(new Reference('annotation_reader'))
        ;
    }

    public function testWithoutProfiler(): void
    {
        $container = $this->createContainer();

        $this
            ->if((new TestedClass())->process($container))
            ->then
                ->boolean($container->hasDefinition('data_collector.request'))->isFalse()
        ;
    }

    private function createContainer(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('rezzza.security.request_obfuscator.enabled', true);

        return $container;
    }
}
