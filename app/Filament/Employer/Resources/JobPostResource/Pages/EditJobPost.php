<?php

namespace App\Filament\Employer\Resources\JobPostResource\Pages;

use App\Domains\Employer\Enums\JobPostStatus;
use App\Filament\Employer\Resources\ApplicationResource;
use App\Filament\Employer\Resources\JobPostResource;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditJobPost extends EditRecord
{
    protected static string $resource = JobPostResource::class;

    public function getSubheading(): ?string
    {
        return 'Status: '.JobPostResource::statusLabel($this->getRecord());
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('submit')
                ->label('Submit for review')
                ->icon('heroicon-o-paper-airplane')
                ->requiresConfirmation()
                ->modalDescription('We check each job before it goes live, usually within a working day. Save your changes first: unsaved edits are not included.')
                ->visible(fn (): bool => $this->getRecord()->status === JobPostStatus::Draft)
                ->action(function (): void {
                    JobPostResource::submit($this->getRecord());
                    Notification::make()->title('Job submitted for review')->success()->send();
                }),
            Actions\Action::make('applicants')
                ->label('Applicants')
                ->icon('heroicon-o-users')
                ->color('gray')
                ->url(fn (): string => ApplicationResource::getUrl('index', ['tableFilters' => ['job_post_id' => ['value' => $this->getRecord()->id]]])),
            Actions\Action::make('view_on_site')
                ->label('View on site')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(fn (): ?string => JobPostResource::publicUrl($this->getRecord()), shouldOpenInNewTab: true)
                ->visible(fn (): bool => JobPostResource::publicUrl($this->getRecord()) !== null),
            Actions\DeleteAction::make()
                ->modalDescription('The job comes off the site. Its applicants are kept but no longer shown.'),
        ];
    }
}
