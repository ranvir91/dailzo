<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\VisibleToSuperAdminOnly;
use App\Filament\Resources\AdminResource\Pages;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * Manages Atlas's own admin-tier accounts (SUPERADMIN + STAFF) — distinct
 * from UserResource (customers) and Vendor/DeliveryPartner (their own Octa
 * accounts). Only a SUPERADMIN may see or touch this resource: Filament
 * calls canViewAny()/canCreate()/canEdit()/canDelete() on every request
 * (not just to decide nav visibility), so a STAFF account gets a 403 even
 * hitting the URL directly, not just a hidden nav item.
 */
class AdminResource extends Resource
{
    use VisibleToSuperAdminOnly;

    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-shield-check';

    protected static ?string $navigationGroup = 'Administration';

    protected static ?string $navigationLabel = 'Admins';

    protected static ?string $modelLabel = 'admin';

    protected static ?string $pluralModelLabel = 'admins';

    public static function canViewAny(): bool
    {
        return static::isSuperAdmin();
    }

    public static function canCreate(): bool
    {
        return static::isSuperAdmin();
    }

    public static function canEdit(Model $record): bool
    {
        return static::isSuperAdmin();
    }

    public static function canDelete(Model $record): bool
    {
        return static::isSuperAdmin();
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')->required()->maxLength(255),
            Forms\Components\TextInput::make('phone')->tel()->required()->unique(ignoreRecord: true),
            Forms\Components\TextInput::make('email')->email()->unique(ignoreRecord: true),
            Forms\Components\Select::make('role')
                ->options(['STAFF' => 'Staff', 'SUPERADMIN' => 'Superadmin'])
                ->default('STAFF')->required()
                ->helperText('Staff: Catalog + Orders only. Superadmin: full access, including managing other admins.'),
            Forms\Components\Toggle::make('is_active')->default(true)
                ->helperText('Inactive admins cannot log in to Atlas.'),
            // The User model casts `password` as `hashed`, so the raw value
            // is hashed on save; only persist it when something was typed.
            Forms\Components\TextInput::make('password')
                ->password()->revealable()
                ->required(fn (string $operation): bool => $operation === 'create')
                ->dehydrated(fn (?string $state): bool => filled($state))
                ->helperText('Leave blank to keep the current password.'),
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
                    ->color(fn (string $state) => $state === 'SUPERADMIN' ? 'warning' : 'info'),
                // Can't deactivate your own account here — that would lock
                // you out of Atlas with no one left who could flip it back.
                Tables\Columns\ToggleColumn::make('is_active')
                    ->label('Active')
                    ->disabled(fn (User $record) => $record->id === auth()->id()),
                Tables\Columns\TextColumn::make('created_at')->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Tables\Filters\TernaryFilter::make('is_active'),
                Tables\Filters\TrashedFilter::make(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                // Same reasoning as the Active toggle above — deleting your
                // own account here would leave nobody able to undo it.
                Tables\Actions\DeleteAction::make()
                    ->visible(fn (User $record) => $record->id !== auth()->id()),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class])
            ->whereIn('role', ['SUPERADMIN', 'STAFF']);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAdmins::route('/'),
            'create' => Pages\CreateAdmin::route('/create'),
            'edit' => Pages\EditAdmin::route('/{record}/edit'),
        ];
    }
}
