<?php

namespace App\Filament\Employer\Widgets;

use App\Domains\Employer\Enums\ApplicationStatus;
use App\Domains\Employer\Enums\JobPostStatus;
use App\Filament\Employer\Resources\ApplicationResource;
use App\Filament\Employer\Resources\InterviewResource;
use App\Filament\Employer\Resources\JobPostResource;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Where the employer's hiring stands: live jobs and people at each stage. */
class HiringStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $pollingInterval = null;

    protected static bool $isLazy = false;

    protected function getStats(): array
    {
        $jobs = JobPostResource::getEloquentQuery();
        $live = (clone $jobs)->live()->count();
        $review = (clone $jobs)->where('status', JobPostStatus::Pending->value)->count();

        $byStage = ApplicationResource::getEloquentQuery()
            ->reorder()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->toBase()
            ->pluck('total', 'status');

        $stage = fn (ApplicationStatus $status): int => (int) ($byStage[$status->value] ?? 0);
        $week = ApplicationResource::getEloquentQuery()->where('applied_at', '>=', now()->subDays(7))->count();

        $interviews = InterviewResource::getEloquentQuery()
            ->where('outcome', 'scheduled')
            ->whereBetween('scheduled_at', [now(), now()->addDays(7)])
            ->count();

        $tab = fn (string $tab): string => ApplicationResource::getUrl('index', ['activeTab' => $tab]);

        return [
            Stat::make('Live jobs', number_format($live))
                ->description($review > 0 ? $review.' waiting for review' : 'On the site now')
                ->icon('heroicon-o-briefcase')
                ->url(JobPostResource::getUrl('index', ['activeTab' => 'live'])),
            Stat::make('New applicants', number_format($stage(ApplicationStatus::New)))
                ->description($week.' applied in the last 7 days')
                ->icon('heroicon-o-inbox-arrow-down')
                ->color($stage(ApplicationStatus::New) > 0 ? 'info' : 'gray')
                ->url($tab(ApplicationStatus::New->value)),
            Stat::make('Shortlisted', number_format($stage(ApplicationStatus::Shortlisted)))
                ->description(number_format($stage(ApplicationStatus::Interview)).' at interview stage')
                ->icon('heroicon-o-star')
                ->color('warning')
                ->url($tab(ApplicationStatus::Shortlisted->value)),
            Stat::make('Interviews this week', number_format($interviews))
                ->description('In the next 7 days')
                ->icon('heroicon-o-calendar-days')
                ->url(InterviewResource::getUrl('index')),
            Stat::make('Hired', number_format($stage(ApplicationStatus::Hired)))
                ->description(number_format($stage(ApplicationStatus::Offer)).' with an offer out')
                ->icon('heroicon-o-check-badge')
                ->color('success')
                ->url($tab(ApplicationStatus::Hired->value)),
            Stat::make('All applicants', number_format((int) $byStage->sum()))
                ->description(number_format($stage(ApplicationStatus::Rejected)).' not selected')
                ->icon('heroicon-o-users')
                ->url(ApplicationResource::getUrl('index')),
        ];
    }
}
