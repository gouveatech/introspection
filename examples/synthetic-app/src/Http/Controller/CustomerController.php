<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Examples\SyntheticApp\Http\Controller;

use GouveaTech\Introspection\Examples\SyntheticApp\Attribute\Audited;
use GouveaTech\Introspection\Examples\SyntheticApp\Contract\CustomerRepository;
use GouveaTech\Introspection\Examples\SyntheticApp\Probe;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class CustomerController
{
    public function __construct(private readonly CustomerRepository $customers)
    {
        Probe::hit('construct:CustomerController');
    }

    #[Audited('list')]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        Probe::hit('action:CustomerController::index');

        throw new \LogicException('never called by introspection');
    }

    public function show(ServerRequestInterface $request): ResponseInterface
    {
        Probe::hit('action:CustomerController::show');
        $id = $request->getAttribute('id');
        $this->customers->find(is_numeric($id) ? (int) $id : 0);

        throw new \LogicException('never called by introspection');
    }
}
