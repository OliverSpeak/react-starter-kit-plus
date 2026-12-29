<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\User;
use App\Notifications\EmailAddressChanged;
use Illuminate\Container\Attributes\CurrentUser;
/* @chisel-email-verification */
use Illuminate\Contracts\Auth\MustVerifyEmail;
/* @end-chisel-email-verification */
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/profile', [
            /* @chisel-email-verification */
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            /* @end-chisel-email-verification */
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Update the user's profile information. The previous address is told when the email changes.
     */
    public function update(ProfileUpdateRequest $request, #[CurrentUser] User $user): RedirectResponse
    {
        $previousEmail = $user->email;

        $user->fill([
            'name' => $request->validated('name'),
            'email' => $request->validated('email'),
        ]);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        DB::transaction(function () use ($user): void {
            $user->save();

            if ($user->wasChanged('email')) {
                // save() skips a null that was already null, which would keep a verification of the old address that
                // finished after this user was loaded.
                User::query()->whereKey($user->getKey())->update(['email_verified_at' => null]);
            }
        });

        if ($user->wasChanged('email')) {
            Notification::route('mail', $previousEmail)->notify(new EmailAddressChanged);

            /* @chisel-email-verification */
            $user->sendEmailVerificationNotification();
            /* @end-chisel-email-verification */
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request, #[CurrentUser] User $user): RedirectResponse
    {
        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        Inertia::clearHistory();

        return redirect('/');
    }
}
