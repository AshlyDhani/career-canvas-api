<?php

namespace App\Filament\Widgets;

use App\Domains\Employer\Enums\JobPostStatus;
use App\Domains\Employer\Enums\VerificationStatus;
use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Jobs\Models\Job;
use App\Domains\Monetization\Models\CvOrder;
use App\Domains\Shared\Models\Subscriber;
use App\Filament\Resources\CvOrderResource;
use App\Filament\Resources\EmployerProfileResource;
use App\Filament\Resources\JobPostResource;
use App\Filament\Resources\JobResource;
use App\Filament\Resources\SubscriberResource;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class SiteStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $pollingInterval = null;

    /** Rendered with the page: the numbers are the first thing an admin looks for. */
    protected static bool $isLazy = false;

    protected function getStats(): array
    {
        $live = Job::query()->published()->count();
        $day = Job::query()->where('created_at', '>=', now()->subDay())->count();
        $week = Job::query()->where('created_at', '>=', now()->subDays(7))->count();
        $pendingPosts = JobPost::query()->where('status', JobPostStatus::Pending->value)->count();
        $pendingEmployers = EmployerProfile::query()->where('verification_status', VerificationStatus::Pending->value)->count();
        $subscribers = Subscriber::query()->where('is_active', true)->count();
        $ordersPending = CvOrder::query()->where('status', CvOrder::PENDING)->count();
        $ordersPaidWeek = CvOrder::query()->where('status', CvOrder::PAID)->where('paid_at', '>=', now()->subDays(7))->count();

        return [
            Stat::make('Live jobs', number_format($live))
                ->description('Open on the site now')
                ->icon('heroicon-o-briefcase')
                ->url(JobResource::getUrl('index', ['tableFilters' => ['status' => ['value' => 'published']]])),
            Stat::make('Jobs added in 24 hours', number_format($day))
                ->description(number_format($week).' in the last 7 days')
                ->icon('heroicon-o-arrow-trending-up')
                ->color($day > 0 ? 'success' : 'warning')
                ->url(JobResource::getUrl('index')),
            Stat::make('Job posts awaiting review', number_format($pendingPosts))
                ->description($pendingPosts > 0 ? 'Approve or reject below' : 'Nothing waiting')
                ->icon('heroicon-o-document-text')
                ->color($pendingPosts > 0 ? 'warning' : 'gray')
                ->url(JobPostResource::getUrl('index', ['activeTab' => 'pending'])),
            Stat::make('Employers awaiting verification', number_format($pendingEmployers))
                ->description($pendingEmployers > 0 ? 'Open to verify' : 'Nothing waiting')
                ->icon('heroicon-o-building-storefront')
                ->color($pendingEmployers > 0 ? 'warning' : 'gray')
                ->url(EmployerProfileResource::getUrl('index', ['tableFilters' => ['verification_status' => ['value' => 'pending']]])),
            Stat::make('Active subscribers', number_format($subscribers))
                ->description('Email and WhatsApp alerts')
                ->icon('heroicon-o-envelope')
                ->url(SubscriberResource::getUrl('index')),
            Stat::make('CV orders awaiting payment', number_format($ordersPending))
                ->description(number_format($ordersPaidWeek).' paid in the last 7 days')
                ->icon('heroicon-o-document-check')
                ->color($ordersPending > 0 ? 'warning' : 'gray')
                ->url(CvOrderResource::getUrl('index', ['tableFilters' => ['status' => ['value' => CvOrder::PENDING]]])),
        ];
    }
}
