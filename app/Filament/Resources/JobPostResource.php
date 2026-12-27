<?php

namespace App\Filament\Resources;

use App\Domains\Admin\Services\ApprovalService;
use App\Domains\Employer\Enums\JobPostStatus;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Jobs\Models\Job;
use App\Filament\Resources\JobPostResource\Pages;
use App\Filament\Support\Admin;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * Jobs employers post through their portal. A post goes draft, pending review,
 * then live; a live post is mirrored into the public job listings by
 * JobPostObserver, so every save here keeps the public page in step.
 */
class JobPostResource extends Resource
{
    protected static ?string $model = JobPost::class;

    protected static ?string $navigationGroup = 'Employers';

    protected static ?string $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $navigationLabel = 'Employer job posts';

    protected static ?string $modelLabel = 'job post';

    protected static ?string $pluralModelLabel = 'employer job posts';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'title';

    public static function getGloballySearchableAttributes(): array
    {
        return ['title', 'employerProfile.company_name'];
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return array_filter([
            'Employer' => $record->employerProfile?->company_name,
            'Status' => Admin::label($record->status),
        ]);
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = JobPost::where('status', JobPostStatus::Pending->value)->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Awaiting review';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Post')
                ->columns(2)
                ->schema([
                    Forms\Components\Select::make('employer_profile_id')
                        ->label('Employer')
                        ->relationship('employerProfile', 'company_name')
                        ->searchable()
                        ->preload()
                        ->required(),
                    Forms\Components\Select::make('hub')
                        ->options(Admin::hubs())
                        ->default('zimbabwe')
                        ->required()
                        ->selectablePlaceholder(false),
                    Forms\Components\TextInput::make('title')->required()->maxLength(255)->columnSpanFull(),
                    Admin::slug('title', JobPost::class)->columnSpanFull(),
                    Forms\Components\Select::make('category')
                        ->options(Admin::categoryNames())
                        ->searchable()
                        ->helperText('Leave blank and the job is filed automatically from its title and text.'),
                    Forms\Components\TextInput::make('location')->label('Town or city')->maxLength(255),
                    Admin::jobBody('description')->required()->maxLength(20000),
                ]),

            Forms\Components\Section::make('Details')
                ->columns(4)
                ->schema([
                    Forms\Components\Select::make('employment_type')
                        ->options(['full_time' => 'Full-time', 'part_time' => 'Part-time', 'contract' => 'Contract', 'internship' => 'Internship', 'temporary' => 'Temporary']),
                    Forms\Components\Select::make('level')
                        ->options(['entry' => 'Entry', 'mid' => 'Mid', 'senior' => 'Senior', 'lead' => 'Lead', 'executive' => 'Executive']),
                    Forms\Components\Select::make('mode')
                        ->label('Work mode')
                        ->options(['onsite' => 'On-site', 'hybrid' => 'Hybrid', 'remote' => 'Remote']),
                    Forms\Components\TextInput::make('country')->maxLength(100),
                ]),

            Forms\Components\Section::make('Pay')
                ->columns(4)
                ->schema([
                    // Whole currency units, as the employer typed them (not cents).
                    Forms\Components\TextInput::make('salary_min')->label('Minimum')->integer()->minValue(0),
                    Forms\Components\TextInput::make('salary_max')->label('Maximum')->integer()->minValue(0)->gte('salary_min'),
                    Forms\Components\TextInput::make('salary_currency')->label('Currency')->length(3)->placeholder('USD'),
                    Forms\Components\Select::make('salary_period')
                        ->label('Per')
                        ->options(['year' => 'Year', 'month' => 'Month', 'week' => 'Week', 'day' => 'Day', 'hour' => 'Hour']),
                ]),

            Forms\Components\Section::make('Applying')
                ->columns(2)
                ->description('Candidates apply on this site and the employer reviews them in the portal. The link is an optional extra.')
                ->schema([
                    Forms\Components\TextInput::make('apply_url')->label('External apply link')->url()->maxLength(255),
                    Forms\Components\TextInput::make('flyer_url')->label('Flyer image link')->url()->maxLength(1000),
                ]),

            Forms\Components\Section::make('Screening questions')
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

            Forms\Components\Section::make('Publishing')
                ->columns(4)
                ->description('Live puts the job on the site (for 30 days unless you set an end date). Any other status takes it off.')
                ->schema([
                    Forms\Components\Select::make('status')
                        ->options(Admin::enum(JobPostStatus::class))
                        ->default(JobPostStatus::Draft->value)
                        ->required()
                        ->selectablePlaceholder(false),
                    Forms\Components\DateTimePicker::make('published_at')->label('Published')->seconds(false),
                    Forms\Components\DateTimePicker::make('expires_at')->label('Expires')->seconds(false),
                    Forms\Components\Toggle::make('is_featured')->label('Featured')->inline(false),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('employerProfile')->withCount('applications'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('title')
                    ->searchable()
                    ->sortable()
                    ->limit(60)
                    ->wrap()
                    ->extraAttributes(['style' => 'min-width: 17rem'])
                    ->description(fn (JobPost $record): string => $record->employerProfile?->company_name ?? 'No employer'),
                Admin::hubColumn(),
                Tables\Columns\TextColumn::make('category')->placeholder('Auto')->toggleable(isToggledHiddenByDefault: true),
                Admin::statusColumn(),
                Tables\Columns\IconColumn::make('is_featured')->label('Featured')->boolean(),
                Tables\Columns\TextColumn::make('applications_count')->label('Applicants')->sortable()->alignEnd(),
                Tables\Columns\TextColumn::make('created_at')->label('Submitted')->since()->sortable()
                    ->tooltip(fn (JobPost $record): ?string => $record->created_at?->format('j M Y H:i')),
                Tables\Columns\TextColumn::make('expires_at')->label('Expires')->date('j M Y')->sortable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('employerProfile.company_name')->label('Employer')->searchable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('location')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('employment_type')->label('Type')->formatStateUsing(fn ($state) => Admin::label($state))->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('approved_at')->dateTime('j M Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('published_at')->dateTime('j M Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('deleted_at')->label('Deleted')->dateTime('j M Y H:i')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(Admin::enum(JobPostStatus::class)),
                Tables\Filters\SelectFilter::make('hub')->options(Admin::hubs()),
                Tables\Filters\SelectFilter::make('category')->options(Admin::categoryNames())->searchable(),
                Tables\Filters\SelectFilter::make('employer')->relationship('employerProfile', 'company_name')->searchable()->preload(),
                Tables\Filters\TernaryFilter::make('is_featured')->label('Featured'),
                Admin::dateFilter('created_at', 'Submitted'),
                Tables\Filters\TrashedFilter::make(),
            ])
            ->actions([
                self::approveAction(),
                self::rejectAction(),
                Admin::viewOnSite(fn (JobPost $record): ?string => self::publicUrl($record)),
                Tables\Actions\EditAction::make(),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\DeleteAction::make()
                        ->modalDescription('The post is taken off the site and moved to the bin. It can be restored.'),
                    Tables\Actions\RestoreAction::make(),
                    Tables\Actions\ForceDeleteAction::make()
                        ->modalDescription('Removes the post and its applications for good. The public listing is closed.'),
                ]),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                    Tables\Actions\RestoreBulkAction::make(),
                ]),
            ]);
    }

    /** Pending (or draft) to live, exactly as the admin API does it. */
    public static function approveAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('approve')
            ->label('Approve')
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading('Approve and publish')
            ->modalDescription('The job goes live on the site now and stays up for '.ApprovalService::LIVE_DAYS.' days.')
            ->visible(fn (JobPost $record): bool => ! $record->trashed() && $record->status === JobPostStatus::Pending)
            ->action(function (JobPost $record): void {
                app(ApprovalService::class)->approveJob(auth()->user(), $record);
                Notification::make()->title('Job approved and published')->success()->send();
            });
    }

    public static function rejectAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('reject')
            ->label(fn (JobPost $record): string => $record->status === JobPostStatus::Live ? 'Unpublish' : 'Reject')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->modalHeading(fn (JobPost $record): string => $record->status === JobPostStatus::Live ? 'Unpublish this job' : 'Reject this job')
            ->modalDescription('The post goes back to the employer as a draft and comes off the site.')
            ->form([
                Forms\Components\Textarea::make('note')->label('Reason (kept in the admin log)')->rows(2)->maxLength(500),
            ])
            ->visible(fn (JobPost $record): bool => ! $record->trashed() && in_array($record->status, [JobPostStatus::Pending, JobPostStatus::Live], true))
            ->action(function (JobPost $record, array $data): void {
                app(ApprovalService::class)->rejectJob(auth()->user(), $record, $data['note'] ?? null);
                Notification::make()->title('Job sent back to draft')->success()->send();
            });
    }

    /** The public page of a live post (its mirrored listing), or null. */
    public static function publicUrl(JobPost $post): ?string
    {
        if ($post->trashed() || ! $post->isPubliclyVisible()) {
            return null;
        }

        $slug = Job::where('job_post_id', $post->id)->value('slug');

        return $slug ? route('jobs.show', $slug) : null;
    }

    /**
     * A post saved as Live from the form gets the same dates an approval sets.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function withLiveDates(array $data, ?JobPost $record = null): array
    {
        if (($data['status'] ?? null) !== JobPostStatus::Live->value) {
            return $data;
        }

        $data['published_at'] = $data['published_at'] ?? now();
        $data['expires_at'] = $data['expires_at'] ?? now()->addDays(ApprovalService::LIVE_DAYS);

        if ($record?->approved_at === null) {
            $data['approved_at'] = now();
        }

        return $data;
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
