<?php

namespace App\Filament\Employer\Support;

use App\Support\Spreadsheet;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Illuminate\Support\HtmlString;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;

/**
 * The Import, Export and "Download template" buttons shared by the Jobs and
 * Applicants screens. Excel (.xlsx) and CSV both ways.
 */
final class SheetActions
{
    /** The file picker every import form starts with. */
    public static function upload(): FileUpload
    {
        return FileUpload::make('file')
            ->label('Excel or CSV file')
            ->required()
            ->storeFiles(false)
            ->maxSize(5120)
            ->acceptedFileTypes([
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/vnd.ms-excel',
                'text/csv',
                'text/plain',
                'application/csv',
            ])
            ->helperText('The first row must be the column headings. Up to '.number_format(Spreadsheet::MAX_ROWS).' rows.');
    }

    /** A line of help listing the headings an import understands. */
    public static function columnsHelp(string $columns): Placeholder
    {
        return Placeholder::make('columns')
            ->label('Columns')
            ->content(new HtmlString(e($columns).' Use "Download template" for a ready-made sheet.'));
    }

    public static function format(): Radio
    {
        return Radio::make('format')
            ->label('File type')
            ->options(Spreadsheet::xlsxAvailable()
                ? ['xlsx' => 'Excel (.xlsx)', 'csv' => 'CSV']
                : ['csv' => 'CSV (opens in Excel)'])
            ->default(Spreadsheet::xlsxAvailable() ? 'xlsx' : 'csv')
            ->inline()
            ->required();
    }

    /**
     * Read the uploaded sheet from an import form, or tell the user why it
     * could not be read and return null.
     *
     * @param  array<string, mixed>  $data
     * @return array{headings: list<string>, rows: list<array<string, string>>, truncated: bool}|null
     */
    public static function read(array $data): ?array
    {
        $file = $data['file'] ?? null;
        $file = is_array($file) ? reset($file) : $file;

        if (! $file instanceof TemporaryUploadedFile) {
            Notification::make()->title('Choose a file to import')->danger()->send();

            return null;
        }

        try {
            $sheet = Spreadsheet::read($file->getRealPath(), $file->getClientOriginalExtension());
        } catch (Throwable $e) {
            Notification::make()
                ->title('That file could not be read')
                ->body($e instanceof \InvalidArgumentException ? $e->getMessage() : 'Check it is an Excel (.xlsx) or CSV file and try again.')
                ->danger()
                ->send();

            return null;
        }

        if ($sheet['rows'] === []) {
            Notification::make()->title('No rows found')->body('The sheet needs a heading row and at least one row under it.')->warning()->send();

            return null;
        }

        return $sheet;
    }

    /**
     * Report an import: how many rows went in and, row by row, why any did not.
     *
     * @param  list<string>  $skipped
     */
    public static function report(string $done, array $skipped, bool $truncated = false): void
    {
        $lines = array_slice($skipped, 0, 8);
        if (count($skipped) > 8) {
            $lines[] = 'and '.(count($skipped) - 8).' more.';
        }
        if ($truncated) {
            $lines[] = 'Only the first '.number_format(Spreadsheet::MAX_ROWS).' rows were read.';
        }

        $notification = Notification::make()
            ->title($done)
            ->body($lines === [] ? null : new HtmlString(implode('<br>', array_map('e', $lines))));

        ($skipped === [] ? $notification->success() : $notification->warning()->persistent())->send();
    }

    /**
     * @param  array<int, array<int, mixed>>  $template  heading row, then example rows
     */
    public static function template(string $name, array $template): Action
    {
        return Action::make('template')
            ->label('Download template')
            ->icon('heroicon-o-document-arrow-down')
            ->action(fn () => Spreadsheet::download($name, $template[0], array_slice($template, 1)));
    }
}
