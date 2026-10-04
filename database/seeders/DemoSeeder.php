<?php

namespace Database\Seeders;

use App\Actions\Auth\RegisterUser;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Local development accounts. Never runs in production (see DatabaseSeeder).
 * Password for all demo accounts: "password1".
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $register = app(RegisterUser::class);

        if (! User::query()->where('email', 'admin@docspace.test')->exists()) {
            $admin = $register->handle([
                'name' => 'Super Admin', 'email' => 'admin@docspace.test', 'password' => 'password1',
                'account_type' => 'business', 'organization_name' => 'DocSpace HQ',
            ]);
            $admin->assignRole('super-admin');
            $admin->markEmailAsVerified();
        }

        foreach (['alex@docspace.test' => 'Alex Morgan', 'sam@docspace.test' => 'Sam Rivera'] as $email => $name) {
            if (! User::query()->where('email', $email)->exists()) {
                $register->handle(['name' => $name, 'email' => $email, 'password' => 'password1'])->markEmailAsVerified();
            }
        }
    }
}
