<?php

namespace App\Filament\Resources\AcquisitionGoodieResource\Pages;

use App\Filament\Resources\AcquisitionGoodieResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListAcquisitionGoodies extends ListRecords
{
    protected static string $resource = AcquisitionGoodieResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
