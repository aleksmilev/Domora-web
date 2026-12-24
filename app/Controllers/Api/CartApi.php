<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\TooManyRequestsException;
use App\Services\CartQuote;

final class CartApi
{
    public function __construct(
        private CartQuote $cartQuote,
        private RateLimiter $limiter,
    ) {
    }

    public function quote(Request $request): Response
    {
        $ipKey = RateLimiter::ipKey($request->ip());
        if (!$this->limiter->hit('quote:ip:' . $ipKey . ':1m', 60, 60)) {
            throw new TooManyRequestsException();
        }

        $json = $request->json();
        $items = CartQuote::normalizeItems($json['items'] ?? null);
        $quote = $this->cartQuote->quote($items);

        return Response::ok($quote)->withHeader('Cache-Control', 'no-store');
    }
}
