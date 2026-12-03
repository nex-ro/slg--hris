<?php

namespace App\Exports\Concerns;

use App\Services\AbsensiSignature;
use Maatwebsite\Excel\Events\AfterSheet;

trait SignsSheet
{
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => fn (AfterSheet $event) => app(AbsensiSignature::class)->appendTo($event->sheet->getDelegate()),
        ];
    }
}
