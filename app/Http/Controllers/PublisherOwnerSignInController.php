<?php

namespace App\Http\Controllers;

use App\Commercial\CustomerAccess;
use App\Commercial\CustomerSecurity;
use App\Commercial\PublisherOwnerSignIn;
use App\Models\Website;
use App\Models\User;
use App\Models\PlatformAudit;
use App\Tenancy\CurrentSite;
use App\Tenancy\PlatformDomains;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class PublisherOwnerSignInController
{
    private function privateRedirect(string $url)
    {
        return redirect()->away($url)->withHeaders([
            'Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    public function start(Request $request)
    {
        abort_if(config('remote.mode'), 404);
        $site = app(CurrentSite::class)->get();
        $platform = (string) config('lnn.platform_host');
        abort_unless(PlatformDomains::validHost($platform) && $site->domain_verified_at && $site->active, 404);
        $destination = $request->query('destination', 'newsroom');
        abort_unless(in_array($destination, ['newsroom','management'], true), 422);
        $challenge = bin2hex(random_bytes(32));
        $request->session()->put('publisher_sso_challenge', [
            'value' => $challenge, 'website_id' => $site->id, 'hostname' => $site->domain,
            'expires' => now()->addMinutes(5)->timestamp, 'destination' => $destination,
        ]);
        return $this->privateRedirect('https://'.$platform.'/platform-admin/customer/publishers/'.$site->id.'/newsroom-sign-in?'.http_build_query(['challenge' => $challenge]));
    }

    public function authorizeOwner(Request $request, int $website, PublisherOwnerSignIn $sso)
    {
        abort_if(config('remote.mode'), 404);
        $customer = Auth::guard('customer')->user();
        abort_unless($customer && CustomerSecurity::sessionValid($request, $customer) && CustomerSecurity::mfaValid($request, $customer), 403);
        abort_unless(app(CustomerAccess::class)->sites($customer->id)->where('id', $website)->exists(), 404);
        $site = Website::findOrFail($website);
        $challenge = $request->query('challenge');
        abort_unless(PublisherOwnerSignIn::validToken($challenge), 403);
        $portalSession = $request->session()->get('publisher_sso_portal');
        if (!PublisherOwnerSignIn::validToken($portalSession)) {
            $portalSession = bin2hex(random_bytes(32));
            $request->session()->put('publisher_sso_portal', $portalSession);
        }
        $grant = $sso->issue($customer, $site, $challenge, $portalSession);
        return $this->privateRedirect('https://'.$site->domain.'/newsroom/customer-sign-in/complete?'.http_build_query(['grant' => $grant]));
    }

    public function complete(Request $request, PublisherOwnerSignIn $sso)
    {
        abort_if(config('remote.mode'), 404);
        $site = app(CurrentSite::class)->get();
        $state = $request->session()->get('publisher_sso_challenge');
        $token = $request->query('grant');
        abort_unless(is_array($state) && $state['website_id'] === $site->id && $state['hostname'] === $site->domain
            && $state['expires'] > now()->timestamp && PublisherOwnerSignIn::validToken($token), 403);
        $grant = $sso->consume($site, $token, $state['value']);
        abort_unless($grant, 403, 'Sign-in link expired or invalid. Return to your customer dashboard.');
        $owner = User::findOrFail($grant['user_id']);
        $existing = Auth::guard('web')->user();
        abort_if($existing && $existing->id !== $owner->id, 409, 'Sign out of the other newsroom account first.');
        $request->session()->forget('publisher_sso_challenge');
        Auth::guard('web')->login($owner, false);
        $request->session()->regenerate(true);
        $request->session()->put(['publisher_session_version'=>(int)$owner->session_version,'publisher_session_site'=>(int)$site->id]);
        $request->session()->put('publisher_customer_sso', array_intersect_key($grant, array_flip([
            'customer_id', 'customer_version', 'user_id', 'user_version', 'website_id', 'hostname', 'portal_session',
        ])));
        $owner->forceFill(['last_login_at' => now()])->save();
        PlatformAudit::create(['user_id' => $owner->id, 'action' => 'customer.newsroom_signed_in',
            'subject_type' => 'Website', 'subject_id' => $site->id,
            'details' => ['actor_kind' => 'customer', 'actor_id' => $grant['customer_id']]]);
        return $this->privateRedirect('https://'.$site->domain.($state['destination']==='management'?'/newsroom/website-management':'/newsroom'));
    }
}
