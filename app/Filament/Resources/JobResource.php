<?php

namespace App\Filament\Resources;

use App\Domains\Admin\Services\JobListingModeration;
use App\Domains\Jobs\Enums\EmploymentType;
use App\Domains\Jobs\Enums\ExperienceLevel;
use App\Domains\Jobs\Enums\JobStatus;
use App\Domains\Jobs\Enums\WorkMode;
use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\Job;
use App\Filament\Resources\JobResource\Pages;
use App\Filament\Support\Admin;
use App\Filament\Support\SeoAction;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

/**
 * The public job listings (job_listings): scraped jobs, employer posts that
 * went live, and jobs an admin adds by hand.
 */
class JobResource extends Resource
{
    protected static ?string $model = Job::class;

    protected static ?string $navigationGroup = 'Jobs';

    protected static ?string $navigationIcon = 'heroicon-o-briefcase';

    protected static ?string $navigationLabel = 'Job listings';

    protected static ?string $modelLabel = 'job listing';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'title';

    public static function getGloballySearchableAttributes(): array
    {
        return ['title', 'company.name'];
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return array_filter([
            'Company' => $record->company?->name,
            'Status' => Admin::label($record->status),
        ]);
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->with('company');
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Placeholder::make('post_backed_notice')
                ->hiddenLabel()
                ->columnSpanFull()
                ->visible(fn (?Job $record): bool => $record?->job_post_id !== null)
                ->content(fn (?Job $record) => new HtmlString(
                    'This listing mirrors an employer job post. It is rewritten every time that post is saved, so edit the '
                    .'<a class="underline font-medium" href="'.e(JobPostResource::getUrl('edit', ['record' => $record->job_post_id])).'">job post</a>'
                    .' instead. Only a locked category is kept from this screen.'
                )),

            Forms\Components\Placeholder::make('scraped_notice')
                ->hiddenLabel()
                ->columnSpanFull()
                ->visible(fn (?Job $record): bool => $record !== null && $record->job_post_id === null && filled($record->source_name))
                ->content(fn (?Job $record) => 'Collected from '.$record->source_name.'. While the source still lists this job, the next collection run refreshes its text, dates and pay. A locked category and a Closed status are kept.'),

            Forms\Components\Section::make('Listing')
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('title')->required()->maxLength(255)->columnSpanFull(),
                    Admin::slug('title', Job::class)->columnSpanFull(),
                    Forms\Components\Select::make('hub_id')
                        ->label('Hub')
                        ->relationship('hub', 'name')
                        ->required()
                        ->preload(),
                    Forms\Components\Select::make('company_id')
                        ->label('Company')
                        ->relationship('company', 'name')
                        ->searchable()
                        ->createOptionForm([
                            Forms\Components\TextInput::make('name')->required()->maxLength(255),
                            Forms\Components\TextInput::make('website')->url()->maxLength(255),
                        ])
                        ->createOptionUsing(fn (array $data): int => Company::create([
                            'name' => $data['name'],
                            'slug' => Admin::uniqueSlug($data['name'], Company::class),
                            'website' => $data['website'] ?? null,
                        ])->getKey()),
                    Forms\Components\Select::make('category_id')
                        ->label('Category')
                        ->relationship('category', 'name', fn (Builder $query) => $query->orderBy('position'))
                        ->preload()
                        ->searchable()
                        ->live()
                        ->afterStateUpdated(fn (Forms\Set $set, $state) => $set('category_locked', filled($state)))
                        ->helperText('Leave blank on a new job and it is filed automatically from the title and text.'),
                    Forms\Components\Toggle::make('category_locked')
                        ->label('Lock category')
                        ->inline(false)
                        ->helperText('On: automatic re-filing (jobs:recategorize, re-collection) keeps this category.'),
                    Admin::jobBody('description'),
                ]),

            Forms\Components\Section::make('Details')
                ->columns(3)
                ->schema([
                    Forms\Components\Select::make('location_id')
                        ->label('Location')
                        ->relationship('location', 'name')
                        ->searchable()
                        ->preload(),
                    Forms\Components\TextInput::make('location_label')
                        ->label('Location as shown')
                        ->maxLength(255)
                        ->helperText('For example "Harare" or "Miami, USA".'),
                    Forms\Components\Toggle::make('is_remote')->label('Remote role')->inline(false),
                    Forms\Components\Select::make('employment_type')->options(Admin::enumValues(EmploymentType::class)),
                    Forms\Components\Select::make('experience_level')->options(Admin::enumValues(ExperienceLevel::class)),
                    Forms\Components\Select::make('work_mode')->options(Admin::enumValues(WorkMode::class)),
                ]),

            Forms\Components\Section::make('Pay')
                ->columns(3)
                ->collapsed(fn (?Job $record): bool => $record !== null && blank($record->salary_display) && $record->salary_min === null)
                ->schema([
                    Forms\Components\TextInput::make('salary_display')
                        ->label('Pay as shown')
                        ->maxLength(255)
                        ->helperText('Free text, for example "USD 800 - 1,200 / month".')
                        ->columnSpanFull(),
                    Admin::money('salary_min')->label('Minimum'),
                    Admin::money('salary_max')->label('Maximum'),
                    Forms\Components\TextInput::make('salary_currency')->label('Currency')->length(3)->placeholder('USD'),
                    Forms\Components\Select::make('salary_period')
                        ->label('Per')
                        ->options(['year' => 'Year', 'month' => 'Month', 'week' => 'Week', 'day' => 'Day', 'hour' => 'Hour']),
                    Forms\Components\Toggle::make('salary_is_competitive')->label('Show "Competitive"')->inline(false),
                ]),

            Forms\Components\Section::make('How to apply')
                ->columns(2)
                ->description('The Apply button is chosen from these: instructions first, then the link. Employer posts always apply on this site.')
                ->schema([
                    Forms\Components\TextInput::make('apply_url')->label('Apply link')->url()->maxLength(255),
                    Forms\Components\Placeholder::make('apply_method_now')
                        ->label('Apply button now')
                        ->content(fn (?Job $record): string => $record ? Admin::label($record->apply_method) : 'Set when saved'),
                    Forms\Components\Textarea::make('application_instructions')
                        ->label('Application instructions')
                        ->rows(4)
                        ->helperText('For example the email address to send a CV to and the closing date.')
                        ->columnSpanFull(),
                    Forms\Components\TextInput::make('flyer_url')->label('Flyer image or PDF link')->maxLength(1000)->columnSpanFull(),
                    Forms\Components\TextInput::make('source_name')->label('Source')->maxLength(255)->helperText('Where the job was found. Blank for our own jobs.'),
                    Forms\Components\TextInput::make('source_url')->label('Source link')->url()->maxLength(255),
                ]),

            Forms\Components\Section::make('Publishing')
                ->columns(4)
                ->schema([
                    Forms\Components\Select::make('status')
                        ->options(Admin::enum(JobStatus::class))
                        ->default(JobStatus::Published->value)
                        ->required()
                        ->selectablePlaceholder(false),
                    Forms\Components\DateTimePicker::make('published_at')->label('Published')->seconds(false)->default(fn () => now()),
                    Forms\Components\DateTimePicker::make('deadline_at')->label('Closing date')->seconds(false)->default(fn () => now()->addDays(30)),
                    Forms\Components\Toggle::make('is_featured')->label('Featured')->inline(false),
                ]),

            Forms\Components\Section::make('Cruise and remote extras')
                ->columns(3)
                ->collapsed()
                ->schema([
                    Forms\Components\TextInput::make('cruise_line')->maxLength(255),
                    Forms\Components\TextInput::make('cruise_contract_duration')->label('Contract length')->maxLength(255),
                    Forms\Components\Toggle::make('cruise_zw_eligible')->label('Open to Zimbabweans')->inline(false),
                    Forms\Components\TagsInput::make('cruise_certifications')->label('Certifications needed')->columnSpanFull(),
                    Forms\Components\TextInput::make('remote_eligibility_label')->label('Remote eligibility')->maxLength(255),
                    Forms\Components\TextInput::make('remote_time_zone')->label('Time zone')->maxLength(255),
                    Forms\Components\TextInput::make('remote_salary_currency')->label('Remote pay currency')->length(3),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['company', 'category', 'hub', 'jobPost']))
            ->defaultSort('published_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('title')
                    ->searchable()
                    ->sortable()
                    ->limit(60)
                    ->description(fn (Job $record): string => $record->company?->name ?? 'No company')
                    ->wrap()
                    ->extraAttributes(['style' => 'min-width: 13rem']),
                Tables\Columns\TextColumn::make('hub.name')->label('Hub')->badge()->color('gray'),
                Tables\Columns\TextColumn::make('category.name')
                    ->label('Category')
                    ->placeholder('Unfiled')
                    ->icon(fn (Job $record): ?string => $record->category_locked ? 'heroicon-m-lock-closed' : null)
                    ->toggleable(),
                Admin::statusColumn(),
                Tables\Columns\IconColumn::make('is_featured')->label('Featured')->boolean()->sortable(),
                Tables\Columns\TextColumn::make('published_at')->label('Published')->since()->sortable()
                    ->tooltip(fn (Job $record): ?string => $record->published_at?->format('j M Y H:i')),
                Tables\Columns\TextColumn::make('deadline_at')->label('Closes')->date('j M Y')->sortable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('source_name')->label('Source')->placeholder('Employer / own')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('company.name')->label('Company')->searchable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('location_label')->label('Location')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('employment_type')->label('Type')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('apply_method')->label('Apply via')->formatStateUsing(fn ($state) => Admin::label($state))->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('slug')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('created_at')->label('Added')->dateTime('j M Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')->label('Updated')->dateTime('j M Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(Admin::enum(JobStatus::class)),
                Tables\Filters\SelectFilter::make('hub')->relationship('hub', 'name'),
                Tables\Filters\SelectFilter::make('category')
                    ->relationship('category', 'name', fn (Builder $query) => $query->orderBy('position'))
                    ->searchable()
                    ->preload(),
                Tables\Filters\TernaryFilter::make('is_featured')->label('Featured'),
                Tables\Filters\SelectFilter::make('origin')
                    ->label('Origin')
                    ->options(['employer' => 'Employer posts', 'collected' => 'Collected from sources', 'manual' => 'Added by hand'])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'employer' => $query->whereNotNull('job_post_id'),
                        'collected' => $query->whereNull('job_post_id')->whereNotNull('source_name'),
                        'manual' => $query->whereNull('job_post_id')->whereNull('source_name'),
                        default => $query,
                    }),
                Tables\Filters\SelectFilter::make('source_name')
                    ->label('Source')
                    ->options(fn (): array => \App\Domains\Aggregation\Models\Source::query()->orderBy('name')->pluck('name', 'name')->all())
                    ->searchable(),
                Admin::dateFilter('published_at', 'Published'),
            ])
            ->actions([
                Admin::viewOnSite(fn (Job $record): ?string => in_array($record->status, [JobStatus::Published, JobStatus::Expired], true)
                    ? route('jobs.show', $record->slug)
                    : null),
                SeoAction::make(fn (Job $record): string => '/jobs/'.$record->slug),
                Tables\Actions\EditAction::make(),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('close')
                        ->label('Close')
                        ->icon('heroicon-o-x-circle')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->modalDescription('The job comes off the site straight away. It stays closed even if its source lists it again.')
                        ->visible(fn (Job $record): bool => $record->status === JobStatus::Published)
                        ->action(function (Job $record): void {
                            app(JobListingModeration::class)->close(auth()->user(), $record);
                            Notification::make()->title('Job closed')->success()->send();
                        }),
                    Tables\Actions\Action::make('reopen')
                        ->label('Reopen')
                        ->icon('heroicon-o-arrow-path')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalDescription('Publishes the job again. If its closing date has passed it gets 30 more days.')
                        ->visible(fn (Job $record): bool => $record->status !== JobStatus::Published)
                        ->action(function (Job $record): void {
                            app(JobListingModeration::class)->reopen(auth()->user(), $record);
                            Notification::make()->title('Job reopened')->success()->send();
                        }),
                    Tables\Actions\Action::make('feature')
                        ->label(fn (Job $record): string => $record->is_featured ? 'Remove featured' : 'Feature')
                        ->icon('heroicon-o-star')
                        ->action(function (Job $record): void {
                            $job = app(JobListingModeration::class)->setFeatured(auth()->user(), $record, ! $record->is_featured);
                            Notification::make()->title($job->is_featured ? 'Job featured' : 'Featured removed')->success()->send();
                        }),
                    Tables\Actions\Action::make('change_category')
                        ->label('Change category')
                        ->icon('heroicon-o-tag')
                        ->form([self::categoryPicker()])
                        ->fillForm(fn (Job $record): array => ['category_id' => $record->category_id])
                        ->action(function (Job $record, array $data): void {
                            app(JobListingModeration::class)->setCategory(auth()->user(), $record, Category::findOrFail($data['category_id']));
                            Notification::make()->title('Category changed and locked')->success()->send();
                        }),
                    Tables\Actions\DeleteAction::make()
                        ->modalDescription('Deletes the listing for good. A job that its source still lists will be collected again: use Close to keep it off the site.'),
                ]),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('close')
                        ->label('Close selected')
                        ->icon('heroicon-o-x-circle')
                        ->requiresConfirmation()
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): void {
                            $records->each(fn (Job $job) => app(JobListingModeration::class)->close(auth()->user(), $job));
                            Notification::make()->title($records->count().' job(s) closed')->success()->send();
                        }),
                    Tables\Actions\BulkAction::make('change_category')
                        ->label('Change category')
                        ->icon('heroicon-o-tag')
                        ->form([self::categoryPicker()])
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records, array $data): void {
                            $category = Category::findOrFail($data['category_id']);
                            $records->each(fn (Job $job) => app(JobListingModeration::class)->setCategory(auth()->user(), $job, $category));
                            Notification::make()->title($records->count().' job(s) moved to '.$category->name)->success()->send();
                        }),
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    private static function categoryPicker(): Forms\Components\Select
    {
        return Forms\Components\Select::make('category_id')
            ->label('Category')
            ->options(fn (): array => Category::query()->orderBy('position')->pluck('name', 'id')->all())
            ->searchable()
            ->required()
            ->helperText('The choice is locked, so automatic re-filing will not change it back.');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListJobs::route('/'),
            'create' => Pages\CreateJob::route('/create'),
            'edit' => Pages\EditJob::route('/{record}/edit'),
        ];
    }
}
