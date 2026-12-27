<?php

namespace App\Filament\Candidate\Widgets;

use App\Domains\Employer\Enums\ApplicationStatus;
use App\Domains\Employer\Models\ApplicationInterview;
use App\Filament\Candidate\Pages\MyProfile;
use App\Filament\Candidate\Resources\CvResource;
use App\Filament\Candidate\Resources\MyApplicationResource;
use App\Filament\Candidate\Resources\SavedJobResource;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;

/** A job seeker's numbers: applications, interviews, saved jobs and profile. */
class MyStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $pollingInterval = null;

    protected static bool $isLazy = false;

    protected function getStats(): array
    {
        $applications = MyApplicationResource::getEloquentQuery();
        $sent = (clone $applications)->count();
        $moving = (clone $applications)->whereIn('status', [
            ApplicationStatus::Shortlisted->value, ApplicationStatus::Interview->value, ApplicationStatus::Offer->value,
        ])->count();

        $interviews = ApplicationInterview::query()
            ->where('outcome', 'scheduled')
            ->where('scheduled_at', '>=', now())
            ->whereHas('application', fn (Builder $q) => $q->where('candidate_user_id', auth()->id() ?? 0))
            ->count();

        $complete = MyProfile::completeness(auth()->user()?->candidateProfile);
        $cvs = CvResource::getEloquentQuery()->count();

        return [
            Stat::make('Applications sent', number_format($sent))
                ->description($moving > 0 ? $moving.' shortlisted or further' : 'On this site')
                ->icon('heroicon-o-paper-airplane')
                ->color($moving > 0 ? 'success' : 'gray')
                ->url(MyApplicationResource::getUrl('index')),
            Stat::make('Upcoming interviews', number_format($interviews))
                ->description($interviews > 0 ? 'Open the application for the details' : 'None booked')
                ->icon('heroicon-o-calendar-days')
                ->color($interviews > 0 ? 'warning' : 'gray')
                ->url(MyApplicationResource::getUrl('index')),
            Stat::make('Saved jobs', number_format(SavedJobResource::getEloquentQuery()->count()))
                ->description('Ready when you are')
                ->icon('heroicon-o-bookmark')
                ->url(SavedJobResource::getUrl('index')),
            Stat::make('Profile', $complete.'% complete')
                ->description($complete < 100 ? 'A full profile gets more replies' : ($cvs > 0 ? $cvs.' CV on file' : 'Add a CV next'))
                ->icon('heroicon-o-user-circle')
                ->color($complete >= 75 ? 'success' : 'warning')
                ->url(MyProfile::getUrl()),
        ];
    }
}
