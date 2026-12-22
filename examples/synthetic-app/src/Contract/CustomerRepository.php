<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Examples\SyntheticApp\Contract;

interface CustomerRepository
{
    /** @return array{id: int, name: string}|null */
    public function find(int $id): ?array;
}
