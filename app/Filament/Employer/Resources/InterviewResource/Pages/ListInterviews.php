<?php

namespace App\Filament\Employer\Resources\InterviewResource\Pages;

use App\Filament\Employer\Resources\InterviewResource;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListInterviews extends ListRecords
{
    protected static string $resource = InterviewResource::class;

    public function getTabs(): array
    {
        return [
            'upcoming' => Tab::make('Upcoming')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('scheduled_at', '>=', now()->startOfDay())->where('outcome', 'scheduled')),
            'past' => Tab::make('Past')
                ->modifyQueryUsing(fn (Builder $query) => $query->where(fn (Builder $q) => $q
                    ->where('scheduled_at', '<', now()->startOfDay())
                    ->orWhere('outcome', '!=', 'scheduled'))),
            'all' => Tab::make('All'),
        ];
    }
}
