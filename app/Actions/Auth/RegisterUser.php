<?php

namespace App\Actions\Auth;

use App\Actions\Organizations\CreateOrganization;
use App\Models\DocumentShare;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\DB;

class RegisterUser
{
    public function __construct(private readonly CreateOrganization $createOrganization) {}

    /**
     * @param  array{name: string, email: string, password: string, account_type?: string, organization_name?: ?string, locale?: string}  $data
     */
    public function handle(array $data): User
    {
        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => strtolower($data['email']),
                'password' => $data['password'],
                'locale' => $data['locale'] ?? 'en',
                'onboarding' => ['account_type' => $data['account_type'] ?? 'personal', 'steps' => []],
            ]);
            $user->assignRole('user');

            $isBusiness = ($data['account_type'] ?? 'personal') === 'business';
            $this->createOrganization->handle(
                $user,
                $isBusiness && ! empty($data['organization_name'])
                    ? $data['organization_name']
                    : __('app.personal_workspace', ['name' => strtok($data['name'], ' ')]),
                $isBusiness ? 'business' : 'personal',
            );

            // Shares sent to this email before the account existed become real shares.
            DocumentShare::query()
                ->whereNull('shared_with_user_id')
                ->where('invited_email', $user->email)
                ->update(['shared_with_user_id' => $user->getKey(), 'invited_email' => null]);

            return $user;
        });

        event(new Registered($user));

        return $user;
    }
}
