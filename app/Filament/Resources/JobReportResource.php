<?php

namespace App\Filament\Resources;

use App\Domains\Admin\Enums\ReportReason;
use App\Domains\Admin\Enums\ReportStatus;
use App\Domains\Admin\Models\JobReport;
use App\Domains\Admin\Services\JobReportReview;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Jobs\Models\Job;
use App\Filament\Resources\JobReportResource\Pages;
use App\Filament\Support\Admin;
use Filament\Forms;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * "Report this job" tickets from visitors. What was reported is not edited: an
 * admin reads it, deals with the job, then upholds or dismisses the report.
 */
class JobReportResource extends Resource
{
    protected static ?string $model = JobReport::class;

    protected static ?string $navigationGroup = 'People';

    protected static ?string $navigationIcon = 'heroicon-o-flag';

    protected static ?string $navigationLabel = 'Reported jobs';

    protected static ?string $modelLabel = 'job report';

    protected static ?int $navigationSort = 3;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = JobReport::pending()->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    /** The reported job (a listing or an employer post), or null when it is gone. */
    public static function reportedJob(JobReport $report): Job|JobPost|null
    {
        return $report->job_type === 'post'
            ? JobPost::withTrashed()->find($report->job_id)
            : Job::find($report->job_id);
    }

    public static function jobAdminUrl(JobReport $report): ?string
    {
        $job = self::reportedJob($report);

        return match (true) {
            $job instanceof JobPost => JobPostResource::getUrl('edit', ['record' => $job]),
            $job instanceof Job => JobResource::getUrl('edit', ['record' => $job]),
            default => null,
        };
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Report')
                ->columns(3)
                ->schema([
                    Infolists\Components\TextEntry::make('job_id')
                        ->label('Job')
                        ->formatStateUsing(fn (JobReport $record): string => self::reportedJob($record)?->title ?? 'Job no longer exists')
                        ->url(fn (JobReport $record): ?string => self::jobAdminUrl($record))
                        ->color('primary')
                        ->columnSpan(2),
                    Infolists\Components\TextEntry::make('status')->badge()
                        ->formatStateUsing(fn ($state) => Admin::label($state))
                        ->color(fn ($state) => Admin::statusColor($state)),
                    Infolists\Components\TextEntry::make('reason')->formatStateUsing(fn ($state) => Admin::label($state)),
                    Infolists\Components\TextEntry::make('reporter.email')->label('Reported by')->placeholder('Anonymous visitor'),
                    Infolists\Components\TextEntry::make('created_at')->label('Reported')->dateTime('j M Y H:i'),
                    Infolists\Components\TextEntry::make('details')->placeholder('No details given.')->columnSpanFull(),
                    Infolists\Components\TextEntry::make('reviewedBy.email')->label('Reviewed by')->placeholder('Not reviewed'),
                    Infolists\Components\TextEntry::make('reviewed_at')->dateTime('j M Y H:i')->placeholder('Not reviewed'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('reporter'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('job_id')
                    ->label('Job')
                    ->formatStateUsing(fn (JobReport $record): string => self::reportedJob($record)?->title ?? 'Job no longer exists')
                    ->description(fn (JobReport $record): string => $record->job_type === 'post' ? 'Employer post' : 'Job listing')
                    ->url(fn (JobReport $record): ?string => self::jobAdminUrl($record))
                    ->limit(55)
                    ->weight('medium'),
                Tables\Columns\TextColumn::make('reason')->formatStateUsing(fn ($state) => Admin::label($state))->badge()
                    ->color(fn ($state) => in_array(is_object($state) ? $state->value : $state, ['scam', 'misleading'], true) ? 'danger' : 'gray'),
                Tables\Columns\TextColumn::make('details')->limit(50)->placeholder('None')->toggleable(),
                Tables\Columns\TextColumn::make('reporter.email')->label('Reported by')->placeholder('Anonymous')->toggleable(),
                Admin::statusColumn(),
                Tables\Columns\TextColumn::make('created_at')->label('Reported')->since()->sortable()
                    ->tooltip(fn (JobReport $record): ?string => $record->created_at?->format('j M Y H:i')),
                Tables\Columns\TextColumn::make('reviewed_at')->dateTime('j M Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(Admin::enum(ReportStatus::class)),
                Tables\Filters\SelectFilter::make('reason')->options(Admin::enum(ReportReason::class)),
                Admin::dateFilter('created_at', 'Reported'),
            ])
            ->actions([
                Tables\Actions\Action::make('uphold')
                    ->label('Uphold')
                    ->icon('heroicon-o-shield-check')
                    ->color('success')
                    ->modalHeading('Uphold this report')
                    ->modalDescription('Records that the report was right and you dealt with the job. Close or delete the job itself from its own screen first.')
                    ->form([Forms\Components\Textarea::make('note')->label('What was done (optional)')->rows(2)->maxLength(500)])
                    ->visible(fn (JobReport $record): bool => $record->status === ReportStatus::Pending)
                    ->action(function (JobReport $record, array $data): void {
                        app(JobReportReview::class)->review(auth()->user(), $record, true, $data['note'] ?? null);
                        Notification::make()->title('Report upheld')->success()->send();
                    }),
                Tables\Actions\Action::make('dismiss')
                    ->label('Dismiss')
                    ->icon('heroicon-o-x-mark')
                    ->color('gray')
                    ->form([Forms\Components\Textarea::make('note')->label('Why (optional)')->rows(2)->maxLength(500)])
                    ->visible(fn (JobReport $record): bool => $record->status === ReportStatus::Pending)
                    ->action(function (JobReport $record, array $data): void {
                        app(JobReportReview::class)->review(auth()->user(), $record, false, $data['note'] ?? null);
                        Notification::make()->title('Report dismissed')->success()->send();
                    }),
                Tables\Actions\ViewAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListJobReports::route('/'),
        ];
    }
}
