<?php

namespace App\Filament\Resources;

use App\Domains\Admin\Models\Promotion;
use App\Domains\Admin\Services\AdPositions;
use App\Domains\Admin\Support\StarterPromotions;
use App\Domains\Jobs\Support\CategoryTaxonomy;
use App\Filament\Resources\PromotionResource\Pages;
use App\Filament\Support\Admin;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/**
 * Partner promotions: our own sites, affiliate offers and banners sold to
 * clients (banner images, cards and search widgets) shown in the ad positions
 * alongside AdSense.
 *
 * How often a partner takes a position, and which positions take partners at
 * all, is set under Settings, Advertising. The address is /admin/promotions:
 * ad blockers hide pages whose address contains "/ads".
 */
class PromotionResource extends Resource
{
    protected static ?string $model = Promotion::class;

    protected static ?string $navigationGroup = 'Settings';

    protected static ?string $navigationIcon = 'heroicon-o-gift';

    protected static ?string $navigationLabel = 'Partner promotions';

    protected static ?string $modelLabel = 'partner promotion';

    protected static ?string $slug = 'promotions';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'name';

    /** Icons offered for a card that has no picture (names from resources/icons.php). */
    private const ICONS = [
        'graduation-cap' => 'Graduation cap',
        'megaphone' => 'Megaphone',
        'plane' => 'Plane',
        'building-2' => 'Building',
        'search' => 'Search',
        'globe' => 'Globe',
        'briefcase' => 'Briefcase',
        'rocket' => 'Rocket',
        'award' => 'Award',
        'book-open' => 'Book',
        'sparkles' => 'Sparkles',
        'star' => 'Star',
        'heart-handshake' => 'Handshake',
    ];

    public static function form(Form $form): Form
    {
        $kindIs = fn (string ...$kinds) => fn (Get $get): bool => in_array($get('kind'), $kinds, true);

        return $form->schema([
            Forms\Components\Section::make('Promotion')
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('name')
                        ->required()
                        ->maxLength(255)
                        ->helperText('Only shown here in the admin, to tell them apart.'),
                    Forms\Components\TextInput::make('partner')
                        ->label('Partner or client')
                        ->maxLength(80)
                        ->datalist(fn (): array => Promotion::query()->whereNotNull('partner')->distinct()->orderBy('partner')->pluck('partner')->all())
                        ->helperText('Who it is for, for example Unicaf, or the client who booked it.'),
                    Forms\Components\TextInput::make('topic')
                        ->maxLength(60)
                        ->datalist(fn (): array => Promotion::query()->whereNotNull('topic')->distinct()->orderBy('topic')->pluck('topic')->all())
                        ->helperText('What it is about, for example Scholarships, Hosting or Travel. A page mixes topics: they take turns, and the same one never fills two positions in a row. Left empty, the partner is used.'),
                    Forms\Components\Select::make('kind')
                        ->label('Type')
                        ->options(Promotion::KINDS)
                        ->default(Promotion::KIND_CARD)
                        ->required()
                        ->live()
                        ->selectablePlaceholder(false)
                        ->helperText('When the partner or client gave you a poster or a banner, choose "Banner or poster" and use it: the artwork is the advert. A card is for when there is only a logo or text.'),
                    Forms\Components\TextInput::make('weight')
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(20)
                        ->default(1)
                        ->required()
                        ->helperText('Higher shows more often. It decides which topic leads on a page (a topic counts as its heaviest promotion) and which promotion of a topic is the one shown.'),
                    Forms\Components\Toggle::make('is_affiliate')
                        ->label('Affiliate or paid link')
                        ->default(true)
                        ->inline(false)
                        ->helperText('On: labelled "Sponsored", marked for search engines as a paid link, and its clicks are counted. Off is for our own sites: a normal link.'),
                    Forms\Components\Toggle::make('is_active')
                        ->label('Active')
                        ->default(true)
                        ->inline(false),
                    Forms\Components\Toggle::make('is_booked')
                        ->label('Booked placement (a client\'s ad)')
                        ->inline(false)
                        ->columnSpanFull()
                        ->helperText('On: while it runs it always has the positions it fits, ahead of AdSense and of every other promotion. For a banner a client has paid for: choose its positions under "Where it shows" and its dates under "Schedule". Chosen positions are all filled with it; with none chosen it shows once on a page.'),
                ]),

            Forms\Components\Section::make('Card text')
                ->columns(2)
                ->visible($kindIs(Promotion::KIND_CARD))
                ->schema([
                    Forms\Components\TextInput::make('headline')->required()->maxLength(120)->columnSpanFull(),
                    Forms\Components\Repeater::make('more_headlines')
                        ->label('More headlines')
                        ->simple(Forms\Components\TextInput::make('headline')->maxLength(120)->required())
                        ->maxItems(Promotion::LOOKS - 1)
                        ->defaultItems(0)
                        ->reorderable(false)
                        ->addActionLabel('Add a headline')
                        ->columnSpanFull()
                        ->helperText('Optional, up to two. A card with no photo takes turns through three looks in a position, and says a different headline each time: the one above first, then these.'),
                    Forms\Components\TextInput::make('body')
                        ->label('Line under the headline')
                        ->maxLength(160)
                        ->columnSpanFull()
                        ->helperText('Optional, and best left empty: the advert is kept short, so a headline that says it all is enough. When filled, it shows as one short line and the rest is cut off.'),
                    Forms\Components\TextInput::make('cta')->label('Button')->maxLength(40)->placeholder('Learn more'),
                    Forms\Components\Select::make('icon')
                        ->options(self::ICONS)
                        ->placeholder('Megaphone')
                        ->helperText('Shown when the card has no picture.'),
                    Forms\Components\Select::make('theme')
                        ->label('Poster background')
                        ->options(Promotion::THEMES)
                        ->placeholder('Chosen for you')
                        ->helperText('A card with no photo (a logo at most) is drawn as a slim poster in these colours. It has three looks, which take turns in a position.'),
                ]),

            Forms\Components\Section::make('Picture')
                ->description(fn (Get $get): string => match ($get('kind')) {
                    Promotion::KIND_CARD => 'Optional. A logo, square or long and thin, goes on a white plate; any other picture is shown small beside the headline.',
                    Promotion::KIND_WIDGET => 'The partner\'s own poster at the widget\'s size (its photo and logo, without the search form). It is shown in the widget\'s place while the widget loads and for visitors whose browser blocks it, with the button over it, so the position always shows the partner\'s artwork.',
                    default => 'The banner itself. Its size is read from the file and decides where it goes: a wide one (728 x 90, 970 x 90) into the wide banner positions, a box (300 x 250, 336 x 280) into the sidebar and in-feed positions, a landscape poster (1200 x 628) into all of them.',
                })
                ->columns(2)
                ->schema([
                    ...self::picture('image', fn (Get $get): bool => $get('kind') === Promotion::KIND_IMAGE),
                    Forms\Components\TextInput::make('alt_text')
                        ->label('Picture description')
                        ->maxLength(255)
                        ->columnSpanFull()
                        ->helperText('Read out by screen readers. Say what the banner offers.'),
                ]),

            Forms\Components\Section::make('Second size')
                ->description(fn (Get $get): string => $get('kind') === Promotion::KIND_WIDGET
                    ? 'The poster for the widget\'s narrow version (phones and sidebars), when it has one.'
                    : 'Optional, and worth having for a wide banner: a box-shaped version (300 x 250) of the same advert. It is shown wherever the position is too narrow for the wide one (phones, sidebars), where a 728 x 90 banner would shrink until it cannot be read. With both sizes the advert fits every position.')
                ->columns(2)
                ->collapsed(fn (Get $get): bool => blank($get('narrow_image_path')) && blank($get('narrow_image_upload')))
                ->visible($kindIs(Promotion::KIND_IMAGE, Promotion::KIND_WIDGET))
                ->schema(self::picture('narrow_image')),

            Forms\Components\Section::make('Link')
                ->visible($kindIs(Promotion::KIND_CARD, Promotion::KIND_IMAGE))
                ->schema([
                    Forms\Components\TextInput::make('target_url')
                        ->label('Where a click goes')
                        ->required()
                        ->url()
                        ->maxLength(1000)
                        ->helperText('Your full affiliate link, with your referral code in it.'),
                ]),

            Forms\Components\Section::make('Widget')
                ->description('A search box the partner serves from its own site, shown in a frame. Use the address from the partner\'s widget code (the src of its iframe), with your affiliate ids in it.')
                ->columns(3)
                ->visible($kindIs(Promotion::KIND_WIDGET))
                ->schema([
                    Forms\Components\TextInput::make('embed_url')->label('Widget address')->required()->url()->startsWith('https://')->maxLength(1000)->columnSpan(3),
                    Forms\Components\TextInput::make('height')->label('Height (pixels)')->numeric()->minValue(50)->maxValue(1200)->required(),
                    Forms\Components\TextInput::make('width')->label('Widest (pixels)')->numeric()->minValue(120)->maxValue(1600)->placeholder('Full width'),
                    Forms\Components\Placeholder::make('wide_note')->label('')->content('Enter the size the partner gives in its code (style="width:900px;height:200px"). A widget is never squeezed: it shows where the position is wide enough for it, else the narrow one below is used, else it is scaled down whole. The size also decides where it goes: wide and short into the wide banner positions, a box or a tall one into the sidebar.'),
                    Forms\Components\TextInput::make('narrow_embed_url')->label('Widget address for narrow positions')->url()->startsWith('https://')->maxLength(1000)->columnSpan(3)
                        ->helperText('Optional. A second, box-shaped widget for phones and sidebars, where the wide one does not fit.'),
                    Forms\Components\TextInput::make('narrow_height')->label('Its height (pixels)')->numeric()->minValue(50)->maxValue(1200)->requiredWith('narrow_embed_url'),
                    Forms\Components\TextInput::make('narrow_width')->label('Its widest (pixels)')->numeric()->minValue(120)->maxValue(1600)->placeholder('Full width'),
                ]),

            Forms\Components\Section::make('Words with the widget')
                ->description('The title says what the widget is ("Book your next flight") and is shown in one line above it. The button and the link go over the partner\'s poster (the picture above) in the widget\'s place while it loads, and for visitors whose browser blocks it, so the position is never blank. Both the title and the link are needed for that.')
                ->columns(2)
                ->visible($kindIs(Promotion::KIND_WIDGET))
                ->schema([
                    Forms\Components\TextInput::make('headline')->label('Title')->maxLength(120)->placeholder('Book your next flight'),
                    Forms\Components\TextInput::make('cta')->label('Button')->maxLength(40)->placeholder('Open'),
                    Forms\Components\TextInput::make('target_url')->label('Where a click goes')->url()->maxLength(1000)->helperText('Your affiliate link to the partner\'s site.'),
                    Forms\Components\Select::make('icon')->options(self::ICONS)->placeholder('Search'),
                ]),

            Forms\Components\Section::make('Where it shows')
                ->description('Normally there is nothing to set here: the size decides the positions and it shows on every page. Use it to keep a promotion to certain positions or readers. Hubs and categories are one audience: a page in any of the chosen hubs, or about any of the chosen categories, is a match. Pages that are about neither (home, companies, blog) only show promotions with no audience set.')
                ->columns(2)
                ->schema([
                    Forms\Components\Placeholder::make('placed')
                        ->label('Placed by its size')
                        ->columnSpanFull()
                        ->content(fn (Get $get): string => self::placement($get)),
                    Forms\Components\CheckboxList::make('shapes')
                        ->label('Or choose the shapes of position yourself')
                        ->options(AdPositions::SHAPES)
                        ->columns(3)
                        ->columnSpanFull()
                        ->live()
                        ->helperText('Leave all three unticked to go by the size.'),
                    Forms\Components\Select::make('positions')
                        ->label('Only these positions')
                        ->options(self::positionOptions())
                        ->multiple()
                        ->searchable()
                        ->placeholder('Every position of the chosen shapes')
                        ->columnSpanFull(),
                    Forms\Components\Select::make('not_positions')
                        ->label('Never in these positions')
                        ->options(self::positionOptions())
                        ->multiple()
                        ->searchable()
                        ->placeholder('Kept out of none')
                        ->columnSpanFull()
                        ->helperText('For an advert whose shape sits badly in one place. Unicaf\'s landscape posters are kept out of the position under the home page\'s hero this way.'),
                    Forms\Components\Select::make('hubs')
                        ->options(Admin::hubs())
                        ->multiple()
                        ->placeholder('Every hub'),
                    Forms\Components\Select::make('categories')
                        ->options(array_column(CategoryTaxonomy::all(), 'name', 'slug'))
                        ->multiple()
                        ->searchable()
                        ->placeholder('Every category'),
                ]),

            Forms\Components\Section::make('Schedule')
                ->description('Optional. Blank means always on while active.')
                ->columns(2)
                ->collapsed(fn (Get $get): bool => blank($get('starts_at')) && blank($get('ends_at')))
                ->schema([
                    Forms\Components\DateTimePicker::make('starts_at')->seconds(false),
                    Forms\Components\DateTimePicker::make('ends_at')->seconds(false)->after('starts_at'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('partner')
            ->columns([
                Tables\Columns\ImageColumn::make('picture')
                    ->label('')
                    ->getStateUsing(fn (Promotion $record): ?string => $record->imageUrl() !== null ? url($record->imageUrl()) : null)
                    ->height(40)
                    ->extraImgAttributes(['style' => 'object-fit: contain; max-width: 110px;', 'loading' => 'lazy']),
                Tables\Columns\TextColumn::make('name')
                    ->searchable(['name', 'headline'])
                    ->sortable()
                    ->weight('medium')
                    ->description(fn (Promotion $record): ?string => $record->isComplete() ? $record->headline : 'Not shown: something its type needs is missing'),
                Tables\Columns\TextColumn::make('partner')->badge()->color('gray')->sortable()->placeholder('None')
                    ->description(fn (Promotion $record): ?string => $record->topic),
                Tables\Columns\TextColumn::make('kind')
                    ->label('Type')
                    ->formatStateUsing(fn (string $state): string => ['card' => 'Card', 'image' => 'Banner or poster', 'widget' => 'Widget'][$state] ?? $state)
                    ->description(fn (Promotion $record): ?string => $record->kind !== Promotion::KIND_CARD && $record->width && $record->height
                        ? $record->width.' x '.$record->height.($record->narrow_height ? ', '.($record->narrow_width ?: 'full').' x '.$record->narrow_height : '')
                        : null)
                    ->sortable(),
                Tables\Columns\TextColumn::make('booked')
                    ->label('')
                    ->getStateUsing(fn (Promotion $record): ?string => $record->is_booked ? 'Booked' : null)
                    ->badge()
                    ->color('warning'),
                Tables\Columns\TextColumn::make('audience')
                    ->label('Shows')
                    ->getStateUsing(fn (Promotion $record): string => self::audience($record))
                    ->wrap()
                    ->color('gray'),
                Tables\Columns\ToggleColumn::make('is_active')->label('Active')->sortable(),
                Tables\Columns\TextColumn::make('weight')->sortable()->alignEnd(),
                Tables\Columns\TextColumn::make('views')->numeric()->sortable()->alignEnd(),
                Tables\Columns\TextColumn::make('clicks')->numeric()->sortable()->alignEnd()
                    ->description(fn (Promotion $record): ?string => $record->views > 0 && $record->kind !== Promotion::KIND_WIDGET
                        ? number_format($record->clicks / $record->views * 100, 1).'% of views'
                        : null),
                Tables\Columns\TextColumn::make('ends_at')->label('Ends')->date('j M Y')->placeholder('No end')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')->label('Updated')->dateTime('j M Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('partner')
                    ->options(fn (): array => Promotion::query()->whereNotNull('partner')->distinct()->orderBy('partner')->pluck('partner', 'partner')->all()),
                Tables\Filters\SelectFilter::make('kind')->label('Type')->options(Promotion::KINDS),
                Tables\Filters\SelectFilter::make('topic')
                    ->options(fn (): array => Promotion::query()->whereNotNull('topic')->distinct()->orderBy('topic')->pluck('topic', 'topic')->all()),
                Tables\Filters\TernaryFilter::make('is_active')->label('Active'),
                Tables\Filters\TernaryFilter::make('is_booked')->label('Booked placement'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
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
            'index' => Pages\ListPromotions::route('/'),
            'create' => Pages\CreatePromotion::route('/create'),
            'edit' => Pages\EditPromotion::route('/{record}/edit'),
        ];
    }

    /**
     * What the form opens with: an uploaded picture goes back into its upload
     * box, a library one into the library list.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function forForm(array $data): array
    {
        foreach (['image', 'narrow_image'] as $field) {
            $path = (string) ($data[$field.'_path'] ?? '');

            if (str_starts_with($path, 'storage/')) {
                $data[$field.'_upload'] = substr($path, strlen('storage/'));
                $data[$field.'_path'] = null;
            }
        }

        return $data;
    }

    /**
     * What is saved from the form: an upload wins over the library choice, and
     * a picture's size is read from the file so the page can reserve its space.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function fromForm(array $data): array
    {
        foreach (['image', 'narrow_image'] as $field) {
            if (! array_key_exists($field.'_upload', $data)) {
                continue;
            }

            $upload = $data[$field.'_upload'];
            $upload = is_array($upload) ? (reset($upload) ?: null) : $upload;

            if (filled($upload)) {
                $data[$field.'_path'] = 'storage/'.ltrim((string) $upload, '/');
            }

            unset($data[$field.'_upload']);
        }

        if (($data['kind'] ?? null) !== Promotion::KIND_WIDGET) {
            [$data['width'], $data['height']] = StarterPromotions::size($data['image_path'] ?? null) ?? [null, null];
            [$data['narrow_width'], $data['narrow_height']] = StarterPromotions::size($data['narrow_image_path'] ?? null) ?? [null, null];
        }

        return $data;
    }

    /**
     * The two ways to give a picture: pick one from the banner library that
     * ships with the site, or upload one.
     *
     * @return array<int, Forms\Components\Component>
     */
    private static function picture(string $field, ?\Closure $required = null): array
    {
        return [
            Forms\Components\Select::make($field.'_path')
                ->label('From the banner library')
                ->options(self::library())
                ->searchable()
                ->live()
                ->required(fn (Get $get): bool => $required !== null && $required($get) && blank($get($field.'_upload')))
                ->validationMessages(['required' => 'Choose a picture from the library or upload one.'])
                ->helperText('The partners\' own materials (Unicaf, InterServer, Trip.com). Sizes are width x height in pixels.'),
            Forms\Components\FileUpload::make($field.'_upload')
                ->label('Or upload your own')
                ->image()
                ->disk('public')
                ->directory('promotions')
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/gif', 'image/webp'])
                ->maxSize(1024)
                ->live()
                ->helperText('JPG, PNG, GIF or WebP, up to 1 MB. An upload is used in place of the library picture; remove it to go back.'),
        ];
    }

    /**
     * The banner library (public/images/partners/library.json), grouped by partner.
     *
     * @return array<string, array<string, string>>
     */
    public static function library(): array
    {
        $file = public_path('images/partners/library.json');
        $entries = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $options = [];

        foreach (is_array($entries) ? $entries : [] as $entry) {
            if (! is_array($entry) || ! is_string($entry['file'] ?? null)) {
                continue;
            }

            $options[(string) ($entry['partner'] ?? 'Other')][$entry['file']] = sprintf('%s (%d x %d)', $entry['label'] ?? basename($entry['file']), $entry['width'] ?? 0, $entry['height'] ?? 0);
        }

        return $options;
    }

    /** @return array<string, array<string, string>> ad positions grouped by page */
    private static function positionOptions(): array
    {
        $options = [];

        foreach (AdPositions::POSITIONS as $key => [$page, $where, $shape]) {
            $options[$page][$key] = $where.' ('.strtolower(AdPositions::SHAPES[$shape]).')';
        }

        return $options;
    }

    /**
     * What the form says about where the promotion will go, from what is
     * chosen so far. An uploaded picture is only measured when it is saved.
     */
    private static function placement(Get $get): string
    {
        $kind = (string) $get('kind');

        if ($kind === Promotion::KIND_CARD) {
            return 'A card fits every position.';
        }

        $draft = new Promotion(['kind' => $kind]);

        if ($kind === Promotion::KIND_WIDGET) {
            $draft->fill([
                'width' => (int) $get('width') ?: null,
                'height' => (int) $get('height') ?: null,
                'narrow_embed_url' => $get('narrow_embed_url'),
                'narrow_width' => (int) $get('narrow_width') ?: null,
                'narrow_height' => (int) $get('narrow_height') ?: null,
            ]);

            if (! $draft->height) {
                return 'Enter the widget\'s height above and this will say where it goes.';
            }
        } else {
            if (filled($get('image_upload')) || filled($get('narrow_image_upload'))) {
                return 'An uploaded picture is measured when you save. The list then shows its size and where it goes.';
            }

            $size = StarterPromotions::size($get('image_path'));
            $narrow = StarterPromotions::size($get('narrow_image_path'));

            if ($size === null) {
                return 'Choose the picture above and this will say where it goes.';
            }

            $draft->fill([
                'image_path' => $get('image_path'),
                'width' => $size[0],
                'height' => $size[1],
                'narrow_image_path' => $narrow !== null ? $get('narrow_image_path') : null,
                'narrow_width' => $narrow[0] ?? null,
                'narrow_height' => $narrow[1] ?? null,
            ]);
        }

        $sizes = ($draft->width ?: 'Full width').' x '.$draft->height.($draft->narrow_height ? ' and '.($draft->narrow_width ?: 'full width').' x '.$draft->narrow_height : '');
        $shapes = array_map(fn (string $shape): string => strtolower(AdPositions::SHAPES[$shape] ?? $shape), $draft->placedIn());

        return $sizes.': goes into the '.implode(', ', $shapes).' positions.';
    }

    /** One line saying where a promotion shows, for the list. */
    private static function audience(Promotion $record): string
    {
        $shapes = array_map(fn (string $shape): string => strtolower(AdPositions::SHAPES[$shape] ?? $shape), $record->placedIn());
        $where = count($shapes) === count(AdPositions::SHAPES) ? 'Every shape' : ucfirst(implode(', ', $shapes));

        if ((array) $record->positions !== []) {
            $where .= ', '.count($record->positions).' chosen '.(count($record->positions) === 1 ? 'position' : 'positions');
        }

        $names = array_column(CategoryTaxonomy::all(), 'name', 'slug');
        $audience = array_merge(
            array_map(fn (string $hub): string => (Admin::hubs()[$hub] ?? $hub).' hub', (array) $record->hubs),
            array_map(fn (string $slug): string => $names[$slug] ?? $slug, (array) $record->categories),
        );

        return $where.'. '.($audience === [] ? 'Every page.' : 'Only: '.implode(', ', $audience).'.');
    }
}
