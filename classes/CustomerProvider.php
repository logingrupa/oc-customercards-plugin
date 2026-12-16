<?php

declare(strict_types=1);

namespace Logingrupa\CustomerCards\Classes;

interface CustomerProvider
{
    public function current(): ?Customer;

    public function find(int $id): ?Customer;
}
