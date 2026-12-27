<?php

namespace App\Filament\Employer\Resources\ApplicationResource\Pages;

use App\Domains\Employer\Enums\ApplicationStatus;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Employer\Services\ApplicantSheet;
use App\Filament\Employer\Resources\ApplicationResource;
use App\Filament\Employer\Support\Hiring;
use App\Filament\Employer\Support\SheetActions;
use App\Filament\Support\Panels;
use App\Support\Spreadsheet;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListApplications extends ListRecords
{
    protected static string $resource = ApplicationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\ActionGroup::make([
                Actions\Action::make('import')
                    ->label('Import from Excel')
                    ->icon('heroicon-o-arrow-up-tray')
                    ->modalHeading('Import applicants')
                    ->modalDescription('For people who applied by email, in person or through another system. Importing the same sheet again updates those rows instead of adding them twice.')
                    ->modalSubmitActionLabel('Import')
                    ->form([
                        SheetActions::upload(),
                        Forms\Components\Select::make('job_post_id')
                            ->label('Job for rows without one')
                            ->options(fn (): array => Hiring::jobOptions())
                            ->searchable()
                            ->helperText('Used when the sheet has no Job column, or a row leaves it blank.'),
                        SheetActions::columnsHelp('Name or Email is needed. Optional: Phone, Job (the title of one of your jobs), Status, Rating (1 to 5), Tags, Source, Applied on, Notes.'),
                    ])
                    ->action(function (array $data): void {
                        $sheet = SheetActions::read($data);
                        $profile = Panels::employerProfile();

                        if ($sheet === null || $profile === null) {
                            return;
                        }

                        $job = filled($data['job_post_id'] ?? null)
                            ? JobPost::query()->where('employer_profile_id', $profile->id)->find($data['job_post_id'])
                            : null;

                        $result = app(ApplicantSheet::class)->import($profile, $sheet['rows'], (int) auth()->id(), $job);

                        SheetActions::report(
                            $result['created'].' added, '.$result['updated'].' updated',
                            $result['skipped'],
                            $sheet['truncated'],
                        );
                    }),
                Actions\Action::make('export')
                    ->label('Export to Excel')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->modalHeading('Export applicants')
                    ->modalDescription('Exports the list as it is filtered now: the tab, the filters and the search all apply.')
                    ->modalSubmitActionLabel('Export')
                    ->form([SheetActions::format()])
                    ->action(fn (array $data) => Spreadsheet::download(
                        'applicants',
                        ApplicantSheet::HEADINGS,
                        app(ApplicantSheet::class)->rows($this->getFilteredSortedTableQuery()),
                        $data['format'],
                    )),
                SheetActions::template('applicants-import-template', ApplicantSheet::TEMPLATE),
            ])
                ->label('Excel')
                ->icon('heroicon-o-table-cells')
                ->color('gray')
                ->button(),
            Actions\CreateAction::make()
                ->label('Add applicant')
                ->modalHeading('Add an applicant')
                ->createAnother(false)
                ->mutateFormDataUsing(function (array $data): array {
                    // The applicant has no account here; the job must be one of yours.
                    abort_unless(array_key_exists((int) $data['job_post_id'], Hiring::jobOptions()), 403);

                    $data['candidate_user_id'] = null;
                    $data['applied_at'] = now();

                    return $data;
                }),
        ];
    }

    public function getTabs(): array
    {
        $counts = ApplicationResource::getEloquentQuery()
            ->reorder()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->toBase()
            ->pluck('total', 'status');

        $tabs = ['all' => Tab::make('All')->badge((int) $counts->sum() ?: null)];

        foreach (ApplicationStatus::cases() as $status) {
            $count = (int) ($counts[$status->value] ?? 0);

            // The quiet stages only take a tab once someone is in them.
            if ($count === 0 && in_array($status, [ApplicationStatus::Reviewed, ApplicationStatus::Offer, ApplicationStatus::Withdrawn], true)) {
                continue;
            }

            $tabs[$status->value] = Tab::make($status->label())
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', $status->value))
                ->badge($count ?: null)
                ->badgeColor($status->color());
        }

        return $tabs;
    }
}
