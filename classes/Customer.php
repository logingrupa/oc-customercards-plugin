<?php

declare(strict_types=1);

namespace Logingrupa\CustomerCards\Classes;

final readonly class Customer
{
    public function __construct(public string $provider, public int $id, public string $firstName, public string $lastName, public string $email, public string $phone) {}
}
