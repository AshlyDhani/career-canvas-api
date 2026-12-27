<?php

namespace App\Filament\Employer\Resources\JobPostResource\Pages;

use App\Domains\Employer\Enums\JobPostStatus;
use App\Domains\Employer\Services\JobPostSheet;
use App\Filament\Employer\Resources\JobPostResource;
use App\Filament\Employer\Support\SheetActions;
use App\Filament\Support\Panels;
use App\Support\Spreadsheet;
use Filament\Actions;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListJobPosts extends ListRecords
{
    protected static string $resource = JobPostResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\ActionGroup::make([
                Actions\Action::make('import')
                    ->label('Import from Excel')
                    ->icon('heroicon-o-arrow-up-tray')
                    ->modalHeading('Import jobs')
                    ->modalDescription('Each row becomes a draft job. Check it, then submit it for review. Rows whose title you already have are skipped.')
                    ->modalSubmitActionLabel('Import')
                    ->form([
                        SheetActions::upload(),
                        SheetActions::columnsHelp('Title and Description are needed. Optional: Category, Hub, Town or city, Country, Employment type, Level, Work mode, Salary min, Salary max, Currency, Salary per, Apply link.'),
                    ])
                    ->action(function (array $data): void {
                        $sheet = SheetActions::read($data);
                        $profile = Panels::employerProfile();

                        if ($sheet === null || $profile === null) {
                            return;
                        }

                        $result = app(JobPostSheet::class)->import($profile, $sheet['rows']);

                        SheetActions::report(
                            $result['created'].' '.str('job')->plural($result['created']).' imported as drafts',
                            $result['skipped'],
                            $sheet['truncated'],
                        );
                    }),
                Actions\Action::make('export')
                    ->label('Export to Excel')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->modalHeading('Export jobs')
                    ->modalDescription('Exports the jobs in the list as it is filtered now.')
                    ->modalSubmitActionLabel('Export')
                    ->form([SheetActions::format()])
                    ->action(fn (array $data) => Spreadsheet::download(
                        'jobs',
                        JobPostSheet::HEADINGS,
                        app(JobPostSheet::class)->rows($this->getFilteredSortedTableQuery()),
                        $data['format'],
                    )),
                SheetActions::template('jobs-import-template', JobPostSheet::TEMPLATE),
            ])
                ->label('Excel')
                ->icon('heroicon-o-table-cells')
                ->color('gray')
                ->button(),
            Actions\CreateAction::make()->label('Post a job'),
        ];
    }

    public function getTabs(): array
    {
        $status = fn (JobPostStatus ...$statuses) => fn (Builder $query) => $query->whereIn('status', array_map(fn (JobPostStatus $s) => $s->value, $statuses));

        return [
            'all' => Tab::make('All'),
            'live' => Tab::make('Live')->modifyQueryUsing($status(JobPostStatus::Live)),
            'pending' => Tab::make('In review')->modifyQueryUsing($status(JobPostStatus::Pending)),
            'draft' => Tab::make('Drafts')->modifyQueryUsing($status(JobPostStatus::Draft)),
            'ended' => Tab::make('Closed')->modifyQueryUsing($status(JobPostStatus::Closed, JobPostStatus::Expired)),
        ];
    }
}
