<?php

namespace App\Filament\Resources\JobPostResource\Pages;

use App\Domains\Admin\Services\ApprovalService;
use App\Domains\Employer\Enums\JobPostStatus;
use App\Filament\Resources\JobPostResource;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditJobPost extends EditRecord
{
    protected static string $resource = JobPostResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('approve')
                ->label('Approve and publish')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->requiresConfirmation()
                ->modalDescription('The job goes live on the site now and stays up for '.ApprovalService::LIVE_DAYS.' days. Unsaved changes on this page are not included: save first.')
                ->visible(fn (): bool => ! $this->getRecord()->trashed() && $this->getRecord()->status === JobPostStatus::Pending)
                ->action(function (): void {
                    app(ApprovalService::class)->approveJob(auth()->user(), $this->getRecord());
                    $this->refreshFormData(['status', 'published_at', 'expires_at']);
                    Notification::make()->title('Job approved and published')->success()->send();
                }),
            Actions\Action::make('reject')
                ->label(fn (): string => $this->getRecord()->status === JobPostStatus::Live ? 'Unpublish' : 'Reject')
                ->color('danger')
                ->requiresConfirmation()
                ->modalDescription('The post goes back to the employer as a draft and comes off the site.')
                ->visible(fn (): bool => ! $this->getRecord()->trashed() && in_array($this->getRecord()->status, [JobPostStatus::Pending, JobPostStatus::Live], true))
                ->action(function (): void {
                    app(ApprovalService::class)->rejectJob(auth()->user(), $this->getRecord());
                    $this->refreshFormData(['status', 'published_at', 'expires_at']);
                    Notification::make()->title('Job sent back to draft')->success()->send();
                }),
            Actions\Action::make('view_on_site')
                ->label('View on site')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(fn (): ?string => JobPostResource::publicUrl($this->getRecord()), shouldOpenInNewTab: true)
                ->visible(fn (): bool => JobPostResource::publicUrl($this->getRecord()) !== null),
            Actions\DeleteAction::make(),
            Actions\RestoreAction::make(),
            Actions\ForceDeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return JobPostResource::withLiveDates($data, $this->getRecord());
    }

    protected function afterSave(): void
    {
        $this->refreshFormData(['slug', 'published_at', 'expires_at']);
    }
}
