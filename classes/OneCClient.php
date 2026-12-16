<?php

declare(strict_types=1);

namespace Logingrupa\CustomerCards\Classes;

use Illuminate\Support\Facades\Http;
use RuntimeException;

final class OneCClient
{
    public function lookup(Customer $customer): ?string
    {
        if (! Settings::usesLinkedCards()) {
            return null;
        }
        $url = Settings::get('lookup_url');
        $token = trim(Settings::read('token_file'));
        if (! filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https' || parse_url($url, PHP_URL_USER) !== null || ! preg_match('/^[a-zA-Z0-9_-]{43,128}$/D', $token)) {
            throw new RuntimeException('Check lookup settings.');
        }
        if ($customer->firstName === '' || $customer->lastName === '' || ! filter_var($customer->email, FILTER_VALIDATE_EMAIL) || ! preg_match('/^\+?[\d ()-]+$/D', $customer->phone)) {
            return null;
        }
        $phone = preg_replace('/\D/', '', $customer->phone);
        if (! $phone || strlen($phone) < 7 || strlen($phone) > 15) {
            return null;
        }
        $response = Http::withToken($token)->acceptJson()->withoutRedirecting()->connectTimeout(4)->timeout(20)->post($url, [
            'firstName' => $customer->firstName, 'lastName' => $customer->lastName, 'email' => $customer->email, 'phone' => $phone,
        ]);
        if ($response->status() === 404) {
            return null;
        }
        $number = $response->json('number');
        if (! $response->ok() || ! is_string($number) || ! preg_match('/^[0-9]{4,20}$/D', $number)) {
            throw new RuntimeException('Lookup failed.');
        }

        return $number;
    }
}
