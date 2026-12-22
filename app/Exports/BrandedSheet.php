<?php

namespace App\Exports;

use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** The store's colours and print setup, the same in every Excel report. */
trait BrandedSheet
{
    /** @return array<string, mixed> */
    protected function titleStyle(int $size = 15): array
    {
        return ['font' => ['bold' => true, 'size' => $size, 'color' => ['rgb' => 'CC2A64']]];
    }

    /** @return array<string, mixed> */
    protected function headingStyle(): array
    {
        return ['font' => ['bold' => true, 'color' => ['rgb' => '6B1A3A']], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'FFE7EF']]];
    }

    /** @return array<string, mixed> */
    protected function totalStyle(): array
    {
        return [
            'font' => ['bold' => true], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'FFF6F9']],
            'borders' => ['top' => ['borderStyle' => 'medium', 'color' => ['rgb' => 'CC2A64']]],
        ];
    }

    protected function brandPage(Worksheet $sheet): void
    {
        $sheet->setShowGridlines(false);
        $sheet->getTabColor()->setRGB('CC2A64');
        $sheet->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4)->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setFitToWidth(1)->setFitToHeight(0);
    }

    protected function rowLines(Worksheet $sheet, string $range): void
    {
        $line = ['borderStyle' => 'thin', 'color' => ['rgb' => 'F6E2EA']];
        $sheet->getStyle($range)->applyFromArray(['borders' => ['horizontal' => $line, 'bottom' => $line]]);
    }
}
