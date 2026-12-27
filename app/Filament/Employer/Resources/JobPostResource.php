<?php

namespace App\Filament\Employer\Resources;

use App\Domains\Admin\Services\ApprovalService;
use App\Domains\Employer\Enums\ApplicationStatus;
use App\Domains\Employer\Enums\JobPostStatus;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Jobs\Models\Job;
use App\Filament\Employer\Resources\JobPostResource\Pages;
use App\Filament\Support\Admin;
use App\Filament\Support\Panels;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The employer's own jobs. A job is written as a draft, submitted for a quick
 * review, and then goes live on the site for 30 days. The employer never sets
 * the status directly: the row buttons (Submit, Close, Renew) move it.
 */
class JobPostResource extends Resource
{
    protected static ?string $model = JobPost::class;

    protected static ?string $navigationGroup = 'Hiring';

    protected static ?string $navigationIcon = 'heroicon-o-briefcase';

    protected static ?string $navigationLabel = 'Jobs';

    protected static ?string $modelLabel = 'job';

    protected static ?string $pluralModelLabel = 'jobs';

    protected static ?string $slug = 'jobs';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'title';

    /** Only this employer's jobs, on every screen and in every lookup. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('employer_profile_id', Panels::employerProfileId());
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('The job')
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('title')->label('Job title')->required()->maxLength(255)->columnSpanFull(),
                    Forms\Components\Select::make('hub')
                        ->label('Where it is listed')
                        ->options(Admin::hubs())
                        ->default('zimbabwe')
                        ->required()
                        ->selectablePlaceholder(false),
                    Forms\Components\Select::make('category')
                        ->options(Admin::categoryNames())
                        ->searchable()
                        ->helperText('Leave blank and the job is filed automatically.'),
                    Forms\Components\TextInput::make('location')->label('Town or city')->maxLength(255),
                    Forms\Components\TextInput::make('country')->maxLength(100)->default('Zimbabwe'),
                    Admin::jobBody('description')->label('Description')->required()->maxLength(20000),
                ]),

            Forms\Components\Section::make('Details')
                ->columns(3)
                ->schema([
                    Forms\Components\Select::make('employment_type')
                        ->options(['full_time' => 'Full-time', 'part_time' => 'Part-time', 'contract' => 'Contract', 'internship' => 'Internship', 'temporary' => 'Temporary']),
                    Forms\Components\Select::make('level')
                        ->options(['entry' => 'Entry', 'mid' => 'Mid', 'senior' => 'Senior', 'lead' => 'Lead', 'executive' => 'Executive']),
                    Forms\Components\Select::make('mode')
                        ->label('Work mode')
                        ->options(['onsite' => 'On-site', 'hybrid' => 'Hybrid', 'remote' => 'Remote']),
                ]),

            Forms\Components\Section::make('Pay')
                ->description('Optional. Jobs that show pay get more applicants.')
                ->columns(4)
                ->schema([
                    Forms\Components\TextInput::make('salary_min')->label('Minimum')->integer()->minValue(0),
                    Forms\Components\TextInput::make('salary_max')->label('Maximum')->integer()->minValue(0)->gte('salary_min'),
                    Forms\Components\TextInput::make('salary_currency')->label('Currency')->length(3)->placeholder('USD')
                        ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? strtoupper($state) : null),
                    Forms\Components\Select::make('salary_period')
                        ->label('Per')
                        ->options(['year' => 'Year', 'month' => 'Month', 'week' => 'Week', 'day' => 'Day', 'hour' => 'Hour']),
                ]),

            Forms\Components\Section::make('Applying')
                ->description('Candidates apply on the site and land in your Applicants list. Add a link only if they must also apply somewhere else.')
                ->schema([
                    Forms\Components\TextInput::make('apply_url')->label('External apply link (optional)')->url()->maxLength(255),
                ]),

            Forms\Components\Section::make('Screening questions')
                ->description('Asked when a candidate applies. Their answers show on the application.')
                ->collapsed(fn (?JobPost $record): bool => $record === null || $record->screeningQuestions()->doesntExist())
                ->schema([
                    Forms\Components\Repeater::make('screeningQuestions')
                        ->hiddenLabel()
                        ->relationship()
                        ->orderColumn('position')
                        ->columns(4)
                        ->addActionLabel('Add question')
                        ->itemLabel(fn (array $state): ?string => $state['question'] ?? null)
                        ->collapsed()
                        ->defaultItems(0)
                        ->maxItems(15)
                        ->schema([
                            Forms\Components\TextInput::make('question')->required()->maxLength(500)->columnSpan(2),
                            Forms\Components\Select::make('type')
                                ->options(['text' => 'Text answer', 'boolean' => 'Yes / No', 'choice' => 'Pick one'])
                                ->default('text')
                                ->required()
                                ->live()
                                ->selectablePlaceholder(false),
                            Forms\Components\Toggle::make('is_required')->label('Required')->inline(false),
                            Forms\Components\TagsInput::make('options')
                                ->label('Choices')
                                ->placeholder('Type a choice and press Enter')
                                ->visible(fn (Forms\Get $get): bool => $get('type') === 'choice')
                                ->required(fn (Forms\Get $get): bool => $get('type') === 'choice')
                                ->columnSpanFull(),
                        ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount([
                'applications',
                'applications as new_applications_count' => fn (Builder $q) => $q->where('status', ApplicationStatus::New->value),
            ]))
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('No jobs yet')
            ->emptyStateDescription('Post your first job, or import a sheet of them.')
            ->columns([
                Tables\Columns\TextColumn::make('title')
                    ->searchable()
                    ->sortable()
                    ->weight('medium')
                    ->wrap()
                    ->description(fn (JobPost $record): ?string => $record->location),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (JobPost $record): string => self::statusLabel($record))
                    ->color(fn (JobPost $record): string => self::statusColor($record))
                    ->sortable(),
                Tables\Columns\TextColumn::make('applications_count')
                    ->label('Applicants')
                    ->sortable()
                    ->alignEnd()
                    ->url(fn (JobPost $record): string => ApplicationResource::getUrl('index', ['tableFilters' => ['job_post_id' => ['value' => $record->id]]])),
                Tables\Columns\TextColumn::make('new_applications_count')
                    ->label('New')
                    ->badge()
                    ->color(fn (int $state): string => $state > 0 ? 'info' : 'gray')
                    ->alignEnd(),
                Tables\Columns\TextColumn::make('expires_at')->label('Closes')->date('j M Y')->sortable()->placeholder('Not live'),
                Tables\Columns\TextColumn::make('created_at')->label('Created')->date('j M Y')->sortable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('category')->placeholder('Auto')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('employment_type')->label('Type')->formatStateUsing(fn ($state) => Admin::label($state))->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('hub')->options(Admin::hubs()),
                Tables\Filters\SelectFilter::make('category')->options(Admin::categoryNames())->searchable(),
            ])
            ->actions([
                self::submitAction(),
                self::renewAction(),
                Tables\Actions\Action::make('applicants')
                    ->label('Applicants')
                    ->icon('heroicon-o-users')
                    ->color('gray')
                    ->iconButton()
                    ->tooltip('Applicants')
                    ->url(fn (JobPost $record): string => ApplicationResource::getUrl('index', ['tableFilters' => ['job_post_id' => ['value' => $record->id]]])),
                Admin::viewOnSite(fn (JobPost $record): ?string => self::publicUrl($record)),
                Tables\Actions\EditAction::make(),
                Tables\Actions\ActionGroup::make([
                    self::closeAction(),
                    Tables\Actions\DeleteAction::make()
                        ->modalDescription('The job comes off the site. Its applicants are kept but no longer shown.'),
                ]),
            ])
            ->bulkActions([]);
    }

    /** An expired live job reads "Expired", not "Live". */
    public static function statusLabel(JobPost $post): string
    {
        return match (true) {
            $post->status === JobPostStatus::Live && $post->isExpired() => 'Expired',
            $post->status === JobPostStatus::Pending => 'In review',
            default => Admin::label($post->status),
        };
    }

    public static function statusColor(JobPost $post): string
    {
        return match (true) {
            $post->status === JobPostStatus::Live && ! $post->isExpired() => 'success',
            $post->status === JobPostStatus::Pending => 'warning',
            $post->status === JobPostStatus::Draft => 'gray',
            default => 'danger',
        };
    }

    public static function submitAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('submit')
            ->label('Submit')
            ->icon('heroicon-o-paper-airplane')
            ->color('primary')
            ->requiresConfirmation()
            ->modalHeading('Submit for review')
            ->modalDescription('We check each job before it goes live, usually within a working day. You can keep editing while it waits.')
            ->visible(fn (JobPost $record): bool => $record->status === JobPostStatus::Draft)
            ->action(function (JobPost $record): void {
                self::submit($record);
                Notification::make()->title('Job submitted for review')->success()->send();
            });
    }

    public static function renewAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('renew')
            ->label('Renew')
            ->icon('heroicon-o-arrow-path')
            ->color('primary')
            ->requiresConfirmation()
            ->modalDescription('A job that was approved before goes live again for '.ApprovalService::LIVE_DAYS.' days. One that was never approved goes to review.')
            ->visible(fn (JobPost $record): bool => in_array($record->status, [JobPostStatus::Closed, JobPostStatus::Expired], true)
                || ($record->status === JobPostStatus::Live && $record->isExpired()))
            ->action(function (JobPost $record): void {
                $live = self::renew($record);
                Notification::make()->title($live ? 'Job is live again' : 'Job sent for review')->success()->send();
            });
    }

    public static function closeAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('close')
            ->label('Close job')
            ->icon('heroicon-o-lock-closed')
            ->color('danger')
            ->requiresConfirmation()
            ->modalDescription('The job stops taking applications and is marked closed on the site. Its applicants stay in your list.')
            ->visible(fn (JobPost $record): bool => in_array($record->status, [JobPostStatus::Live, JobPostStatus::Pending], true))
            ->action(function (JobPost $record): void {
                $record->update(['status' => JobPostStatus::Closed->value]);
                Notification::make()->title('Job closed')->success()->send();
            });
    }

    /** Draft to "in review". */
    public static function submit(JobPost $post): void
    {
        $post->update(['status' => JobPostStatus::Pending->value]);
    }

    /** The same rule as the API: approved before means live again, otherwise review. True when live. */
    public static function renew(JobPost $post): bool
    {
        $approved = $post->approved_at !== null;

        $post->update([
            'status' => $approved ? JobPostStatus::Live->value : JobPostStatus::Pending->value,
            'expires_at' => $approved ? now()->addDays(ApprovalService::LIVE_DAYS) : null,
            'published_at' => $approved ? ($post->published_at ?? now()) : $post->published_at,
        ]);

        return $approved;
    }

    /** The public page of a live job (its listing), or null. */
    public static function publicUrl(JobPost $post): ?string
    {
        if (! $post->isPubliclyVisible()) {
            return null;
        }

        $slug = Job::where('job_post_id', $post->id)->value('slug');

        return $slug ? route('jobs.show', $slug) : null;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListJobPosts::route('/'),
            'create' => Pages\CreateJobPost::route('/create'),
            'edit' => Pages\EditJobPost::route('/{record}/edit'),
        ];
    }
}
