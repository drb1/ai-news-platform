<?php

namespace App\Http\Controllers;

use App\Commercial\PublisherOwnerEmailChange;
use App\Models\{Organisation,User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

final class PublisherOwnerEmailChangeController
{
    public function update(Request $request, Organisation $organisation, int $website, int $owner, PublisherOwnerEmailChange $change)
    {
        abort_if(config('remote.mode'), 404);
        $actor = Auth::guard('platform')->user();
        abort_unless($actor instanceof User, 403);
        $back = redirect()->route('platform.organisation', $organisation);
        $input = [];
        foreach (['new_owner_email', 'reason'] as $field) {
            $value = $request->input($field);
            if (is_string($value)) {
                $input[$field] = mb_substr($value, 0, $field === 'new_owner_email' ? 254 : 500);
            }
        }
        $form = $website.':'.$owner;
        try {
            $data = $request->validate([
                'action' => 'required|in:request,confirm',
                'new_owner_email' => 'required|email|max:254',
                'password' => 'required|string|max:1024',
                'reason' => 'required|string|max:500',
                'confirmed' => 'accepted',
                'email_change_code' => 'required_if:action,confirm|nullable|regex:/^[a-f0-9]{64}$/D',
            ]);
            $email = mb_strtolower(trim($data['new_owner_email']));
            if ($data['action'] === 'request') {
                $change->begin($organisation, $website, $owner, $actor, $data['password'], $email, $data['reason']);
                return $back->with('owner_email_change_form', $form)->withInput($input)
                    ->with('notice', 'Verification code sent to the new address. No account details have changed. Enter the code within 15 minutes.');
            }
            $change->complete($organisation, $website, $owner, $actor, $data['password'], $email, $data['email_change_code'], $data['reason']);
            return $back->with('notice', 'Owner and customer login email updated. Previous sessions were revoked; use the new email with your existing passwords and authenticator.');
        } catch (ValidationException $error) {
            // Do not redirect to a branding image or flash the password or one-time code.
            return $back->with('owner_email_change_form', $form)->withErrors($error->errors())->withInput($input);
        }
    }
}
