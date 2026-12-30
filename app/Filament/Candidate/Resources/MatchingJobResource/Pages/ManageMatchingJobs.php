<?php

namespace App\Filament\Candidate\Resources\MatchingJobResource\Pages;

use App\Filament\Candidate\Pages\AutoApplySettings;
use App\Filament\Candidate\Resources\MatchingJobResource;
use App\Filament\Candidate\Resources\TrackerResource;
use Filament\Actions;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Builder;

class ManageMatchingJobs extends ManageRecords
{
    protected static string $resource = MatchingJobResource::class;

    protected static ?string $title = 'Jobs for me';

    public function getSubheading(): ?string
    {
        return 'Every open advert in the fields and job titles you chose, and where each one stands for you.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('tracker')
                ->label('Job tracker')
                ->icon('heroicon-o-clipboard-document-list')
                ->color('gray')
                ->url(TrackerResource::getUrl()),
            Actions\Action::make('settings')
                ->label('What I am looking for')
                ->icon('heroicon-o-cog-6-tooth')
                ->color('gray')
                ->url(AutoApplySettings::getUrl()),
        ];
    }

    public function getTabs(): array
    {
        return [
            'to_apply' => Tab::make('To apply')->modifyQueryUsing(fn (Builder $query) => MatchingJobResource::toApply($query)),
            'applied' => Tab::make('Applied')->modifyQueryUsing(fn (Builder $query) => MatchingJobResource::applied($query)),
            'aside' => Tab::make('Not interested')->modifyQueryUsing(fn (Builder $query) => MatchingJobResource::aside($query)),
            'all' => Tab::make('All'),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'to_apply';
    }
}
