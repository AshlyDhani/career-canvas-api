<?php

namespace App\Filament\Candidate\Resources;

use App\Domains\AutoApply\Enums\ApplicationState;
use App\Domains\AutoApply\Models\AutoApplication;
use App\Domains\AutoApply\Models\AutoApplyProfile;
use App\Domains\AutoApply\Services\AutoApply;
use App\Domains\AutoApply\Services\JobMatcher;
use App\Domains\Candidate\Enums\ApplicationStatus as TrackerStage;
use App\Domains\Candidate\Enums\JobSource;
use App\Domains\Candidate\Models\ApplicationTracker;
use App\Domains\Employer\Enums\ApplicationStatus as OnSiteStatus;
use App\Domains\Employer\Models\Application;
use App\Domains\Jobs\Models\Job;
use App\Domains\Web\Support\ApplyRoute;
use App\Filament\Candidate\Resources\MatchingJobResource\Pages;
use App\Filament\Support\Admin;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Carbon;
use RuntimeException;
use WeakMap;

/**
 * A job seeker's working list: every open advert that fits the fields and
 * title words they chose for auto apply, and where each one stands for them
 * (not applied, waiting for their Send, applied and when, not interested).
 *
 * Nothing is stored for this page alone. "Applied" is read from what auto
 * apply sent, their own job tracker and their applications on the site;
 * "not interested" is the same record that keeps auto apply off an advert.
 */
class MatchingJobResource extends Resource
{
    protected static ?string $model = Job::class;

    protected static ?string $navigationGroup = 'Job search';

    protected static ?string $navigationIcon = 'heroicon-o-sparkles';

    protected static ?string $navigationLabel = 'Jobs for me';

    protected static ?string $modelLabel = 'job';

    protected static ?string $slug = 'matching-jobs';

    protected static ?int $navigationSort = 5;

    /** Where an advert stands for the person, in the order a row is judged. */
    public const OPEN = 'open';

    public const APPLIED = 'applied';

    public const WAITING = 'waiting';

    public const WRITING = 'writing';

    public const NOT_INTERESTED = 'not_interested';

    public const NOT_A_FIT = 'not_a_fit';

    public const FAILED = 'failed';

    /** @var WeakMap<Job, array<int, string>>|null */
    private static ?WeakMap $emails = null;

    public static function canAccess(): bool
    {
        return (bool) config('auto_apply.enabled');
    }

    public static function canViewAny(): bool
    {
        return (bool) config('auto_apply.enabled');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return self::withStanding(Job::query()->whereIn('job_listings.id', self::ids())->with('company'));
    }

    /** Each row carries where it stands for the signed-in person, read in the same query. */
    private static function withStanding(Builder $query): Builder
    {
        $user = (int) (auth()->id() ?? 0);

        return $query
            ->addSelect([
                'auto_status' => self::auto($user)->select('status')->limit(1),
                'auto_sent_at' => self::auto($user)->select('sent_at')->limit(1),
                'auto_model' => self::auto($user)->select('model')->limit(1),
                'tracked_stage' => self::tracked($user)->select('status')->limit(1),
                'tracked_at' => self::tracked($user)->selectRaw('coalesce(applied_at, created_at)')->limit(1),
                'onsite_at' => self::onSite($user)->selectRaw('coalesce(applied_at, created_at)')->limit(1),
            ]);
    }

    /**
     * The adverts on the person's list: the open ones that fit what they
     * asked for, and any they applied for that no longer do (closed since,
     * or outside the fields they have now).
     *
     * @return array<int, int>
     */
    public static function ids(): array
    {
        $user = auth()->user();

        if ($user === null) {
            return [];
        }

        $fitting = app(JobMatcher::class)->fitting(AutoApplyProfile::for($user));

        $sent = AutoApplication::query()
            ->where('user_id', $user->id)
            ->where('status', ApplicationState::Sent->value)
            ->whereNotNull('job_listing_id')
            ->pluck('job_listing_id');

        $tracked = ApplicationTracker::query()
            ->where('user_id', $user->id)
            ->where('job_source', JobSource::Listing->value)
            ->where('status', '!=', TrackerStage::Saved->value)
            ->whereNotNull('job_id')
            ->pluck('job_id');

        return array_values(array_unique(array_map('intval', [...$fitting, ...$sent->all(), ...$tracked->all()])));
    }

    /**
     * Where one advert stands for the signed-in person, and the day they
     * applied when they have.
     *
     * @return array{0: string, 1: ?Carbon}
     */
    public static function standing(Job $job): array
    {
        $job = self::row($job);
        $auto = ApplicationState::tryFrom((string) $job->getAttribute('auto_status'));
        $stage = TrackerStage::tryFrom((string) $job->getAttribute('tracked_stage'));

        if ($auto === ApplicationState::Sent) {
            return [self::APPLIED, self::day($job->getAttribute('auto_sent_at'))];
        }

        if ($stage !== null && $stage !== TrackerStage::Saved) {
            return [self::APPLIED, self::day($job->getAttribute('tracked_at'))];
        }

        if (filled($job->getAttribute('onsite_at'))) {
            return [self::APPLIED, self::day($job->getAttribute('onsite_at'))];
        }

        return [match ($auto) {
            ApplicationState::Review => self::WAITING,
            ApplicationState::Queued => self::WRITING,
            ApplicationState::Skipped => self::NOT_INTERESTED,
            ApplicationState::NotRelevant => self::NOT_A_FIT,
            ApplicationState::Failed => self::FAILED,
            default => self::OPEN,
        }, null];
    }

    /** "Applied 28 Dec 2026", "Interview, applied 28 Dec 2026", "Not applied". */
    public static function standingLabel(Job $job): string
    {
        $job = self::row($job);
        [$standing, $on] = self::standing($job);

        if ($standing === self::APPLIED) {
            $stage = TrackerStage::tryFrom((string) $job->getAttribute('tracked_stage'));
            $when = $on ? ' '.$on->format('j M Y') : '';

            // Further along than "applied" in their own tracker: say so.
            return in_array($stage, [TrackerStage::Interview, TrackerStage::Offer, TrackerStage::Rejected], true)
                ? Admin::label($stage).", applied{$when}"
                : "Applied{$when}";
        }

        return match ($standing) {
            self::WAITING => 'Waiting for you to send',
            self::WRITING => 'Being written',
            self::NOT_INTERESTED => 'Not interested',
            self::NOT_A_FIT => 'Judged not a fit',
            self::FAILED => 'Could not be prepared',
            default => 'Not applied',
        };
    }

    /** How the advert is applied to, in the person's words. */
    public static function way(Job $job): string
    {
        if ($job->isClosed()) {
            return 'Closed';
        }

        if ($job->job_post_id !== null) {
            return 'On this site';
        }

        if (self::emails($job) !== []) {
            return 'By email';
        }

        return ApplyRoute::for($job)->method === 'external' ? "On the employer's site" : 'See the advert';
    }

    public static function table(Table $table): Table
    {
        $mayRun = null;
        $canWrite = function () use (&$mayRun): bool {
            return $mayRun ??= auth()->user() !== null && AutoApplyProfile::for(auth()->user())->mayRun();
        };
        $is = fn (string ...$standings) => fn (Job $record): bool => in_array(self::standing($record)[0], $standings, true);

        return $table
            ->defaultSort('published_at', 'desc')
            ->emptyStateIcon('heroicon-o-sparkles')
            ->emptyStateHeading(fn (): string => self::hasFilter() ? 'Nothing here right now' : 'Say what you are looking for first')
            ->emptyStateDescription(fn (): string => self::hasFilter()
                ? 'New adverts in your fields are added as they come in.'
                : 'Choose your fields or job title words on the Auto apply page, and the matching adverts are listed here.')
            ->columns([
                Tables\Columns\TextColumn::make('title')
                    ->label('Job')
                    ->searchable()
                    ->weight('medium')
                    ->wrap()
                    ->description(fn (Job $record): string => implode(', ', array_filter([$record->company?->name, $record->location_label]))),
                Tables\Columns\TextColumn::make('published_at')->label('Posted')->date('j M Y')->sortable(),
                Tables\Columns\TextColumn::make('deadline_at')->label('Closes')->date('j M Y')->placeholder('Not given')->sortable(),
                Tables\Columns\TextColumn::make('way')->label('How to apply')->state(fn (Job $record): string => self::way($record))->toggleable(),
                Tables\Columns\TextColumn::make('standing')
                    ->label('Status')
                    ->badge()
                    ->state(fn (Job $record): string => self::standingLabel($record))
                    ->color(fn (Job $record): string => match (self::standing($record)[0]) {
                        self::APPLIED => 'success',
                        self::WAITING => 'warning',
                        self::WRITING => 'info',
                        self::FAILED => 'danger',
                        default => 'gray',
                    }),
            ])
            ->actions([
                Tables\Actions\Action::make('apply_for_me')
                    ->label('Apply for me')
                    ->icon('heroicon-o-paper-airplane')
                    ->button()
                    ->visible(fn (Job $record): bool => $is(self::OPEN, self::NOT_INTERESTED, self::NOT_A_FIT, self::FAILED)($record)
                        && ! $record->isClosed() && self::emails($record) !== [] && $canWrite())
                    ->modalHeading(fn (Job $record): string => "Apply for {$record->title}?")
                    ->modalDescription('Your CV and cover letter are written for this advert within the next quarter of an hour. They then wait for you to read and send.')
                    ->modalSubmitActionLabel('Write it')
                    ->form([
                        Forms\Components\Textarea::make('note')
                            ->label('Anything the letter should say?')
                            ->rows(3)
                            ->maxLength(1000)
                            ->placeholder('Optional. Say more about my networking experience.'),
                    ])
                    ->action(function (Job $record, array $data): void {
                        $note = trim((string) ($data['note'] ?? ''));

                        if (self::standing($record)[0] === self::NOT_A_FIT) {
                            $note = trim('I want to apply for this job regardless of fit. '.$note);
                        }

                        try {
                            app(AutoApply::class)->request(AutoApplyProfile::for(auth()->user()), $record, $note);
                            Notification::make()->title('It will be written shortly')->body('You will get an email when it is ready to read and send.')->success()->send();
                        } catch (RuntimeException $e) {
                            Notification::make()->title('Not started')->body($e->getMessage())->danger()->persistent()->send();
                        }
                    }),
                Tables\Actions\Action::make('applied')
                    ->label('I applied')
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->link()
                    ->visible(fn (Job $record): bool => ! $is(self::APPLIED)($record))
                    ->modalHeading('Mark this job as applied')
                    ->modalDescription('For a job you applied for yourself. It goes into your job tracker, and auto apply leaves the advert alone.')
                    ->modalSubmitActionLabel('Mark as applied')
                    ->modalWidth('md')
                    ->form([
                        Forms\Components\DatePicker::make('applied_at')->label('Applied on')->default(fn () => now()->toDateString())->maxDate(now())->required(),
                    ])
                    ->action(function (Job $record, array $data): void {
                        app(AutoApply::class)->appliedByHand(auth()->user(), $record, Carbon::parse($data['applied_at']));
                        Notification::make()->title('Marked as applied')->success()->send();
                    }),
                Tables\Actions\Action::make('not_interested')
                    ->label('Not interested')
                    ->icon('heroicon-o-x-mark')
                    ->color('gray')
                    ->link()
                    ->visible($is(self::OPEN, self::WAITING, self::WRITING, self::FAILED))
                    ->requiresConfirmation($is(self::WAITING))
                    ->modalDescription('The application written for this advert will not be sent.')
                    ->action(fn (Job $record) => app(AutoApply::class)->decline(auth()->user(), $record)),
                Tables\Actions\Action::make('put_back')
                    ->label('Interested again')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('gray')
                    ->link()
                    ->visible(fn (Job $record): bool => $is(self::NOT_INTERESTED)($record) && blank(self::row($record)->getAttribute('auto_model')))
                    ->action(fn (Job $record) => app(AutoApply::class)->reconsider(auth()->user(), $record)),
                Tables\Actions\Action::make('open')
                    ->label('Open the advert')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->color('gray')
                    ->iconButton()
                    ->tooltip('Open the advert')
                    ->url(fn (Job $record): string => route('jobs.show', $record->slug), shouldOpenInNewTab: true),
            ])
            ->bulkActions([
                Tables\Actions\BulkAction::make('not_interested_all')
                    ->label('Not interested')
                    ->icon('heroicon-o-x-mark')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalDescription('The ticked jobs are set aside. Jobs you have applied for are left as they are.')
                    ->deselectRecordsAfterCompletion()
                    ->action(function (Collection $records): void {
                        $records
                            ->filter(fn (Job $record): bool => self::standing($record)[0] !== self::APPLIED)
                            ->each(fn (Job $record) => app(AutoApply::class)->decline(auth()->user(), $record));
                    }),
            ]);
    }

    /** Jobs still to be dealt with: not applied for, and not set aside. */
    public static function toApply(Builder $query): Builder
    {
        $user = (int) (auth()->id() ?? 0);

        return self::notApplied($query)->whereNotExists(self::setAside($user));
    }

    public static function applied(Builder $query): Builder
    {
        $user = (int) (auth()->id() ?? 0);

        return $query->where(fn (Builder $q) => $q
            ->whereExists(self::auto($user)->where('status', ApplicationState::Sent->value))
            ->orWhereExists(self::tracked($user))
            ->orWhereExists(self::onSite($user)));
    }

    /** Jobs the person turned down, and the ones the writer judged not a fit. */
    public static function aside(Builder $query): Builder
    {
        $user = (int) (auth()->id() ?? 0);

        return self::notApplied($query)->whereExists(self::setAside($user));
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageMatchingJobs::route('/'),
        ];
    }

    public static function hasFilter(): bool
    {
        return auth()->user() !== null && AutoApplyProfile::for(auth()->user())->hasFilter();
    }

    /** @return array<int, string> the addresses the advert takes applications at */
    private static function emails(Job $job): array
    {
        self::$emails ??= new WeakMap;

        return self::$emails[$job] ??= JobMatcher::emails($job);
    }

    private static function notApplied(Builder $query): Builder
    {
        $user = (int) (auth()->id() ?? 0);

        return $query
            ->whereNotExists(self::auto($user)->where('status', ApplicationState::Sent->value))
            ->whereNotExists(self::tracked($user))
            ->whereNotExists(self::onSite($user));
    }

    private static function setAside(int $user): Query
    {
        return self::auto($user)->whereIn('status', [ApplicationState::Skipped->value, ApplicationState::NotRelevant->value]);
    }

    /** What auto apply holds for this person on the advert of the outer row. */
    private static function auto(int $user): Query
    {
        return AutoApplication::query()->toBase()
            ->whereColumn('auto_applications.job_listing_id', 'job_listings.id')
            ->where('auto_applications.user_id', $user);
    }

    /** The person's own tracker entry for the advert, once it is past "saved". */
    private static function tracked(int $user): Query
    {
        return ApplicationTracker::query()->toBase()
            ->whereColumn('applications_tracker.job_id', 'job_listings.id')
            ->where('applications_tracker.job_source', JobSource::Listing->value)
            ->where('applications_tracker.status', '!=', TrackerStage::Saved->value)
            ->where('applications_tracker.user_id', $user)
            ->latest('applications_tracker.id');
    }

    /** Their application on the site itself, for a job an employer posted here. */
    private static function onSite(int $user): Query
    {
        return Application::query()->toBase()
            ->whereColumn('applications.job_post_id', 'job_listings.job_post_id')
            ->where('applications.candidate_user_id', $user)
            ->where('applications.status', '!=', OnSiteStatus::Withdrawn->value);
    }

    /** The row with its standing on it; looked up when it did not come through this page's own query. */
    private static function row(Job $job): Job
    {
        return array_key_exists('auto_status', $job->getAttributes())
            ? $job
            : (self::withStanding(Job::query())->find($job->getKey()) ?? $job);
    }

    private static function day(mixed $value): ?Carbon
    {
        return filled($value) ? Carbon::parse($value) : null;
    }
}
