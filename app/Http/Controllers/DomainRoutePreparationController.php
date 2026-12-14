<?php

namespace App\Http\Controllers;

use App\Tenancy\DomainRoutePreparation;
use Illuminate\Http\Request;

final class DomainRoutePreparationController
{
    public function __invoke(Request $request, DomainRoutePreparation $preparation)
    {
        $proof = $preparation->proof(strtolower($request->getHost()));
        return response($proof ?? 'Not found', $proof ? 200 : 404, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
