<?php

namespace App\Filament\Resources\SocialPostResource\Pages;

use App\Domains\Jobs\Models\Job;
use App\Domains\Social\Models\SocialPost;
use App\Domains\Social\Publishers\PublisherManager;
use App\Domains\Social\Services\SocialPlanner;
use App\Filament\Resources\SocialPostResource;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Str;
use Throwable;

class ListSocialPosts extends ListRecords
{
    protected static string $resource = SocialPostResource::class;

    protected static ?string $title = 'Social posts';

    /** Says at a glance which pages are connected. */
    public function getSubheading(): ?string
    {
        if (! config('social.enabled')) {
            return 'Social posting is switched off (SOCIAL_ENABLED). Nothing is planned or posted.';
        }

        $states = [];
        foreach (app(PublisherManager::class)->all() as $platform => $publisher) {
            $states[] = SocialPost::platformLabel($platform).': '.($publisher->isConfigured() ? 'connected' : 'not connected, posts wait in the queue');
        }

        return implode('. ', $states).'.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('plan_today')
                ->label('Plan today')
                ->icon('heroicon-o-calendar-days')
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription('Chooses today\'s jobs and queues them. It runs by itself every morning; running it again adds nothing unless there is room left in the day.')
                ->visible(fn (): bool => (bool) config('social.enabled'))
                ->action(function (): void {
                    $added = collect(app(SocialPlanner::class)->plan())->map(fn (array $posts) => count($posts));
                    Notification::make()
                        ->title($added->sum() === 0 ? 'Nothing to add' : $added->sum().' '.Str::plural('post', $added->sum()).' queued')
                        ->body($added->map(fn (int $count, string $platform) => SocialPost::platformLabel($platform).": {$count}")->implode(', '))
                        ->success()->send();
                }),

            Actions\Action::make('queue_job')
                ->label('Queue a job')
                ->icon('heroicon-o-plus')
                ->modalHeading('Queue a job')
                ->modalDescription('Push any open job to social media. A job that came with its own flyer keeps it; the rest get one of our templates.')
                ->modalSubmitActionLabel('Queue it')
                ->form([
                    Forms\Components\Select::make('job_id')
                        ->label('Job')
                        ->required()
                        ->searchable()
                        ->getSearchResultsUsing(fn (string $search): array => $this->jobOptions($search))
                        ->getOptionLabelUsing(fn ($value): ?string => ($job = Job::query()->with('company')->find($value)) ? $this->jobLabel($job) : null)
                        ->helperText('Type part of the title. Listings from sources we may not repost are left out.'),
                    Forms\Components\CheckboxList::make('platforms')
                        ->options(collect(SocialPost::PLATFORMS)->mapWithKeys(fn (string $platform) => [$platform => SocialPost::platformLabel($platform)])->all())
                        ->default(SocialPost::PLATFORMS)
                        ->required()
                        ->columns(2),
                    Forms\Components\Toggle::make('front')
                        ->label('Put it at the front of the queue')
                        ->helperText('On: it goes out on the next run (within about ten minutes, during posting hours). Off: it takes the next free time after the posts already queued.'),
                ])
                ->action(function (array $data): void {
                    $job = Job::query()->find($data['job_id']);
                    if ($job === null) {
                        Notification::make()->title('That job no longer exists')->danger()->send();

                        return;
                    }

                    $lines = [];
                    try {
                        foreach ((array) $data['platforms'] as $platform) {
                            $post = app(SocialPlanner::class)->queue($job, $platform, (bool) ($data['front'] ?? false));
                            $lines[] = SocialPost::platformLabel($platform).': '.($post->status === SocialPost::POSTED
                                ? 'already posted'
                                : $post->scheduled_for?->timezone(SocialPostResource::timezone())->format('D j M \a\t H:i'));
                        }
                    } catch (Throwable $e) {
                        Notification::make()->title('Could not queue the job')->body($e->getMessage())->danger()->send();

                        return;
                    }

                    Notification::make()->title('Job queued')->body(implode(', ', $lines))->success()->send();
                }),
        ];
    }

    /** @return array<int, string> */
    private function jobOptions(string $search): array
    {
        $excluded = array_map(fn ($source) => mb_strtolower((string) $source), (array) config('social.excluded_sources', []));

        return Job::query()
            ->published()
            ->with('company')
            ->whereRaw('lower(title) like ?', ['%'.mb_strtolower(trim($search)).'%'])
            ->when($excluded !== [], fn ($q) => $q->whereRaw("lower(coalesce(source_name, '')) not in (".implode(',', array_fill(0, count($excluded), '?')).')', $excluded))
            ->orderByDesc('published_at')
            ->limit(25)
            ->get()
            ->mapWithKeys(fn (Job $job) => [$job->id => $this->jobLabel($job)])
            ->all();
    }

    private function jobLabel(Job $job): string
    {
        return Str::limit((string) $job->title, 70).($job->company?->name ? ' ('.$job->company->name.')' : '');
    }
}
