<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('staff:reset-two-factor {email : Email address of the staff account}')]
#[Description('Remove a staff member\'s Google Authenticator setup (e.g. lost phone) so they scan a new QR code at next sign-in')]
class ResetStaffTwoFactor extends Command
{
    public function handle(): int
    {
        $user = User::where('email', strtolower($this->argument('email')))->first();

        if (! $user) {
            $this->error('No account uses that email address.');

            return self::FAILURE;
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_used_step' => null,
        ])->save();
        $user->tokens()->where('abilities', 'like', '%"'.User::STAFF_TOKEN_ABILITY.'"%')->delete();

        $this->info("Authenticator removed for {$user->email}. They will scan a new QR code the next time they sign in to the dashboard.");

        return self::SUCCESS;
    }
}
