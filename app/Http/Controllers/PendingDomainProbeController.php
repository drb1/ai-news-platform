<?php

namespace App\Http\Controllers;

use App\Tenancy\PendingDomainProbe;
use Illuminate\Http\Request;

final class PendingDomainProbeController
{
    public function __invoke(Request $request, PendingDomainProbe $probe)
    {
        $proof = $probe->proof(strtolower($request->getHost()));
        return response($proof ?? 'Not found', $proof === null ? 404 : 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
