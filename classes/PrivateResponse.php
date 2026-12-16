<?php

declare(strict_types=1);

namespace Logingrupa\CustomerCards\Classes;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class PrivateResponse
{
    public const FLAG = 'customercards.private';

    /** @param Closure(Request):Response $next */
    public function handle(Request $request, Closure $next, string $scope = 'page'): Response
    {
        $response = $next($request);
        if ($scope === 'wallet' || $request->attributes->get(self::FLAG) === true) {
            $response->headers->set('Cache-Control', 'private, no-store');
            $response->setVary('Cookie', false);
            $response->headers->set('Referrer-Policy', 'no-referrer');
            $response->headers->set('X-Robots-Tag', 'noindex');
        }

        return $response;
    }
}
