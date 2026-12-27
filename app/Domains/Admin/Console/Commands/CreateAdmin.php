<?php

namespace App\Domains\Admin\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

use function Laravel\Prompts\password;

/** Create (or promote) an admin account without seeding well-known logins. */
class CreateAdmin extends Command
{
    protected $signature = 'admin:create {email} {--name=Admin}';

    protected $description = 'Create an admin user, or reset the password of an existing one';

    public function handle(): int
    {
        $pass = password('Password (min 12 characters)');

        if (strlen($pass) < 12) {
            $this->error('Password must be at least 12 characters.');

            return self::FAILURE;
        }

        $user = User::updateOrCreate(
            ['email' => $this->argument('email')],
            ['name' => $this->option('name'), 'password' => $pass, 'role' => 'admin'],
        );

        $user->forceFill(['email_verified_at' => $user->email_verified_at ?? now()])->save();

        $this->info("Admin ready: {$user->email}");

        return self::SUCCESS;
    }
}
