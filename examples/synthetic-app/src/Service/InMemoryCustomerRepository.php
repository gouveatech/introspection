<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Examples\SyntheticApp\Service;

use GouveaTech\Introspection\Examples\SyntheticApp\Attribute\Audited;
use GouveaTech\Introspection\Examples\SyntheticApp\Contract\CustomerRepository;
use GouveaTech\Introspection\Examples\SyntheticApp\Probe;

/** The attribute argument is a `new` expression: evaluating the arguments would construct a SystemClock. */
#[Audited(new SystemClock())]
final class InMemoryCustomerRepository implements CustomerRepository
{
    /** The default is a `new` expression: evaluating it would construct a SystemClock. */
    public function __construct(private readonly SystemClock $clock = new SystemClock(), private readonly string $region = 'synthetic')
    {
        Probe::hit('construct:InMemoryCustomerRepository');
    }

    public function find(int $id): ?array
    {
        Probe::hit('call:InMemoryCustomerRepository::find');

        return $id === 1 ? ['id' => 1, 'name' => 'Synthetic Customer', 'region' => $this->region, 'seen_at' => $this->clock->now()] : null;
    }
}
