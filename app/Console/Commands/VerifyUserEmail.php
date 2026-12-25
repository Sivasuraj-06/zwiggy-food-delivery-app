<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class VerifyUserEmail extends Command
{
    protected $signature = 'user:verify {email : The account to mark as verified}';

    protected $description = 'Mark a user\'s email address as verified (for when outgoing mail is not configured yet).';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('No user with that email.');

            return self::FAILURE;
        }

        if ($user->hasVerifiedEmail()) {
            $this->info("{$user->email} was already verified.");

            return self::SUCCESS;
        }

        $user->markEmailAsVerified();
        $this->info("{$user->email} is now verified.");

        return self::SUCCESS;
    }
}
