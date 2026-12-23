<?php

namespace App\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as PdfDocument;
use Illuminate\Support\Facades\File;

/** Makes every report PDF, so they all share the store's fonts, header and page numbers. */
class ReportPdf
{
    private const FONTS = [
        ['Inter', 'normal', 'Inter-Regular.ttf'],
        ['Inter', 'bold', 'Inter-Bold.ttf'],
        ['Montserrat', 'bold', 'Montserrat-ExtraBold.ttf'],
    ];

    /** @param array<string, mixed> $data */
    public function make(string $view, array $data): PdfDocument
    {
        // The PDF engine keeps its reading of the store fonts here, and a fresh server does not have the folder yet.
        File::ensureDirectoryExists(storage_path('fonts'));

        // Only the letters that a file uses are stored in it, which keeps it small.
        $pdf = Pdf::loadView($view, $data)->setOption('isFontSubsettingEnabled', true);
        $dompdf = $pdf->getDomPDF();

        foreach (self::FONTS as [$family, $weight, $file]) {
            $dompdf->getFontMetrics()->registerFont(['family' => $family, 'weight' => $weight, 'style' => 'normal'], resource_path('fonts/'.$file));
        }

        $pdf->render();
        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('Inter');
        $size = 6;
        $width = $dompdf->getFontMetrics()->getTextWidth('Page 1 of 1', $font, $size);
        $canvas->page_text($canvas->get_width() - 30 - $width, $canvas->get_height() - 27.5, 'Page {PAGE_NUM} of {PAGE_COUNT}', $font, $size, [0.482, 0.4, 0.455]);

        return $pdf;
    }

    /** One of the pictures in resources/images, ready to be placed inside a file. */
    public static function picture(string $name): string
    {
        $type = str_ends_with($name, '.jpg') ? 'jpeg' : 'png';

        return "data:image/{$type};base64,".base64_encode(File::get(resource_path('images/'.$name)));
    }
}
