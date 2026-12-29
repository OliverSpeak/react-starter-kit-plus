<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    /**
     * Validate and reset the user's forgotten password.
     *
     * @param  array<string, string>  $input
     */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, [
            'password' => $this->passwordRules(),
        ])->validate();

        $user->forceFill([
            'password' => $input['password'],
        ])->save();

        /* @chisel-email-verification */
        /* @chisel-passkeys */
        // Until the email is verified, the passkeys may be someone else's. Two-factor stays on, since it can't sign
        // anyone in alone.
        if (! $user->hasVerifiedEmail()) {
            $user->passkeys()->delete();
        }
        /* @end-chisel-passkeys */
        /* @end-chisel-email-verification */
    }
}
