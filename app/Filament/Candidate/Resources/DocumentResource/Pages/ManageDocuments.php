<?php

namespace App\Filament\Candidate\Resources\DocumentResource\Pages;

use App\Domains\Candidate\Models\Document;
use App\Filament\Candidate\Resources\DocumentResource;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ManageDocuments extends ManageRecords
{
    protected static string $resource = DocumentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('upload')
                ->label('Upload a document')
                ->icon('heroicon-o-arrow-up-tray')
                ->modalWidth('lg')
                ->modalSubmitActionLabel('Upload')
                ->form([
                    Forms\Components\Select::make('type')
                        ->label('What is it')
                        ->options(DocumentResource::TYPES)
                        ->default('cv_upload')
                        ->required()
                        ->selectablePlaceholder(false),
                    Forms\Components\FileUpload::make('file')
                        ->required()
                        ->storeFiles(false)
                        ->maxSize(10240)
                        ->acceptedFileTypes([
                            'application/pdf',
                            'application/msword',
                            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                            'image/jpeg',
                            'image/png',
                        ])
                        ->helperText('PDF, Word, JPG or PNG, up to 10 MB. Only you can open it here.'),
                ])
                ->action(function (array $data): void {
                    $file = is_array($data['file']) ? reset($data['file']) : $data['file'];

                    if (! $file instanceof TemporaryUploadedFile) {
                        Notification::make()->title('Choose a file to upload')->danger()->send();

                        return;
                    }

                    $userId = auth()->id();

                    Document::create([
                        'user_id' => $userId,
                        'type' => $data['type'],
                        'disk' => DocumentResource::DISK,
                        // Same folder the API uses, so both list the same files.
                        'path' => $file->store("candidate/{$userId}/documents", DocumentResource::DISK),
                        'original_name' => $file->getClientOriginalName(),
                        'mime_type' => $file->getMimeType(),
                        'size' => $file->getSize(),
                    ]);

                    Notification::make()->title('Document uploaded')->success()->send();
                }),
        ];
    }
}
