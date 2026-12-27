<?php

namespace App\Filament\Support;

use App\Domains\Jobs\Enums\HubSlug;
use App\Domains\Jobs\Support\CategoryTaxonomy;
use App\Support\SafeHtml;
use BackedEnum;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Get;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Forms\Components\DatePicker;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Small building blocks shared by the admin panel resources, so every screen
 * labels hubs, statuses, slugs and job bodies the same way.
 */
class Admin
{
    /** The three hubs, keyed by slug. */
    public static function hubs(): array
    {
        return [
            HubSlug::Zimbabwe->value => 'Zimbabwe',
            HubSlug::CruiseShip->value => 'Cruise ship',
            HubSlug::Remote->value => 'Remote',
        ];
    }

    /** Fixed category names (employer posts store the name, not an id). */
    public static function categoryNames(): array
    {
        $names = CategoryTaxonomy::names();

        return array_combine($names, $names);
    }

    /**
     * Options for a Select from a backed enum: value => readable label.
     *
     * @param  class-string<BackedEnum>  $enum
     */
    public static function enum(string $enum): array
    {
        $options = [];
        foreach ($enum::cases() as $case) {
            $options[$case->value] = self::label($case);
        }

        return $options;
    }

    /**
     * Options whose stored value is already the label ("Full-time", "On-site").
     *
     * @param  class-string<BackedEnum>  $enum
     */
    public static function enumValues(string $enum): array
    {
        $values = array_map(fn (BackedEnum $case) => (string) $case->value, $enum::cases());

        return array_combine($values, $values);
    }

    /** "bank_transfer" / PaymentMethod::BankTransfer to "Bank transfer". */
    public static function label(mixed $state): string
    {
        $value = $state instanceof BackedEnum ? (string) $state->value : (string) $state;

        return $value === '' ? '' : Str::ucfirst(str_replace(['_', '-'], ' ', $value));
    }

    /** Badge colour for any of the status vocabularies used across the models. */
    public static function statusColor(mixed $state): string
    {
        $value = $state instanceof BackedEnum ? (string) $state->value : (string) $state;

        return match ($value) {
            'published', 'live', 'verified', 'approved', 'paid', 'confirmed', 'active', 'success', 'actioned', 'hired', 'accepted' => 'success',
            'pending', 'queued', 'running', 'new', 'draft', 'shortlisted', 'reviewed' => 'warning',
            'rejected', 'failed', 'cancelled', 'declined' => 'danger',
            default => 'gray',
        };
    }

    /** A status badge column that works for enum casts and plain strings. */
    public static function statusColumn(string $name = 'status', ?string $label = null): TextColumn
    {
        return TextColumn::make($name)
            ->label($label ?? Str::headline($name))
            ->badge()
            ->formatStateUsing(fn ($state) => self::label($state))
            ->color(fn ($state) => self::statusColor($state))
            ->sortable();
    }

    public static function hubColumn(string $name = 'hub'): TextColumn
    {
        return TextColumn::make($name)
            ->label('Hub')
            ->badge()
            ->color('gray')
            ->formatStateUsing(fn ($state) => self::hubs()[$state] ?? self::label($state))
            ->placeholder('All hubs');
    }

    /** Money stored in minor units (cents) shown as "USD 10.00". */
    public static function moneyColumn(string $name = 'amount', string $currencyColumn = 'currency'): TextColumn
    {
        return TextColumn::make($name)
            ->label('Amount')
            ->formatStateUsing(fn ($state, Model $record) => trim(($record->{$currencyColumn} ?? '').' '.number_format(((int) $state) / 100, 2)))
            ->sortable();
    }

    /**
     * Input for an amount stored in minor units (cents): shown and typed as
     * whole currency, saved as cents.
     */
    public static function money(string $name): TextInput
    {
        return TextInput::make($name)
            ->numeric()
            ->minValue(0)
            ->formatStateUsing(fn ($state) => $state === null || $state === '' ? null : ((int) $state) / 100)
            ->dehydrateStateUsing(fn ($state) => $state === null || $state === '' ? null : (int) round(((float) $state) * 100));
    }

    /**
     * Slug input that fills itself in. Left blank it is built from $from and
     * made unique in the model's table; typed in, it is normalised.
     *
     * @param  class-string<Model>  $model
     */
    public static function slug(string $from, string $model): TextInput
    {
        return TextInput::make('slug')
            ->maxLength(255)
            ->unique($model, 'slug', ignoreRecord: true)
            ->helperText('The page address. Leave blank to build it from the '.str_replace('_', ' ', $from).'.')
            ->dehydrateStateUsing(function (?string $state, Get $get, ?Model $record) use ($from, $model): string {
                if (filled($state)) {
                    return Str::slug($state);
                }

                return self::uniqueSlug((string) $get($from), $model, $record);
            });
    }

    /** @param  class-string<Model>  $model */
    public static function uniqueSlug(string $source, string $model, ?Model $ignore = null): string
    {
        $base = Str::slug(Str::limit($source, 120, '')) ?: 'item';
        $slug = $base;
        $n = 2;

        while ($model::query()
            ->where('slug', $slug)
            ->when($ignore?->exists, fn (Builder $q) => $q->whereKeyNot($ignore->getKey()))
            ->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }

    /**
     * Editor for a job body. Bodies are stored as a small safe subset of HTML
     * (App\Support\SafeHtml), so whatever is typed or pasted is run through the
     * same cleaner ingestion and the employer API use before it is saved.
     */
    public static function jobBody(string $name = 'description'): RichEditor
    {
        return RichEditor::make($name)
            ->toolbarButtons(['bold', 'italic', 'h3', 'bulletList', 'orderedList', 'blockquote', 'link', 'undo', 'redo'])
            ->formatStateUsing(fn (?string $state): string => self::bodyForEditor($state))
            ->dehydrateStateUsing(fn (?string $state): string => SafeHtml::clean((string) $state))
            ->helperText('Headings, lists, bold, italics and links are kept. Anything else (images, scripts, styling) is removed when you save.')
            ->columnSpanFull();
    }

    /** Old plain-text bodies get their line breaks back so the editor shows paragraphs. */
    public static function bodyForEditor(?string $state): string
    {
        $state = (string) $state;

        if ($state === '' || preg_match('/<(p|br|ul|ol|li|h\d|div|blockquote)\b/i', $state)) {
            return $state;
        }

        return collect(preg_split('/\R{2,}/', trim($state)) ?: [])
            ->map(fn (string $block) => '<p>'.nl2br(e(trim($block)), false).'</p>')
            ->implode('');
    }

    /** Row action that opens the record's public page in a new tab. */
    public static function viewOnSite(callable $url): Action
    {
        return Action::make('view_on_site')
            ->label('View on site')
            ->icon('heroicon-o-arrow-top-right-on-square')
            ->color('gray')
            ->iconButton()
            ->tooltip('View on site')
            ->url(fn (Model $record): ?string => $url($record), shouldOpenInNewTab: true)
            ->visible(fn (Model $record): bool => filled($url($record)));
    }

    /** "Added from / until" date range filter on a timestamp column. */
    public static function dateFilter(string $column = 'created_at', string $label = 'Added'): Filter
    {
        return Filter::make($column.'_range')
            ->form([
                DatePicker::make('from')->label($label.' from'),
                DatePicker::make('until')->label($label.' until'),
            ])
            ->columns(2)
            ->query(fn (Builder $query, array $data): Builder => $query
                ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->whereDate($column, '>=', $date))
                ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->whereDate($column, '<=', $date)))
            ->indicateUsing(function (array $data) use ($label): array {
                $out = [];
                if ($data['from'] ?? null) {
                    $out[] = $label.' from '.$data['from'];
                }
                if ($data['until'] ?? null) {
                    $out[] = $label.' until '.$data['until'];
                }

                return $out;
            });
    }
}
