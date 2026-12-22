<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Examples\SyntheticApp\Http\Middleware;

use GouveaTech\Introspection\Examples\SyntheticApp\Probe;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class RequirePermission implements MiddlewareInterface
{
    public function __construct(private readonly string $requirement = 'synthetic')
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        Probe::hit('middleware:RequirePermission');

        return $handler->handle($request->withAttribute('synthetic.requirement', $this->requirement));
    }
}
