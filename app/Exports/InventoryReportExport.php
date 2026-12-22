<?php

namespace App\Exports;

use App\Services\ReportChartImage;
use Generator;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\WithCharts;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Title;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class InventoryReportExport implements FromGenerator, WithCharts, WithColumnWidths, WithHeadings, WithStrictNullComparison, WithStyles, WithTitle
{
    use BrandedSheet;

    /**
     * @param  array{product_count?: int, total_units?: int, stock_value?: float}  $stats
     * @param  array<int, int>|null  $soldQuantities
     */
    public function __construct(private Collection $products, private iterable $adjustments = [], private array $stats = [], private ?array $soldQuantities = null, private ?string $soldLabel = null) {}

    public function generator(): Generator
    {
        $chartProducts = ReportChartImage::topStockProducts($this->products);
        yield array_replace(array_fill(0, 11, null), [0 => 'Top 10 Active Products by Units in Stock', 9 => 'Product', 10 => 'Units']);

        foreach ($chartProducts as $product) {
            yield array_replace(array_fill(0, 11, null), [
                9 => $this->safeText($product->product_code.' - '.$product->product_name),
                10 => (int) $product->quantity,
            ]);
        }

        if ($chartProducts->isEmpty()) {
            yield array_replace(array_fill(0, 11, null), [9 => 'No active products', 10 => 0]);
        }

        for ($row = max(1, $chartProducts->count()); $row < 10; $row++) {
            yield [''];
        }

        for ($row = 0; $row < 8; $row++) {
            yield [''];
        }

        yield ['Graph shows up to 10 active products; full inventory follows in the tables below.'];
        yield [''];

        $lowStockProducts = $this->products->filter(fn ($product): bool => $product->quantity <= $product->low_stock_threshold);

        yield ['Generated', now('Asia/Manila')->format('Y-m-d H:i')];
        yield ['Inventory Overview'];
        yield ['Active Products', $this->stats['product_count'] ?? $this->products->count()];
        yield ['Units in Stock', $this->stats['total_units'] ?? $this->products->sum('quantity')];
        yield ['Stock Value (PHP)', $this->stats['stock_value'] ?? $this->products->sum(fn ($product): float => $product->quantity * (float) $product->price)];
        yield ['Low stock products', $lowStockProducts->count()];
        yield [''];
        yield ['Low stock details'];
        yield ['Code', 'Product', 'Category', 'Collection Date', 'Quantity', 'Reorder At'];

        foreach ($lowStockProducts as $product) {
            yield [
                $this->safeText($product->product_code),
                $this->safeText($product->product_name),
                $this->safeText($product->category?->category_name ?? 'Uncategorized'),
                $product->collection_date?->toDateString() ?? 'Not recorded',
                (int) $product->quantity,
                (int) $product->low_stock_threshold,
            ];
        }

        if ($lowStockProducts->isEmpty()) {
            yield ['No low-stock products.'];
        }

        yield [''];
        yield ['All Active Products'];
        yield array_merge(['Code', 'Product', 'Category', 'Collection Date', 'Price (PHP)', 'Quantity', 'Reorder At', 'Stock Status'], $this->soldQuantities !== null ? ['Sold Qty. - '.$this->soldLabel] : []);

        foreach ($this->products as $product) {
            yield array_merge([
                $this->safeText($product->product_code),
                $this->safeText($product->product_name),
                $this->safeText($product->category?->category_name ?? 'Uncategorized'),
                $product->collection_date?->toDateString() ?? 'Not recorded',
                (float) $product->price,
                (int) $product->quantity,
                (int) $product->low_stock_threshold,
                $product->quantity <= 0 ? 'Out of stock' : ($product->quantity <= $product->low_stock_threshold ? 'Low stock' : 'Available'),
            ], $this->soldQuantities !== null ? [(int) ($this->soldQuantities[$product->id] ?? 0)] : []);
        }

        if ($this->products->isEmpty()) {
            yield ['No active products yet.'];
        }

        yield [''];
        yield ['Stock Adjustment History'];
        yield ['Recorded', 'Product', 'Direction', 'Quantity', 'Before', 'After', 'Reason', 'Owner'];

        $hasAdjustments = false;
        foreach ($this->adjustments as $adjustment) {
            $hasAdjustments = true;
            yield [
                $adjustment->created_at->setTimezone('Asia/Manila')->format('Y-m-d H:i:s'),
                $this->safeText($adjustment->product?->product_name ?? 'Unknown product'),
                ucfirst($adjustment->direction),
                (int) $adjustment->quantity,
                (int) $adjustment->quantity_before,
                (int) $adjustment->quantity_after,
                $this->safeText($adjustment->reason),
                $this->safeText($adjustment->adjustedBy?->name ?? 'Unknown owner'),
            ];
        }

        if (! $hasAdjustments) {
            yield ['No non-sales stock adjustments recorded yet.'];
        }
    }

    public function headings(): array
    {
        return ['Wear Me Maanyag - Inventory Report'];
    }

    public function columnWidths(): array
    {
        return ['A' => 28, 'B' => 34, 'C' => 24, 'D' => 20, 'E' => 17, 'F' => 17, 'G' => 46, 'H' => 25, 'I' => $this->soldQuantities === null ? 4 : 36, 'J' => 36, 'K' => 14];
    }

    public function title(): string
    {
        return 'Inventory Report';
    }

    public function charts(): array
    {
        $count = max(1, ReportChartImage::topStockProducts($this->products)->count());
        $last = 2 + $count;
        $series = new DataSeries(
            DataSeries::TYPE_BARCHART,
            DataSeries::GROUPING_CLUSTERED,
            [0],
            [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Inventory Report'!\$K\$2")],
            [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Inventory Report'!\$J\$3:\$J\${$last}", null, $count)],
            [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Inventory Report'!\$K\$3:\$K\${$last}", null, $count)],
            DataSeries::DIRECTION_BAR,
        );
        $series->getPlotValuesByIndex(0)->setFillColor('CC2A64');

        $chart = new Chart('top-stock', new Title('Top 10 Active Products by Units in Stock'), null, new PlotArea(null, [$series]));
        $chart->setTopLeftPosition('A3');
        $chart->setBottomRightPosition('H20');

        return [$chart];
    }

    public function styles(Worksheet $sheet): array
    {
        $styles = [
            1 => $this->titleStyle(),
            2 => ['font' => ['bold' => true, 'size' => 12, 'color' => ['rgb' => '24151D']]],
        ];
        $this->brandPage($sheet);
        $sheet->getStyle('J2:K2')->applyFromArray($this->headingStyle());
        $sheet->getStyle('K2:K12')->getAlignment()->setHorizontal('center');
        $heading = null;
        $section = null;
        $last = $sheet->getHighestDataRow();

        for ($row = 2; $row <= $last + 1; $row++) {
            $label = $sheet->getCell('A'.$row)->getValue();

            // An empty row ends a table.
            if ($heading !== null && ($label === null || $label === '')) {
                $end = $sheet->getHighestDataColumn($heading);
                $this->rowLines($sheet, 'A'.$heading.':'.$end.($row - 1));

                // Numbers share columns with text of other tables, so each table centres its own.
                foreach ($sheet->getColumnIterator('A', $end) as $column => $cells) {
                    if (is_numeric($sheet->getCell($column.($heading + 1))->getValue())) {
                        $sheet->getStyle($column.$heading.':'.$column.($row - 1))->getAlignment()->setHorizontal('center');
                    }
                }

                if ($section === 'All Active Products') {
                    $sheet->getStyle('E'.($heading + 1).':E'.max($heading + 1, $row - 1))->getNumberFormat()->setFormatCode('#,##0.00');
                }

                $heading = null;
            }

            if (in_array($label, ['Inventory Overview', 'Low stock details', 'All Active Products', 'Stock Adjustment History'], true)) {
                $sheet->getStyle('A'.$row)->applyFromArray($this->titleStyle(12));
                $section = $label;
            } elseif ($label === 'Stock Value (PHP)') {
                $sheet->getStyle('B'.$row)->getNumberFormat()->setFormatCode('#,##0.00');
            } elseif ($heading === null && ($label === 'Code' || ($label === 'Recorded' && $section === 'Stock Adjustment History'))) {
                $heading = $row;
                $sheet->getStyle('A'.$row.':'.$sheet->getHighestDataColumn($row).$row)->applyFromArray($this->headingStyle());
            }
        }

        return $styles;
    }

    private function safeText(string $value): string
    {
        return preg_match('/^[\x00-\x20]*[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }
}
