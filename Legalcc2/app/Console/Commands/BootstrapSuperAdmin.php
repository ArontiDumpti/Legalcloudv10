<?php

namespace App\Console\Commands;

use App\Models\SuperAdmin;
use Illuminate\Console\Command;

class BootstrapSuperAdmin extends Command
{
    protected $signature = 'legalcloud:bootstrap-superadmin {email} {--name=Super Admin}';

    protected $description = 'Create or reset the platform super administrator account';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $name = trim((string) $this->option('name'));
        $password = (string) $this->secret('Super admin password (minimum 12 characters)');

        if ($name === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 12) {
            $this->error('Name, valid email, and a 12-character password are required.');

            return self::FAILURE;
        }

        $admin = SuperAdmin::query()->updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => $password,
                'status' => 'active',
            ],
        );

        $this->info("Super admin '{$admin->email}' ready.");
        $this->comment('Sign in from the home page. The platform opens only for this account.');

        return self::SUCCESS;
    }
}
