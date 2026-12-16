<?php

declare(strict_types=1);

namespace Logingrupa\CustomerCards\Classes\Wallet;

use Firebase\JWT\JWT;
use Logingrupa\CustomerCards\Classes\Card;
use Logingrupa\CustomerCards\Classes\Settings;
use RuntimeException;

final class GooglePass
{
    public function available(): bool
    {
        return (bool) preg_match('/^\d+\.[\w.-]+$/D', Settings::get('google.class_id')) && Settings::file('google.credentials') !== null;
    }

    public function issue(Card $card): string
    {
        $credentials = json_decode(Settings::read('google.credentials'), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($credentials) || ! is_string($credentials['client_email'] ?? null) || ! is_string($credentials['private_key'] ?? null) || ! $this->available()) {
            throw new RuntimeException('Invalid credentials');
        }
        $class = Settings::get('google.class_id');
        $object = ['id' => explode('.', $class)[0].'.'.$card->serial, 'classId' => $class, 'state' => 'ACTIVE', 'accountId' => $card->number,
            'barcode' => ['type' => 'CODE_128', 'value' => $card->number, 'alternateText' => $card->number]];
        $jwt = JWT::encode(['iss' => $credentials['client_email'], 'aud' => 'google', 'typ' => 'savetowallet', 'iat' => time(), 'exp' => time() + 300, 'payload' => ['loyaltyObjects' => [$object]]], $credentials['private_key'], 'RS256');

        return 'https://pay.google.com/gp/v/save/'.$jwt;
    }
}
