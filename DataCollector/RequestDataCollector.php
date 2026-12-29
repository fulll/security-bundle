<?php

declare(strict_types=1);

namespace Rezzza\SecurityBundle\DataCollector;

use Rezzza\SecurityBundle\Controller\Annotations\ObfuscateRequest;
use Rezzza\SecurityBundle\Request\Obfuscator\ObfuscatorInterface;
use Rezzza\SecurityBundle\Request\Obfuscator\RequestObfuscator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\DataCollector\RequestDataCollector as BaseRequestDataCollector;

class RequestDataCollector extends BaseRequestDataCollector
{
    /**
     * @param object|null $annotationReader the application's "annotation_reader", only used for legacy docblock annotations
     */
    public function __construct(
        ?RequestStack $requestStack,
        private ObfuscatorInterface $obfuscator,
        private ?object $annotationReader = null,
    ) {
        parent::__construct($requestStack);
    }

    public function collect(Request $request, Response $response, ?\Throwable $exception = null): void
    {
        parent::collect($request, $response, $exception);

        $method = $this->resolveControllerMethod($request);
        $metadata = null === $method ? null : $this->findMetadata($method);

        if (null === $metadata) {
            return;
        }

        /** @var array<string, mixed> $data the parent collector only clones it in lateCollect() */
        $data = $this->data;
        $obfuscated = $this->obfuscator->obfuscate($data, $metadata->getObfuscatedPatterns());

        foreach ($obfuscated as $key => $value) {
            // The profiler expects arrays to stay arrays, even when entirely obfuscated.
            if (\is_array($data[$key] ?? null) && !\is_array($value)) {
                $obfuscated[$key] = [RequestObfuscator::TOKEN_ALL => $value];
            }
        }

        $this->data = $obfuscated;
    }

    private function resolveControllerMethod(Request $request): ?\ReflectionMethod
    {
        $controller = \is_array($this->data) ? ($this->data['controller'] ?? null) : null;

        if (\is_array($controller)) {
            $class = $controller['class'] ?? null;
            $method = $controller['method'] ?? '__invoke';
        } else {
            // The controller has not been called, e.g. access was denied by the firewall.
            [$class, $method] = $this->parseRawController($request->attributes->get('_controller'));
        }

        if ((!\is_string($class) && !\is_object($class)) || !\is_string($method) || !method_exists($class, $method)) {
            return null;
        }

        return new \ReflectionMethod($class, $method);
    }

    /**
     * @return array<mixed> class name or object, and method name
     */
    private function parseRawController(mixed $controller): array
    {
        if (\is_string($controller)) {
            return array_pad(explode('::', $controller, 2), 2, '__invoke');
        }

        if (\is_array($controller)) {
            return [$controller[0] ?? null, $controller[1] ?? null];
        }

        if ($controller instanceof \Closure) {
            $function = new \ReflectionFunction($controller);

            return [$function->getClosureCalledClass()?->name, $function->name];
        }

        return [$controller, '__invoke'];
    }

    private function findMetadata(\ReflectionMethod $method): ?ObfuscateRequest
    {
        $attributes = $method->getAttributes(ObfuscateRequest::class, \ReflectionAttribute::IS_INSTANCEOF);

        if ([] !== $attributes) {
            return $attributes[0]->newInstance();
        }

        if (null !== $this->annotationReader && method_exists($this->annotationReader, 'getMethodAnnotation')) {
            $annotation = $this->annotationReader->getMethodAnnotation($method, ObfuscateRequest::class);

            return $annotation instanceof ObfuscateRequest ? $annotation : null;
        }

        // Failing loudly is better than silently exposing sensitive data in the profiler.
        if (1 === preg_match('/(?<=[\s*])@(?:[\w\\\\]*\\\\)?ObfuscateRequest\b/', (string) $method->getDocComment())) {
            throw new \LogicException(sprintf('The @ObfuscateRequest annotation on "%s::%s()" cannot be read without an "annotation_reader" service. Replace it with the #[\%s] attribute.', $method->class, $method->name, ObfuscateRequest::class));
        }

        return null;
    }
}
