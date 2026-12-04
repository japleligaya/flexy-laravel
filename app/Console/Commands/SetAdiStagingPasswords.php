<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final class SetAdiStagingPasswords extends Command
{
    protected $signature = 'payroll:adi-staging-password {account : work or employee}';

    protected $description = 'Set a dedicated ADI staging account password using hidden input';

    public function handle(): int
    {
        $role = match ($this->argument('account')) {
            'work' => 'adi_work',
            'employee' => 'employee',
            default => null,
        };
        if ($role === null || ! $this->input->isInteractive()) {
            $this->error('Use work or employee in an interactive terminal.');

            return self::FAILURE;
        }

        $email = 'adi-'.$this->argument('account').'@example.com';
        $user = User::where('email', $email)->where('role', $role)->first();
        if (! $user || ($role === 'employee') !== ($user->employee_id !== null)) {
            $this->error('The expected ADI staging account and scope are required.');

            return self::FAILURE;
        }

        $password = $this->secret('New password (16–72 bytes)', false);
        $confirmation = $this->secret('Confirm new password', false);
        if (! is_string($password) || strlen($password) < 16 || strlen($password) > 72 || $password !== $confirmation) {
            $this->error('Use a matching password of 16–72 bytes.');

            return self::FAILURE;
        }

        $hash = Hash::make($password);
        unset($password, $confirmation);
        DB::transaction(function () use ($user, $hash) {
            $current = User::whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($current->role === $user->role && $current->employee_id === $user->employee_id
                && $current->email === $user->email, 409);
            $current->forceFill(['password' => $hash])->save();
            DB::table('agent_integration_tokens')->where('user_id', $current->getKey())
                ->whereNull('revoked_at')->update(['revoked_at' => now()->timestamp]);
        });
        $this->info("Password updated for {$email}.");

        return self::SUCCESS;
    }
}
