<?php

namespace App\Commercial;

use App\Editorial\OwnerAccounts;
use App\Models\CustomerAccount;
use App\Models\PlatformAudit;
use App\Models\User;
use App\Models\Website;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** The existing organisation link is the commercial ownership boundary. */
final class PublisherCustomerAccounts
{
    public function linked(Website $site): ?CustomerAccount
    {
        $id = DB::table('customer_organisations')->where('organisation_id', $site->organisation_id)->value('customer_account_id');
        return $id ? CustomerAccount::find($id) : null;
    }

    /** Recognise an established owner for email recovery, never for commercial authentication. */
    public function matchesNewsroomPassword(CustomerAccount $customer, string $password): bool
    {
        if (!$customer->active || $customer->setup_hash !== null) {
            return false;
        }

        $owner = User::whereRaw('LOWER(email) = ?', [strtolower($customer->email)])
            ->where('role', 'editor')
            ->whereNull('suspended_at')
            ->where('password_setup_pending', false)
            ->where('must_change_password', false)
            ->whereExists(function ($query) use ($customer) {
                $query->selectRaw('1')->from('website_members')
                    ->join('websites', 'websites.id', '=', 'website_members.website_id')
                    ->whereColumn('website_members.user_id', 'users.id')
                    ->where('website_members.role', 'owner')
                    ->where('websites.active', true)
                    ->whereNull('websites.remote_server_id')
                    ->whereIn('websites.organisation_id', app(CustomerAccess::class)->organisations($customer->id));
            })->first();

        return $owner !== null && Hash::check($password, $owner->password);
    }

    /** Caller holds the organisation lock (or is creating it in the same transaction). */
    public function assign(Website $site, string $name, string $email, ?CustomerAccount $expected = null): CustomerAccount
    {
        abort_if(config('remote.mode'), 404);
        $email = strtolower(trim($email));
        $linked = $this->linked($site);
        if (($linked && strtolower($linked->email) !== $email)
            || ($expected && strtolower($expected->email) !== $email)) {
            throw ValidationException::withMessages(['owner_email' => 'This publisher has a different commercial account. Review ownership before assigning another email.']);
        }
        // Do not overwrite an existing customer's password, security settings or email.
        $account = CustomerAccount::whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first();
        if ($expected && (!$account || $account->id !== $expected->id)) {
            throw ValidationException::withMessages(['owner_email' => 'Use the customer email from the approved order.']);
        }
        if (!$account) {
            $account = CustomerAccount::create(['name' => mb_substr($name, 0, 150), 'email' => $email,
                'password' => Str::random(64)]);
            $account->forceFill(['verification_required' => true])->save();
        }
        if ($linked && $linked->id !== $account->id) {
            throw ValidationException::withMessages(['owner_email' => 'The publisher is already assigned to another customer.']);
        }
        if (!$linked) {
            DB::table('customer_organisations')->insert(['customer_account_id' => $account->id, 'organisation_id' => $site->organisation_id]);
            if (Auth::guard('platform')->id()) {
                PlatformAudit::create(['user_id' => Auth::guard('platform')->id(), 'action' => 'customer.publisher_linked',
                    'subject_type' => 'Website', 'subject_id' => $site->id,
                    'details' => ['customer_id' => $account->id, 'organisation_id' => $site->organisation_id]]);
            }
        }
        if ($account->active && $account->setup_hash === null && !CustomerSecurity::verified($account)) {
            $id = $account->id;
            DB::afterCommit(function () use ($id) {
                try {
                    if ($fresh = CustomerAccount::find($id)) {
                        app(CustomerSecurity::class)->issue($fresh, 'verify');
                    }
                } catch (\Throwable $error) {
                    \Illuminate\Support\Facades\Log::warning('Customer verification invitation needs retry', ['customer_id' => $id, 'exception' => get_class($error)]);
                }
            });
        }
        return $account;
    }

    /** Reuse only an owner already proven by a commercial organisation link. */
    public function createOwner(Website $site, array $data, CustomerAccount $account): User
    {
        $email = strtolower(trim($data['owner_email']));
        if ($email !== strtolower($account->email)) {
            throw ValidationException::withMessages(['owner_email' => 'The publisher owner must use the linked customer email.']);
        }
        $existing = User::whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first();
        if (!$existing) {
            return app(OwnerAccounts::class)->create($site, array_replace($data, ['owner_email' => $email]));
        }
        $knownOwner = DB::table('website_members')->join('websites', 'websites.id', '=', 'website_members.website_id')
            ->where('website_members.user_id', $existing->id)->where('website_members.role', 'owner')
            ->whereIn('websites.organisation_id', app(CustomerAccess::class)->organisations($account->id))->exists();
        if (!$knownOwner || $existing->role !== 'editor' || $existing->suspended_at || ($data['password_setup'] ?? 'email') === 'manual') {
            throw ValidationException::withMessages(['owner_email' => 'Existing newsroom identity requires ownership review; its credentials will not be replaced.']);
        }
        $site->members()->attach($existing->id, ['role' => 'owner']);
        return $existing;
    }

    /** Correct an invitation typo before an unverified customer has acquired other services. */
    public function correctUnverifiedEmail(Website $site, CustomerAccount $linked, string $name, string $email): void
    {
        $account = CustomerAccount::lockForUpdate()->findOrFail($linked->id);
        if (CustomerSecurity::verified($account) || $account->setup_hash !== null
            || DB::table('customer_organisations')->where('customer_account_id', $account->id)->count() !== 1
            || DB::table('customer_allocations')->where('customer_account_id', $account->id)->exists()
            || DB::table('commercial_orders')->where('customer_account_id', $account->id)->exists()
            || DB::table('hosting_autopay_mandates')->where('customer_account_id', $account->id)->exists()
            || CustomerAccount::whereRaw('LOWER(email) = ?', [$email])->where('id', '!=', $account->id)->exists()) {
            throw ValidationException::withMessages(['owner_email' => 'This is an established commercial account. Use Verified owner email change for the same owner; changing to a different owner requires verified ownership transfer.']);
        }
        DB::table('customer_security_tokens')->where('customer_account_id', $account->id)->delete();
        $account->forceFill(['email' => $email, 'name' => mb_substr($name, 0, 150), 'password' => Str::random(64),
            'email_verified_at' => null, 'session_version' => $account->session_version + 1])->save();
        $id = $account->id;
        DB::afterCommit(function () use ($id) {
            try {
                if ($fresh = CustomerAccount::find($id)) {
                    app(CustomerSecurity::class)->issue($fresh, 'verify');
                }
            } catch (\Throwable $error) {
                \Illuminate\Support\Facades\Log::warning('Customer verification invitation needs retry', ['customer_id' => $id, 'exception' => get_class($error)]);
            }
        });
    }

    /** Existing publisher: never grant billing access based on email alone outside explicit operator consent. */
    public function linkExisting(Website $site, User $owner): CustomerAccount
    {
        if ($site->remote_server_id || !$site->members()->wherePivot('role', 'owner')->where('users.id', $owner->id)->exists()
            || $owner->suspended_at || $owner->role !== 'editor') {
            throw ValidationException::withMessages(['owner_email' => 'Select an active local publisher owner.']);
        }
        return $this->assign($site, $owner->name, $owner->email);
    }
}
