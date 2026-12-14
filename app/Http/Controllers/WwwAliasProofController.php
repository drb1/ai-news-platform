<?php

namespace App\Http\Controllers;

use App\Tenancy\VerifiedWwwAlias;
use Illuminate\Http\Request;

final class WwwAliasProofController
{
    public function __invoke(Request $request, VerifiedWwwAlias $aliases)
    {
        $proof = $aliases->proof(strtolower($request->getHost()));
        return response($proof ?? 'Not found', $proof ? 200 : 404, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
