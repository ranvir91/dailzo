<?php

namespace App\Filament\Resources;

use App\Filament\Exports\CategoryExporter;
use App\Filament\Resources\CategoryResource\Pages;
use App\Models\Category;
use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Actions\ExportBulkAction;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Str;

class CategoryResource extends Resource
{
    protected static ?string $model = Category::class;

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?string $navigationGroup = 'Catalog';

    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')
                ->required()
                ->live(onBlur: true)
                ->afterStateUpdated(fn (Forms\Set $set, ?string $state) => $set('slug', Str::slug((string) $state))),
            Forms\Components\TextInput::make('slug')
                ->required()
                ->unique(ignoreRecord: true)
                ->helperText('Used by the storefront. Auto-filled from the name.'),
            Forms\Components\Textarea::make('description')->rows(2)->columnSpanFull(),
            Forms\Components\FileUpload::make('icon_url')
                ->image()->disk('web')->directory('uploads')->visibility('public')
                // Same idea as product images (see ProductResource), smaller since
                // this is just a category icon — "contain" fits the whole image
                // inside the 120x120 box (resized, not cropped) client-side before
                // it's even sent; any leftover space is filled white server-side
                // on save (see Category::booted / App\Support\ImageBackground).
                ->imageResizeTargetWidth('120')
                ->imageResizeTargetHeight('120')
                ->imageResizeMode('contain')
                ->helperText('Images are automatically resized to fit 120×120px on upload, with a white background.'),
            Forms\Components\TextInput::make('tax_rate')->numeric()->step(0.01)->suffix('%')
                ->default(0)->minValue(0)->maxValue(100)
                ->helperText('GST applied to every product in this category, e.g. Food 0%, Clothes 5%, Electronics 18%, or a decimal rate like 12.5%. Product prices are entered tax-inclusive — this only splits them into base + tax for display and invoices.'),
            Forms\Components\TextInput::make('sort_order')->numeric()->integer()->default(0)
                ->helperText('Lower numbers show first.'),
            Forms\Components\Toggle::make('is_active')->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\ImageColumn::make('icon_url')->disk('web')->label('Images')->circular(),
                Tables\Columns\TextColumn::make('name')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('slug')->color('gray')->toggleable(),
                Tables\Columns\TextColumn::make('tax_rate')->label('Tax')->suffix('%')->sortable(),
                Tables\Columns\TextColumn::make('products_count')->counts('products')->label('Products')->badge(),
                Tables\Columns\TextColumn::make('sort_order')->numeric()->sortable(),
                Tables\Columns\ToggleColumn::make('is_active'),
            ])
            ->defaultSort('sort_order')
            ->paginationPageOptions([20, 50, 100])
            ->defaultPaginationPageOption(20)
            ->filters([
                Tables\Filters\TernaryFilter::make('is_active'),
                Tables\Filters\TrashedFilter::make(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    ExportBulkAction::make()
                        ->label('Export selected (CSV)')
                        ->exporter(CategoryExporter::class)
                        ->formats([ExportFormat::Csv])
                        ->columnMapping(false),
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
            'index' => Pages\ManageCategories::route('/'),
        ];
    }
}
