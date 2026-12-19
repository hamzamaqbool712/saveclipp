<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class PromoteAdmin extends Command
{
    protected $signature = 'admin:promote {email : Existing user email} {--role=super_admin : Admin role to assign}';

    protected $description = 'Grant an existing VidDownloader user administrator access.';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();
        if (! $user) {
            $this->error('No user exists with that email.');

            return self::FAILURE;
        }

        $role = (string) $this->option('role');
        if (! array_key_exists($role, config('admin.roles', []))) {
            $this->error('Unknown admin role.');

            return self::FAILURE;
        }

        $user->update(['is_admin' => true, 'admin_role' => $role]);
        $this->info("{$user->email} is now a {$role}.");

        return self::SUCCESS;
    }
}
