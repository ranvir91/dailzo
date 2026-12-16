<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\VisibleToSuperAdminOnly;
use App\Filament\Resources\AcquisitionGoodieResource\Pages;
use App\Models\AcquisitionGoodie;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * The admin-configured catalog for the customer-acquisition milestone
 * mechanic's order-1/order-2 goodies (see AcquisitionService). Order 3's
 * reward is an auto-issued coupon, not a goodie, so it has no slot here.
 *
 * More than one goodie can be active for the same slot at once (e.g. both
 * "Water Bottle" and "Lunch Bag" active for order 1) — AcquisitionService
 * picks one at random among whichever are active when an order needs one.
 * Toggling is_active off is how an admin handles a goodie running out of
 * stock; there's no stock-count field, this is manual.
 */
class AcquisitionGoodieResource extends Resource
{
    use VisibleToSuperAdminOnly;

    protected static ?string $model = AcquisitionGoodie::class;

    protected static ?string $navigationIcon = 'heroicon-o-gift';

    protected static ?string $navigationGroup = 'Marketing';

    protected static ?string $navigationLabel = 'Acquisition Goodies';

    private const SLOT_OPTIONS = [1 => 'Order 1', 2 => 'Order 2'];

    public static function canViewAny(): bool
    {
        return static::isSuperAdmin();
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make()->schema([
                Forms\Components\Select::make('milestone_order_number')
                    ->label('Order slot')
                    ->options(self::SLOT_OPTIONS)
                    ->required(),
                Forms\Components\TextInput::make('name')->required()->maxLength(255),
                Forms\Components\Textarea::make('description')->rows(2)->columnSpanFull(),
                Forms\Components\FileUpload::make('image')
                    ->image()
                    ->disk('web')->directory('uploads')->visibility('public')
                    ->columnSpanFull(),
                Forms\Components\TextInput::make('sort_order')
                    ->numeric()->integer()->default(0)
                    ->helperText('Cosmetic only — selection among active goodies for a slot is random, not by this order.'),
                Forms\Components\Toggle::make('is_active')->default(true)
                    ->helperText('Turn off when this goodie is out of stock.'),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\ImageColumn::make('image')->disk('web')->label('')->circular(),
                Tables\Columns\TextColumn::make('milestone_order_number')
                    ->label('Slot')
                    ->formatStateUsing(fn (int $state): string => self::SLOT_OPTIONS[$state] ?? "Order {$state}")
                    ->badge()
                    ->sortable(),
                Tables\Columns\TextColumn::make('name')->searchable()->weight('bold'),
                Tables\Columns\TextColumn::make('description')->limit(40)->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('sort_order')->label('Priority')->sortable()->toggleable(),
                Tables\Columns\ToggleColumn::make('is_active'),
                Tables\Columns\TextColumn::make('created_at')->dateTime()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('milestone_order_number')
            ->filters([
                Tables\Filters\SelectFilter::make('milestone_order_number')->label('Slot')->options(self::SLOT_OPTIONS),
                Tables\Filters\TernaryFilter::make('is_active'),
                Tables\Filters\TrashedFilter::make(),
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

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAcquisitionGoodies::route('/'),
            'create' => Pages\CreateAcquisitionGoodie::route('/create'),
            'edit' => Pages\EditAcquisitionGoodie::route('/{record}/edit'),
        ];
    }
}
