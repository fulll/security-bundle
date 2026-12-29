<?php

declare(strict_types=1);

namespace Rezzza\SecurityBundle\Controller\Annotations;

/**
 * Use as a `#[ObfuscateRequest]` attribute. The docblock annotation is deprecated.
 *
 * @Annotation()
 *
 * @author Stephane PY <py.stephane1@gmail.com>
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
class ObfuscateRequest
{
    /**
     * @var array<string, mixed>
     */
    private $obfuscatedPatterns;

    /**
     * @param array<string, mixed> $obfuscatedPatterns patterns indexed by profiler data key
     */
    public function __construct(array $obfuscatedPatterns = [])
    {
        $this->obfuscatedPatterns = $obfuscatedPatterns;
    }

    /**
     * @return array<string, mixed>
     */
    public function getObfuscatedPatterns()
    {
        return $this->obfuscatedPatterns;
    }
}
