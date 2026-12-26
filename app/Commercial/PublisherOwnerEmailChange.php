<?php

namespace App\Commercial;

use App\Editorial\OwnerAccounts;
use App\Models\{CustomerAccount,Organisation,PlatformAudit,User,Website};
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\{DB,Hash,Log,Mail,Password};
use Illuminate\Validation\ValidationException;

/**
 * Verified address correction for the SAME commercial customer and newsroom owner.
 * Never creates, merges, reallocates or transfers a customer or publisher.
 */
final class PublisherOwnerEmailChange
{
    private const PURPOSE = 'email_change';
    private const MINUTES = 15;

    private function reject(string $message, string $field = 'new_owner_email'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    /** Caller holds the transaction; check the same identities on both steps. */
    private function identities(Organisation $organisation, int $website, int $ownerId, User $actor, string $password, string $email): array
    {
        abort_if(config('remote.mode'), 404);
        $admin = User::lockForUpdate()->findOrFail($actor->id);
        abort_unless($admin->role === 'platform_admin' && !$admin->suspended_at
            && (int) $admin->session_version === (int) $actor->session_version, 403);
        if (!Hash::check($password, $admin->password)) {
            $this->reject('Enter your current administrator password.', 'password');
        }

        $org = Organisation::lockForUpdate()->findOrFail($organisation->id);
        $site = $org->websites()->whereNull('remote_server_id')->lockForUpdate()->findOrFail($website);
        $member = $site->members()->wherePivot('role', 'owner')->where('users.id', $ownerId)->firstOrFail();
        $owner = User::lockForUpdate()->findOrFail($member->id);
        $customerId = DB::table('customer_organisations')->where('organisation_id', $org->id)->value('customer_account_id');
        $customer = $customerId ? CustomerAccount::lockForUpdate()->find($customerId) : null;

        if (!$customer || !$customer->active || $customer->setup_hash !== null
            || $owner->role !== 'editor' || $owner->suspended_at
            || mb_strtolower($customer->email) !== mb_strtolower($owner->email)) {
            $this->reject('Select an active local owner whose login matches the established customer account. Pending setup or mismatched ownership requires review.');
        }
        if (DB::table('customer_organisations')->where('customer_account_id', $customer->id)->count() !== 1
            || DB::table('website_members')->join('websites', 'websites.id', '=', 'website_members.website_id')
                ->where('website_members.user_id', $owner->id)->where('websites.organisation_id', '!=', $org->id)->exists()) {
            $this->reject('This identity is shared with another publisher. Review the account-wide impact before changing its email.');
        }
        if (mb_strtolower($customer->email) === $email
            || CustomerAccount::whereRaw('LOWER(email) = ?', [$email])->where('id', '!=', $customer->id)->exists()
            || User::whereRaw('LOWER(email) = ?', [$email])->where('id', '!=', $owner->id)->exists()) {
            $this->reject('Enter a different email address that is not already assigned to another account.');
        }
        return [$site, $owner, $customer, $admin];
    }

    private function digest(string $code, Website $site, User $owner, CustomerAccount $customer, User $admin, string $email): string
    {
        // No clear-text code or pending email is stored. A change to any bound identity or
        // session version invalidates the challenge, even if the token row has not been removed.
        return hash('sha256', json_encode([
            self::PURPOSE, $code, (int) $site->id, (int) $owner->id, $owner->email, (int) $owner->session_version,
            (int) $customer->id, $customer->email, (int) $customer->session_version,
            (int) $admin->id, (int) $admin->session_version, $email,
        ], JSON_THROW_ON_ERROR));
    }

    private function audit(string $action, Website $site, User $owner, CustomerAccount $customer, User $admin, string $reason): void
    {
        PlatformAudit::create([
            'user_id' => $admin->id, 'action' => $action, 'subject_type' => 'User', 'subject_id' => $owner->id,
            'details' => ['website_id' => $site->id, 'organisation_id' => $site->organisation_id,
                'customer_id' => $customer->id, 'reason' => $reason],
        ]);
    }

    public function begin(Organisation $org, int $website, int $ownerId, User $actor, string $password, string $email, string $reason): void
    {
        if (!CustomerSecurity::mailAvailable()) {
            $this->reject('Configure a working platform mail transport before verifying the new address.');
        }
        $code = bin2hex(random_bytes(32));
        [$customerId, $digest, $domain] = DB::transaction(function () use ($org, $website, $ownerId, $actor, $password, $email, $reason, $code) {
            [$site, $owner, $customer, $admin] = $this->identities($org, $website, $ownerId, $actor, $password, $email);
            $token = DB::table('customer_security_tokens')->where('customer_account_id', $customer->id)->where('purpose', self::PURPOSE);
            $previous = $token->first();
            if ($previous && strtotime($previous->expires_at) > now()->addMinutes(self::MINUTES - 1)->timestamp) {
                $this->reject('Wait one minute before requesting another email-change code.');
            }
            $digest = $this->digest($code, $site, $owner, $customer, $admin, $email);
            DB::table('customer_security_tokens')->updateOrInsert(
                ['customer_account_id' => $customer->id, 'purpose' => self::PURPOSE],
                ['digest' => $digest, 'expires_at' => now()->addMinutes(self::MINUTES)]
            );
            $this->audit('owner.email_change_requested', $site, $owner, $customer, $admin, $reason);
            return [$customer->id, $digest, $site->domain];
        }, 3);

        try {
            Mail::raw("A verified change of the existing owner sign-in email has been requested for {$domain}.\n"
                ."Verification code: {$code}\nThis single-use code expires in 15 minutes. "
                .'Provide it only to the authorised platform administrator handling your requested email change. If unexpected, do not share it.',
                fn ($message) => $message->to($email)->subject('Verify your new publisher email'));
        } catch (\Throwable $error) {
            DB::table('customer_security_tokens')->where('customer_account_id', $customerId)
                ->where('purpose', self::PURPOSE)->where('digest', $digest)->delete();
            Log::warning('Publisher email-change delivery failed', ['website_id' => $website, 'exception' => get_class($error)]);
            $this->reject('The verification email could not be sent. Check platform mail settings and try again.');
        }
    }

    public function complete(Organisation $org, int $website, int $ownerId, User $actor, string $password, string $email, string $code, string $reason): void
    {
        try {
            [$oldEmail, $domain] = DB::transaction(function () use ($org, $website, $ownerId, $actor, $password, $email, $code, $reason) {
                [$site, $owner, $customer, $admin] = $this->identities($org, $website, $ownerId, $actor, $password, $email);
                $token = DB::table('customer_security_tokens')->where('customer_account_id', $customer->id)
                    ->where('purpose', self::PURPOSE)->where('expires_at', '>', now())->lockForUpdate()->first();
                if (!$token || !hash_equals($token->digest, $this->digest($code, $site, $owner, $customer, $admin, $email))) {
                    $this->reject('Invalid or expired verification code, or the account changed. Request a new code.', 'email_change_code');
                }

                $oldEmail = $customer->email;
                // Rotate both session versions and remove outstanding reset/setup/verification tokens.
                // This is the same person, not a transfer: passwords, MFA, IDs, services and billing remain unchanged.
                app(OwnerAccounts::class)->revoke($owner);
                DB::table('customer_security_tokens')->where('customer_account_id', $customer->id)->delete();
                $owner->forceFill(['email' => $email])->save();
                Password::broker('users')->deleteToken($owner);
                $customer->forceFill([
                    'email' => $email, 'verification_required' => true, 'email_verified_at' => now(),
                    'session_version' => $customer->session_version + 1,
                ])->save();
                $this->audit('owner.email_change_verified', $site, $owner, $customer, $admin, $reason);
                return [$oldEmail, $site->domain];
            }, 3);
        } catch (UniqueConstraintViolationException $error) {
            $this->reject('The email is no longer available. No account was changed.');
        }

        // An unavailable old mailbox must not undo a committed, verified change.
        try {
            Mail::raw("The existing sign-in email for {$domain} was changed after verification. "
                .'Previous sessions were revoked. If you did not authorise this, contact the platform operator immediately.',
                fn ($message) => $message->to($oldEmail)->subject('Publisher email changed'));
        } catch (\Throwable $error) {
            Log::warning('Publisher email-change notification unavailable', ['website_id' => $website, 'exception' => get_class($error)]);
        }
    }
}
