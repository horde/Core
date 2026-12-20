<?php

declare(strict_types=1);

namespace Horde\Core\Admin;

use Horde\Rpc\Dispatch\ApiCallContext;
use Horde\Rpc\Dispatch\ApiProvider;
use Horde\Rpc\Dispatch\MethodDescriptor;
use Horde\Rpc\Dispatch\MethodInvoker;
use Horde\Rpc\Dispatch\Result;
use InvalidArgumentException;

final class CompositeApiProvider implements ApiProvider, MethodInvoker
{
    /** @param list<object> $providers */
    public function __construct(private readonly array $providers) {}

    public function hasMethod(string $method, ?ApiCallContext $context = null): bool
    {
        foreach ($this->providers as $provider) {
            if ($provider instanceof ApiProvider && $provider->hasMethod($method, $context)) {
                return true;
            }
        }
        return false;
    }

    public function getMethodDescriptor(string $method, ?ApiCallContext $context = null): ?MethodDescriptor
    {
        foreach ($this->providers as $provider) {
            if ($provider instanceof ApiProvider) {
                $descriptor = $provider->getMethodDescriptor($method, $context);
                if ($descriptor !== null) {
                    return $descriptor;
                }
            }
        }
        return null;
    }

    public function listMethods(?ApiCallContext $context = null): array
    {
        $methods = [];
        foreach ($this->providers as $provider) {
            if ($provider instanceof ApiProvider) {
                $methods = array_merge($methods, $provider->listMethods($context));
            }
        }
        return $methods;
    }

    public function invoke(string $method, array $params, ?ApiCallContext $context = null): Result
    {
        foreach ($this->providers as $provider) {
            if ($provider instanceof ApiProvider && $provider->hasMethod($method, $context)) {
                if (!$provider instanceof MethodInvoker) {
                    throw new InvalidArgumentException("Provider cannot invoke method: {$method}");
                }
                return $provider->invoke($method, $params, $context);
            }
        }
        throw new InvalidArgumentException("Unknown method: {$method}");
    }
}
