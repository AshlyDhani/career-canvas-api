<?php

namespace App\Filament\Resources\JobPostResource\Pages;

use App\Domains\Employer\Enums\JobPostStatus;
use App\Domains\Employer\Models\JobPost;
use App\Filament\Resources\JobPostResource;
use Filament\Actions;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListJobPosts extends ListRecords
{
    protected static string $resource = JobPostResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('Add job post'),
        ];
    }

    public function getTabs(): array
    {
        $status = fn (JobPostStatus $status) => fn (Builder $query) => $query->where('status', $status->value);
        $pending = JobPost::where('status', JobPostStatus::Pending->value)->count();

        return [
            'all' => Tab::make('All'),
            'pending' => Tab::make('Awaiting review')
                ->modifyQueryUsing($status(JobPostStatus::Pending))
                ->badge($pending ?: null)
                ->badgeColor('warning'),
            'live' => Tab::make('Live')->modifyQueryUsing($status(JobPostStatus::Live)),
            'draft' => Tab::make('Drafts')->modifyQueryUsing($status(JobPostStatus::Draft)),
            'ended' => Tab::make('Closed or expired')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', [JobPostStatus::Closed->value, JobPostStatus::Expired->value])),
        ];
    }
}
