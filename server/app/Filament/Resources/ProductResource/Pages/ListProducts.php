<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Exports\ProductExporter;
use App\Filament\Imports\ProductImporter;
use App\Filament\Resources\ProductResource;
use Filament\Actions;
use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Resources\Pages\ListRecords;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    /**
     * Bulk import/export live here (the page's own header, next to "New
     * product") rather than on the table itself — one row instead of two,
     * so the listing below gets more of the page.
     */
    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
            Actions\ImportAction::make()
                ->importer(ProductImporter::class)
                ->label('Bulk import via CSV')
                // Filament's own default validation accepts ".csv" or
                // ".txt" (some exports mislabel CSVs as text) — this adds a
                // stricter extensions:csv rule on top, so only an actual
                // .csv upload is accepted.
                ->fileRules(['extensions:csv']),
            Actions\ExportAction::make()
                ->label('Download all (CSV)')
                ->exporter(ProductExporter::class)
                ->formats([ExportFormat::Csv])
                ->columnMapping(false),
        ];
    }
}
