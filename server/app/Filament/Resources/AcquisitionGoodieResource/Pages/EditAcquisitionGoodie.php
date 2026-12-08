<?php

namespace App\Filament\Resources\AcquisitionGoodieResource\Pages;

use App\Filament\Resources\AcquisitionGoodieResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditAcquisitionGoodie extends EditRecord
{
    protected static string $resource = AcquisitionGoodieResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
