<?php

namespace App\Filament\Resources\SubscriberResource\RelationManagers;

use App\Filament\Resources\SubscriberDeliveryResource;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;

/** What this subscriber has been sent, under their edit form. Read only. */
class DeliveriesRelationManager extends RelationManager
{
    protected static string $relationship = 'deliveries';

    protected static ?string $title = 'What they were sent';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return SubscriberDeliveryResource::columns($table, withSubscriber: false)
            ->emptyStateHeading('Nothing sent yet')
            ->emptyStateDescription('Their first alert goes out with the next send that has a matching job.')
            ->paginated([10, 25]);
    }
}
