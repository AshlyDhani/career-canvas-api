<?php

namespace App\Filament\Auth;

use App\Domains\Shared\Enums\Role;
use App\Filament\Support\Panels;
use Filament\Facades\Filament;
use Filament\Pages\Auth\Register as BaseRegister;

/**
 * Sign-up on the employer and candidate panels. The account type comes from
 * the panel the form is on, never from the form itself.
 */
class Register extends BaseRegister
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeRegister(array $data): array
    {
        $data['role'] = Filament::getCurrentPanel()->getId() === Panels::EMPLOYER
            ? Role::Employer->value
            : Role::Candidate->value;

        return $data;
    }
}
