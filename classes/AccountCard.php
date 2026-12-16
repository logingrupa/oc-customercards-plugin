<?php

declare(strict_types=1);

namespace Logingrupa\CustomerCards\Classes;

use Ramsey\Uuid\Uuid;

final class AccountCard
{
    private const MODULUS = 10_000_000_000;

    public static function generate(Customer $customer, string $prefix): ?Card
    {
        if (PHP_INT_SIZE < 8 || $customer->id < 1 || $customer->id >= self::MODULUS || ! preg_match('/^[0-9]$/D', $prefix)) {
            return null;
        }

        $provider = match ($customer->provider) {
            'rainlab.user' => '1',
            'lovata.buddies' => '2',
            default => null,
        };
        if ($provider === null) {
            return null;
        }

        // The multiplier is coprime to 10^10, so each supported ID maps to a distinct number.
        $value = ($customer->id * 15_485_863 + 32_452_843) % self::MODULUS;
        $number = $prefix.$provider.sprintf('%010d', $value);
        $serial = Uuid::uuid5(Uuid::NAMESPACE_URL, 'urn:customercards:'.$number);

        return new Card($serial->toString(), $number);
    }
}
