<?php

namespace App\Filament\Resources\AutoApplyProfileResource\Pages;

use App\Domains\AutoApply\Models\AutoApplyProfile;
use App\Domains\AutoApply\Services\AutoApply;
use App\Filament\Resources\AutoApplyProfileResource;
use App\Models\User;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageAutoApplyProfiles extends ManageRecords
{
    protected static string $resource = AutoApplyProfileResource::class;

    /** What still has to be set on the server, or that everything is. */
    public function getSubheading(): ?string
    {
        $problems = app(AutoApply::class)->problems();

        return $problems === []
            ? 'Running: new adverts are checked every quarter of an hour for everyone who is allowed and switched on.'
            : 'Not running yet. '.implode(' ', $problems);
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('allow')
                ->label('Allow a job seeker')
                ->icon('heroicon-o-user-plus')
                ->modalWidth('md')
                ->modalDescription('They can then switch auto apply on in their account. Each application written costs the site a little.')
                ->form([
                    Forms\Components\TextInput::make('email')->label('Their account email')->email()->required(),
                ])
                ->action(function (array $data): void {
                    $user = User::query()->where('email', strtolower(trim($data['email'])))->first();

                    if ($user === null || ! $user->isCandidate()) {
                        Notification::make()->title('No job seeker account has that email')->body('They need to register at /account first.')->danger()->send();

                        return;
                    }

                    AutoApplyProfile::for($user)->forceFill(['allowed' => true])->save();
                    Notification::make()->title("{$user->name} may now use auto apply")->success()->send();
                }),
        ];
    }
}
