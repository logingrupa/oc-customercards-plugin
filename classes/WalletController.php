<?php

declare(strict_types=1);

namespace Logingrupa\CustomerCards\Classes;

use Illuminate\Http\Request;
use Logingrupa\CustomerCards\Classes\Wallet\ApplePass;
use Logingrupa\CustomerCards\Classes\Wallet\GooglePass;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class WalletController
{
    public function __invoke(Request $request, CustomerProvider $customers, CardStore $store, ApplePass $apple, GooglePass $google): Response
    {
        $card = $store->current($customers);
        if (! $card) {
            return new Response('', 403);
        }
        try {
            if ($request->routeIs('customercards.apple') && $apple->available()) {
                return new Response($apple->issue($card), 200, ['Content-Type' => 'application/vnd.apple.pkpass', 'Content-Disposition' => 'attachment; filename="member.pkpass"']);
            }
            if ($request->routeIs('customercards.google') && $google->available()) {
                return new Response('', 302, ['Location' => $google->issue($card)]);
            }
        } catch (Throwable) {
            return new Response('', 503);
        }

        return new Response('', 404);
    }
}
