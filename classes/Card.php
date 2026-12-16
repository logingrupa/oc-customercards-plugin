<?php

declare(strict_types=1);

namespace Logingrupa\CustomerCards\Classes;

use Illuminate\Support\Str;
use InvalidArgumentException;

final readonly class Card
{
    public function __construct(public string $serial, public string $number)
    {
        if (! Str::isUuid($serial) || ! preg_match('/^[0-9]{4,20}$/D', $number)) {
            throw new InvalidArgumentException('Invalid card');
        }
    }
}
