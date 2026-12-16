<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\VisibleToSuperAdminOnly;
use App\Filament\Resources\UserResource\Pages;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class UserResource extends Resource
{
    use VisibleToSuperAdminOnly;

    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationGroup = 'People';

    protected static ?int $navigationSort = 1;

    /**
     * Shared with the inline "Show" select rendered via a render hook (see
     * AdminPanelProvider + resources/views/filament/tables/user-type-filter)
     * so the two never drift apart.
     *
     * @return array<string, string>
     */
    public static function roleFilterOptions(): array
    {
        return [
            'CUSTOMER' => 'Users',
            'VENDOR' => 'Vendors',
            'DELIVERY_PARTNER' => 'Delivery partners',
        ];
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')->maxLength(255),
            Forms\Components\TextInput::make('phone')->tel()->required()->unique(ignoreRecord: true),
            Forms\Components\TextInput::make('email')->email()->unique(ignoreRecord: true),
            Forms\Components\Select::make('gender')
                ->options(['male' => 'Male', 'female' => 'Female', 'other' => 'Other']),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')->label('#')->sortable(),
                Tables\Columns\TextColumn::make('name')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('phone')->searchable(),
                Tables\Columns\TextColumn::make('email')->searchable()->toggleable(),
                Tables\Columns\TextColumn::make('role')->badge()
                    ->color(fn (string $state) => match ($state) {
                        'VENDOR' => 'info',
                        'DELIVERY_PARTNER' => 'success',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('orders_count')->counts('orders')->label('Orders'),
                Tables\Columns\TextColumn::make('created_at')->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            // The "Show" (user type) control is NOT a Filament filter — it's
            // rendered as a plain always-visible select immediately left of
            // the search box (see AdminPanelProvider's render hook +
            // Pages\ListUsers::$userType), so it doesn't share the Trashed
            // filter's popover layout or visibility.
            ->modifyQueryUsing(fn (Builder $query, $livewire) => $query->when(
                $livewire->userType ?? null,
                fn (Builder $query, string $type) => $query->where('role', $type),
            ))
            ->filters([
                Tables\Filters\TrashedFilter::make(),
            ])
            ->actions([
                // Vendors/delivery partners are visible here (via "All user
                // types") for a unified view, but this form doesn't manage
                // their role — editing one here would corrupt its role and
                // orphan its vendors/delivery_partners profile row. Their own
                // resources (People > Vendors / Delivery Partners) do the
                // correct dual-table save; this stays read-only for them.
                // Admin/staff accounts never appear here at all — see
                // getEloquentQuery() — they're managed under Administration
                // > Admins instead.
                Tables\Actions\EditAction::make()
                    ->visible(fn (User $record) => $record->role === 'CUSTOMER'),
                Tables\Actions\DeleteAction::make()
                    ->visible(fn (User $record) => $record->role === 'CUSTOMER'),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function canViewAny(): bool
    {
        return static::isSuperAdmin();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class])
            ->whereNotIn('role', ['SUPERADMIN', 'STAFF']);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
