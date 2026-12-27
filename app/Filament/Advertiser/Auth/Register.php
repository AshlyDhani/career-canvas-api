<?php

namespace App\Filament\Advertiser\Auth;

use App\Domains\Shared\Enums\Role;
use Filament\Pages\Auth\Register as BaseRegister;

/** Sign-up on the advertiser panel: always an advertiser account, whatever the form sends. */
class Register extends BaseRegister
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeRegister(array $data): array
    {
        $data['role'] = Role::Advertiser->value;

        return $data;
    }
}
