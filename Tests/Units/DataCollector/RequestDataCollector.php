<?php

declare(strict_types=1);

namespace Rezzza\SecurityBundle\Tests\Units\DataCollector;

use atoum\atoum;
use Rezzza\SecurityBundle\Controller\Annotations\ObfuscateRequest;
use Rezzza\SecurityBundle\DataCollector\RequestDataCollector as TestedClass;
use Rezzza\SecurityBundle\Request\Obfuscator\RequestObfuscator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

class RequestDataCollector extends atoum\test
{
    public function testObfuscateFromAttribute(): void
    {
        $this
            ->given($collector = new TestedClass(null, new RequestObfuscator()))
            ->if($data = $this->collect($collector, [new ObfuscatedController(), 'attribute']))
            ->then
                ->string($data['content'])->isEqualTo('XXXXXXXXXXXXXXX')
                ->array($data['request_request'])->isIdenticalTo(['login' => 'john', 'password' => 'XXXXXX'])
                // entirely obfuscated arrays stay arrays for the profiler
                ->array($data['request_query'])->isIdenticalTo(['*' => 'X'])
        ;
    }

    public function testObfuscateInvokableController(): void
    {
        $this
            ->given($collector = new TestedClass(null, new RequestObfuscator()))
            ->if($data = $this->collect($collector, new ObfuscatedController()))
            ->then
                ->string($data['content'])->isEqualTo('XXXXXXXXXXXXXXX')
        ;
    }

    public function testObfuscateWhenControllerIsNotCalled(): void
    {
        $controller = new ObfuscatedController();
        $forms = [
            ObfuscatedController::class.'::attribute',
            ObfuscatedController::class,
            [ObfuscatedController::class, 'attribute'],
            [$controller, 'attribute'],
            $controller,
            \Closure::fromCallable([$controller, 'attribute']),
        ];

        foreach ($forms as $form) {
            $request = $this->createRequest();
            $request->attributes->set('_controller', $form);
            $collector = new TestedClass(null, new RequestObfuscator());

            $this
                ->if($collector->collect($request, new Response()))
                ->then
                    ->string((new \ReflectionProperty($collector, 'data'))->getValue($collector)['content'])
                        ->isEqualTo('XXXXXXXXXXXXXXX')
            ;
        }
    }

    public function testObfuscateFromLegacyAnnotation(): void
    {
        $reader = new class() {
            public function getMethodAnnotation(\ReflectionMethod $method, string $name): ?object
            {
                return 'annotation' === $method->name ? new ObfuscateRequest(['content' => '*']) : null;
            }
        };

        $this
            ->given($collector = new TestedClass(null, new RequestObfuscator(), $reader))
            ->if($data = $this->collect($collector, [new ObfuscatedController(), 'annotation']))
            ->then
                ->string($data['content'])->isEqualTo('XXXXXXXXXXXXXXX')
        ;
    }

    public function testLegacyAnnotationWithoutReader(): void
    {
        foreach (['annotation', 'inlineAnnotation'] as $action) {
            $this
                ->given($collector = new TestedClass(null, new RequestObfuscator()))
                ->exception(function () use ($collector, $action): void {
                    $this->collect($collector, [new ObfuscatedController(), $action]);
                })
                    ->isInstanceOf(\LogicException::class)
                    ->message->contains('#[\\'.ObfuscateRequest::class.']')
            ;
        }
    }

    public function testWithoutMetadata(): void
    {
        $this
            ->given($collector = new TestedClass(null, new RequestObfuscator()))
            ->if($data = $this->collect($collector, [new ObfuscatedController(), 'none']))
            ->then
                ->string($data['content'])->isEqualTo('password=secret')
        ;
    }

    private function createRequest(): Request
    {
        return new Request(['token' => 'abc'], ['login' => 'john', 'password' => 'secret'], [], [], [], [], 'password=secret');
    }

    private function collect(TestedClass $collector, callable $controller): array
    {
        $request = $this->createRequest();
        $kernel = new \mock\Symfony\Component\HttpKernel\HttpKernelInterface();

        $collector->onKernelController(new ControllerEvent($kernel, $controller, $request, HttpKernelInterface::MAIN_REQUEST));
        $collector->collect($request, new Response());

        return (new \ReflectionProperty($collector, 'data'))->getValue($collector);
    }
}

class ObfuscatedController
{
    #[ObfuscateRequest(['content' => '*'])]
    public function __invoke(): void
    {
    }

    #[ObfuscateRequest(['content' => '*', 'request_request' => ['password'], 'request_query' => '*'])]
    public function attribute(): void
    {
    }

    /**
     * @ObfuscateRequest(content="*")
     */
    public function annotation(): void
    {
    }

    /** @Route("/login") @ObfuscateRequest(content="*") */
    public function inlineAnnotation(): void
    {
    }

    public function none(): void
    {
    }
}
