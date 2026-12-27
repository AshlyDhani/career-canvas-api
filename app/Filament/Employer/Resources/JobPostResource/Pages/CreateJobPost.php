<?php

namespace App\Filament\Employer\Resources\JobPostResource\Pages;

use App\Domains\Employer\Enums\JobPostStatus;
use App\Domains\Employer\Models\JobPost;
use App\Filament\Employer\Resources\JobPostResource;
use App\Filament\Support\Panels;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Str;

class CreateJobPost extends CreateRecord
{
    protected static string $resource = JobPostResource::class;

    protected static ?string $title = 'Post a job';

    protected static bool $canCreateAnother = false;

    /** Set by the "Save and submit" button. */
    public bool $submitAfterCreate = false;

    protected function getFormActions(): array
    {
        return [
            Action::make('createAndSubmit')
                ->label('Save and submit for review')
                ->action(function (): void {
                    $this->submitAfterCreate = true;
                    $this->create();
                }),
            $this->getCreateFormAction()->label('Save as draft')->color('gray'),
            $this->getCancelFormAction(),
        ];
    }

    /**
     * The owner, the address and the status are set here, never taken from the form.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $base = Str::slug(Str::limit((string) $data['title'], 120, '')) ?: 'job';

        do {
            $slug = $base.'-'.Str::lower(Str::random(6));
        } while (JobPost::withTrashed()->where('slug', $slug)->exists());

        $data['employer_profile_id'] = Panels::employerProfileId();
        $data['slug'] = $slug;
        $data['status'] = JobPostStatus::Draft->value;
        $data['is_featured'] = false;

        return $data;
    }

    protected function afterCreate(): void
    {
        if ($this->submitAfterCreate) {
            JobPostResource::submit($this->getRecord());
        }
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return $this->submitAfterCreate ? 'Job saved and submitted for review' : 'Job saved as a draft';
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
