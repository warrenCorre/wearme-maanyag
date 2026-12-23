<?php

namespace App\Services;

use App\Exports\ReportWorkbook;
use PhpOffice\PhpWord\Element\Cell;
use PhpOffice\PhpWord\Element\Section;
use PhpOffice\PhpWord\Element\Table;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\Style\Language;
use PhpOffice\PhpWord\Style\Tab;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Any report as a Word file that the Owner can edit: real headings, bullets and tables, in the store's colours.
 *
 * @phpstan-import-type Report from ReportWorkbook
 */
class ReportDocument
{
    /** The width between the margins of an A4 page, in twips (1/20 of a point). */
    private const WIDTH = 10466;

    /** Tables up to this long stay on one page; longer ones continue on the next with their headings repeated. */
    private const TOGETHER = 16;

    private const ROSE = 'CC2A64';

    private const BERRY = 'A81F52';

    private const MUTED = '7B6674';

    private const PALE = 'FFF6F9';

    private const LINE = 'F6E2EA';

    public function __construct(private ReportChartImage $chartImage) {}

    /** @param Report $report */
    public function download(array $report, string $filename): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'report');
        $this->save($report, $path);

        return response()->download($path, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'])->deleteFileAfterSend();
    }

    /** @param Report $report */
    public function save(array $report, string $path): void
    {
        // Without this a product called "Tops & Tees" would break the file.
        Settings::setOutputEscapingEnabled(true);

        $word = $this->blank($report['title']);
        $page = $word->addSection(['paperSize' => 'A4', 'marginLeft' => 720, 'marginRight' => 720, 'marginTop' => 620, 'marginBottom' => 760, 'footerHeight' => 360]);
        $footer = $page->addFooter()->addTextRun(['tabs' => [new Tab('right', self::WIDTH)]]);
        $footer->addText("Calculated from the store records of Wear Me Maanyag\tPage ", 'small');
        $footer->addField('PAGE', [], [], null, 'small');
        $footer->addText(' of ', 'small');
        $footer->addField('NUMPAGES', [], [], null, 'small');

        $this->band($page, $report['title']);
        $this->cards($page, $report['cards'] ?? ReportWorkbook::salesCards($report));

        if (($report['notice'] ?? null) !== null) {
            $page->addText($this->clean($report['notice']), 'small', ['spaceBefore' => 160]);
        }

        if ($report['points'] !== []) {
            $page->addTitle('Main points', 2);

            foreach ($report['points'] as $point) {
                $page->addListItem($this->clean($point), 0, null, 'points', ['spaceAfter' => 40]);
            }
        }

        $this->notes($page, $report['notes'] ?? null);

        foreach ($report['sections'] as $section) {
            $this->section($page, $section, $report['compared_with'] !== null);
        }

        IOFactory::createWriter($word, 'Word2007')->save($path);
    }

    private function blank(string $title): PhpWord
    {
        $word = new PhpWord;
        $word->setDefaultFontName('Segoe UI');
        $word->setDefaultFontSize(10);
        $word->setDefaultParagraphStyle(['spaceAfter' => 0, 'spaceBefore' => 0]);
        $word->getCompatibility()->setOoxmlVersion(15);
        $word->getSettings()->setThemeFontLang(new Language('en-PH'));
        $word->getDocInfo()->setTitle($title)->setCreator('Wear Me Maanyag')->setCompany('Wear Me Maanyag');
        $word->addTitleStyle(1, ['bold' => true, 'size' => 18, 'color' => 'FFFFFF'], ['keepNext' => true]);
        $word->addTitleStyle(2, ['bold' => true, 'size' => 13, 'color' => self::BERRY], ['keepNext' => true, 'spaceBefore' => 300, 'spaceAfter' => 60]);
        $word->addFontStyle('small', ['size' => 8.5, 'color' => self::MUTED]);

        foreach (['points' => ['bullet', '•'], 'notes' => ['decimal', '%1.']] as $name => [$format, $text]) {
            $word->addNumberingStyle($name, ['type' => 'singleLevel', 'levels' => [
                ['format' => $format, 'text' => $text, 'left' => 360, 'hanging' => 260, 'tabPos' => 360, 'color' => self::ROSE, 'bold' => true, 'font' => 'Segoe UI'],
            ]]);
        }

        return $word;
    }

    /** The pink band with the logo and the title. */
    private function band(Section $page, string $title): void
    {
        $table = $this->table($page, 90);
        $table->addRow();
        $fill = ['bgColor' => self::BERRY, 'valign' => 'center'];
        $table->addCell(1200, $fill)->addImage(resource_path('images/report-logo.png'), ['width' => 44, 'height' => 44, 'alignment' => 'center']);
        $text = $table->addCell(self::WIDTH - 1200, $fill);
        $text->addTitle($this->clean($title), 1);
        $text->addText('Wear Me Maanyag  ·  Made on '.now('Asia/Manila')->format('M j, Y g:i A'), ['size' => 9, 'color' => 'FFE7EF']);
        $this->gap($page, 160);
    }

    /** @param list<array{string, mixed, string}> $cards */
    private function cards(Section|Cell $page, array $cards): void
    {
        if ($cards === []) {
            return;
        }

        $table = $this->table($page, 90);
        $table->addRow(null, ['cantSplit' => true]);
        $width = intdiv(self::WIDTH, count($cards));

        foreach ($cards as [$label, $value, $format]) {
            $cell = $table->addCell($width, ['bgColor' => self::PALE, 'borderTopSize' => 18, 'borderTopColor' => self::ROSE, 'borderLeftSize' => 24, 'borderLeftColor' => 'FFFFFF', 'borderRightSize' => 24, 'borderRightColor' => 'FFFFFF']);
            $cell->addText($this->clean($label), ['size' => 8.5, 'bold' => true, 'color' => self::MUTED]);
            $cell->addText(ReportValue::show($value, $format), ['size' => 14, 'bold' => true, 'color' => self::BERRY]);
        }
    }

    /** @param array{items: list<string>, written: string}|null $notes */
    private function notes(Section $page, ?array $notes): void
    {
        if ($notes === null) {
            return;
        }

        $this->gap($page, 200);
        $table = $this->table($page, 120, ['borderSize' => 6, 'borderColor' => 'FCCFDF', 'borderInsideVSize' => 0, 'borderInsideVColor' => self::PALE]);
        $table->addRow(null, ['cantSplit' => true]);
        $text = $table->addCell(self::WIDTH - 1700, ['bgColor' => self::PALE]);
        $text->addText("Maanyag's notes", ['bold' => true, 'size' => 13, 'color' => self::BERRY], ['spaceAfter' => 60]);

        foreach ($notes['items'] as $note) {
            $text->addListItem($this->clean($note), 0, null, 'notes', ['spaceAfter' => 60]);
        }

        $text->addText($this->clean('Written by AI from the figures in this file on '.$notes['written'].'. Use your own judgement before acting on them.'), 'small', ['spaceBefore' => 40]);
        [$width, $height] = getimagesize(resource_path('images/report-maanyag.png'));
        $table->addCell(1700, ['bgColor' => self::PALE, 'valign' => 'center'])
            ->addImage(resource_path('images/report-maanyag.png'), ['width' => 66, 'height' => round(66 * $height / $width), 'alignment' => 'center']);
    }

    /** @param array<string, mixed> $section */
    private function section(Section $page, array $section, bool $isCompared): void
    {
        // These figures already stand in the cards at the top.
        if ($section['name'] === 'sales_totals' && ! $isCompared && $section['rows'] !== []) {
            return;
        }

        $page->addTitle($this->clean($section['title']), 2);
        $page->addText($this->clean($section['scope']), 'small', ['keepNext' => true, 'spaceAfter' => 100]);

        if (isset($section['chart']) && count($section['chart']['labels']) > 1) {
            $this->chart($page, $section['chart']);
        }

        if ($section['rows'] === []) {
            $page->addText($this->clean($section['empty']), ['color' => self::MUTED]);

            return;
        }

        $this->rows($page, $section);
    }

    /** @param array{title?: string, unit?: string, labels: list<string>, values: list<float|int>} $chart */
    private function chart(Section $page, array $chart): void
    {
        $isMoney = ($chart['unit'] ?? 'money') === 'money';

        if (! $isMoney) {
            $page->addText($this->clean($chart['title']), ['bold' => true, 'size' => 9], ['keepNext' => true, 'spaceAfter' => 40]);
        }

        $image = base64_decode($isMoney ? $this->chartImage->brandBars($chart['labels'], $chart['values']) : $this->chartImage->pieceBars($chart['labels'], $chart['values']));
        [$width, $height] = getimagesizefromstring($image);
        $points = self::WIDTH / 20;
        $page->addTextRun(['keepNext' => true])->addImage($image, ['width' => $points, 'height' => round($points * $height / $width)]);
        $this->gap($page, 160);
    }

    /** @param array<string, mixed> $section */
    private function rows(Section $page, array $section): void
    {
        $columns = $section['columns'];
        $formats = array_column($section['rows'][0], 1);
        $shares = $section['widths'] ?? array_map(fn (int $index): int => $index === 0 ? 32 : ($columns[$index] === 'Category' ? 23 : 17), array_keys($columns));
        $widths = array_map(fn (float|int $share): int => (int) round(self::WIDTH * $share / array_sum($shares)), $shares);
        $isNumber = fn (int $index): bool => ! in_array($formats[$index], ReportValue::LEFT_ALIGNED, true) || str_ends_with($columns[$index], '%');
        $size = count($columns) > 6 ? 8 : 9;
        $isShort = count($section['rows']) <= self::TOGETHER;
        $hasTotal = isset($section['total']);
        $table = $this->table($page, count($columns) > 6 ? 70 : 100);
        $table->addRow(380, ['tblHeader' => true, 'cantSplit' => true]);

        foreach ($columns as $index => $column) {
            $table->addCell($widths[$index], ['bgColor' => self::ROSE, 'valign' => 'center'])
                ->addText($this->clean($column), ['bold' => true, 'size' => $size, 'color' => 'FFFFFF'], ['alignment' => $isNumber($index) ? 'end' : 'start', 'keepNext' => true]);
        }

        foreach ($section['rows'] as $number => $row) {
            $isLast = $number === array_key_last($section['rows']);
            $table->addRow(320, ['cantSplit' => true]);

            foreach ($row as $index => [$value, $format]) {
                $colours = $format === 'status' ? ReportValue::STATUS_COLOURS[$value] ?? null : null;
                $change = str_ends_with($format, '_change') && $value != 0 ? ($value > 0 ? '047857' : 'B91C1C') : null;
                $cell = $table->addCell($widths[$index], ['valign' => 'center', 'borderBottomSize' => 4, 'borderBottomColor' => self::LINE, 'bgColor' => $colours[1] ?? ($number % 2 === 1 ? self::PALE : 'FFFFFF')]);
                $run = $cell->addTextRun(['alignment' => $isNumber($index) ? 'end' : 'start', 'keepNext' => ($isShort && ! $isLast) || ($isLast && $hasTotal)]);

                if ($section['name'] === 'low_stock' && $index === 2 && $value === 0) {
                    $run->addText('Sold out  ', ['size' => $size, 'bold' => true, 'color' => 'B91C1C']);
                }

                $run->addText($this->clean(ReportValue::show($value, $format)), ['size' => $size, 'noProof' => true, 'bold' => $colours !== null, 'color' => $colours[0] ?? $change ?? '24151D']);
            }
        }

        if ($hasTotal) {
            $table->addRow(360, ['cantSplit' => true]);

            foreach ($section['total'] as $index => [$value, $format]) {
                $table->addCell($widths[$index], ['valign' => 'center', 'bgColor' => 'FFE7EF', 'borderTopSize' => 12, 'borderTopColor' => self::ROSE])
                    ->addText($this->clean(ReportValue::show($value, $format)), ['size' => $size, 'bold' => true, 'color' => self::BERRY], ['alignment' => $isNumber($index) ? 'end' : 'start']);
            }
        }
    }

    /** An empty line of an exact height, which also keeps two tables from joining. */
    private function gap(Section $page, int $height): void
    {
        $page->addTextRun(['spacing' => $height, 'spacingLineRule' => 'exact', 'keepNext' => true]);
    }

    /** @param array<string, int|string> $borders */
    private function table(Section|Cell $parent, int $padding, array $borders = []): Table
    {
        return $parent->addTable([...$borders, 'layout' => 'fixed', 'width' => self::WIDTH, 'unit' => 'dxa', 'cellMarginTop' => (int) ($padding / 2), 'cellMarginBottom' => (int) ($padding / 2), 'cellMarginLeft' => $padding, 'cellMarginRight' => $padding]);
    }

    /** Hidden control characters would stop Word from opening the file. */
    private function clean(string $text): string
    {
        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $text) ?? '';
    }
}
