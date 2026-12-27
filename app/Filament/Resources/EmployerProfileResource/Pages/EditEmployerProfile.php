<?php

namespace App\Filament\Resources\EmployerProfileResource\Pages;

use App\Domains\Admin\Services\AccountRemoval;
use App\Domains\Admin\Services\ApprovalService;
use App\Domains\Employer\Enums\VerificationStatus;
use App\Filament\Resources\EmployerProfileResource;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditEmployerProfile extends EditRecord
{
    protected static string $resource = EmployerProfileResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('verify')
                ->label('Verify')
                ->icon('heroicon-o-check-badge')
                ->color('success')
                ->requiresConfirmation()
                ->visible(fn (): bool => $this->getRecord()->verification_status !== VerificationStatus::Verified)
                ->action(function (): void {
                    app(ApprovalService::class)->approveEmployer(auth()->user(), $this->getRecord());
                    $this->refreshFormData(['verification_status', 'verified_at']);
                    Notification::make()->title('Employer verified')->success()->send();
                }),
            Actions\Action::make('reject')
                ->label('Reject')
                ->color('danger')
                ->requiresConfirmation()
                ->visible(fn (): bool => $this->getRecord()->verification_status !== VerificationStatus::Rejected)
                ->action(function (): void {
                    app(ApprovalService::class)->rejectEmployer(auth()->user(), $this->getRecord());
                    $this->refreshFormData(['verification_status', 'verified_at']);
                    Notification::make()->title('Employer rejected')->success()->send();
                }),
            Actions\DeleteAction::make()
                ->modalDescription('Deletes the employer, their job posts and the applications to them. Their live listings are closed. The sign-in account is kept.')
                ->using(function (): bool {
                    app(AccountRemoval::class)->deleteEmployer(auth()->user(), $this->getRecord());

                    return true;
                }),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // A status picked in the form keeps verified_at honest.
        $status = $data['verification_status'] ?? null;
        $current = $this->getRecord()->verification_status->value;

        if ($status !== null && $status !== $current) {
            $data['verified_at'] = $status === VerificationStatus::Verified->value ? now() : null;
        }

        return $data;
    }
}
