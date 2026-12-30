<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Tests\Fixtures;

use LazyAnts\IdempotencyBundle\Attribute\Idempotent;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Hands a copy of its request to another controller, and lets a client retry before it has finished itself.
 */
final class ForwardingController
{
    public int $runs = 0;
    public ?Response $retry = null;

    /**
     * @param \Closure(): Response $inner     the controller of the sub-request
     * @param \Closure(): Response $sendRetry sends the same request again
     */
    public function __construct(
        private readonly HttpKernelInterface $kernel,
        private readonly \Closure $inner,
        private readonly \Closure $sendRetry,
    ) {
    }

    #[Idempotent]
    public function forward(Request $request): Response
    {
        if (++$this->runs > 1) {
            return new Response('ran twice', 201);
        }

        $copy = $request->duplicate();
        $copy->attributes->set('_controller', $this->inner);
        $this->kernel->handle($copy, HttpKernelInterface::SUB_REQUEST);

        $this->retry = ($this->sendRetry)();

        return new Response('outer', 201);
    }
}
