<?php

namespace App\Exports;

use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** The store's colours, header and print setup, the same on every Excel sheet. */
trait BrandedSheet
{
    protected const NUMBER_FORMATS = [
        'money' => '"₱"#,##0.00', 'count' => '#,##0', 'percent' => '0"%"', 'date' => 'mmm d, yyyy', 'datetime' => 'mmm d, yyyy h:mm AM/PM',
        'money_change' => '+"₱"#,##0.00;-"₱"#,##0.00;"₱"0.00', 'count_change' => '+#,##0;-#,##0;0', 'percent_change' => '+0"%";-0"%";0"%"',
    ];

    /** Text stays text: a product called "=1+1" must never run as a formula. */
    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    /** Dates become real Excel dates, so that sorting puts them in order. */
    protected function cellValue(mixed $value, string $format): mixed
    {
        if (! in_array($format, ['date', 'datetime'], true) || ! is_string($value) || strtotime($value) === false) {
            return $value;
        }

        return Date::PHPToExcel(CarbonImmutable::parse($value, 'UTC'));
    }

    /** The pink band with the logo, over the first two rows. */
    protected function band(Worksheet $sheet, string $lastColumn): void
    {
        $sheet->getStyle('A1:'.$lastColumn.'2')->applyFromArray(['fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'A81F52']], 'alignment' => ['indent' => 7]]);
        $sheet->getStyle('A1')->applyFromArray(['font' => ['bold' => true, 'size' => 17, 'color' => ['rgb' => 'FFFFFF']], 'alignment' => ['vertical' => 'bottom']]);
        $sheet->getStyle('A2')->applyFromArray(['font' => ['size' => 10, 'color' => ['rgb' => 'FFE7EF']], 'alignment' => ['vertical' => 'top']]);
        $sheet->getRowDimension(1)->setRowHeight(34);
        $sheet->getRowDimension(2)->setRowHeight(26);

        $logo = new Drawing;
        $logo->setName('Wear Me Maanyag')->setDescription('Wear Me Maanyag logo')->setPath(resource_path('images/report-logo.png'))
            ->setHeight(60)->setCoordinates('A1')->setOffsetX(8)->setOffsetY(10)->setWorksheet($sheet);
    }

    protected function brandPage(Worksheet $sheet): void
    {
        $sheet->getParent()?->getDefaultStyle()->getFont()->setName('Segoe UI')->setSize(10);
        $sheet->setShowGridlines(false);
        $sheet->getTabColor()->setRGB('CC2A64');
        $sheet->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4)->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setFitToWidth(1)->setFitToHeight(0);
        $sheet->getPageMargins()->setTop(0.4)->setBottom(0.6)->setLeft(0.4)->setRight(0.4);
        $sheet->getHeaderFooter()->setOddFooter('&L&8Calculated from the store records of Wear Me Maanyag&R&8Page &P of &N');
    }
}
