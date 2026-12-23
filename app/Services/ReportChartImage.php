<?php

namespace App\Services;

use App\Models\Product;
use GdImage;
use Illuminate\Support\Collection;

class ReportChartImage
{
    /**
     * @param  Collection<int, Product>  $products
     * @return Collection<int, Product>
     */
    public static function topStockProducts(Collection $products): Collection
    {
        return $products
            ->filter(fn (Product $product): bool => $product->status === 'active' && ! $product->trashed())
            ->sortBy([['quantity', 'desc'], ['product_name', 'asc'], ['id', 'asc']])
            ->take(10)
            ->values();
    }

    /**
     * Bars in the store's pink, drawn large so they stay sharp in print. The highest one is darker.
     *
     * @param  list<string>  $labels
     * @param  list<float|int>  $values
     */
    public function brandBars(array $labels, array $values): string
    {
        $image = imagecreatetruecolor(1600, 440);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        $ink = imagecolorallocate($image, 123, 102, 116);
        $grid = imagecolorallocate($image, 246, 226, 234);
        $pink = imagecolorallocate($image, 240, 138, 172);
        $strongest = imagecolorallocate($image, 204, 42, 100);
        $font = resource_path('fonts/Inter-Regular.ttf');
        $bold = resource_path('fonts/Inter-Bold.ttf');
        $isNamed = false;
        [$left, $right, $top, $bottom] = [120, 1590, 46, 388];

        // Round steps such as 500 or 1,000 read easier than an exact third of the highest day.
        $highest = max(1.0, ...array_map(floatval(...), $values));
        $size = 10 ** floor(log10($highest / 4));
        $step = $size * collect([1, 2, 2.5, 5, 10])->first(fn (float $multiple): bool => $size * $multiple * 4 >= $highest, 10);
        $max = $step * ceil($highest / $step);

        for ($value = 0.0; $value <= $max + $step / 2; $value += $step) {
            $y = (int) round($bottom - ($bottom - $top) * $value / $max);
            imagefilledrectangle($image, $left, $y, $right, $y + 1, $grid);
            $label = '₱'.number_format($value, $step < 1 ? 2 : 0);
            $box = imagettfbbox(17, 0, $font, $label);
            imagettftext($image, 17, 0, $left - 16 - ($box[2] - $box[0]), $y + 8, $ink, $font, $label);
        }

        $slot = ($right - $left) / max(1, count($labels));
        $width = min(90, $slot * 0.7);
        $every = max(1, (int) ceil(count($labels) / 11));

        foreach ($labels as $index => $bucket) {
            $value = max(0.0, (float) ($values[$index] ?? 0));
            $center = $left + $slot * ($index + 0.5);

            if ($value > 0) {
                $barTop = (int) round($bottom - max(3, ($bottom - $top) * $value / $max));
                $this->bar($image, (int) round($center - $width / 2), $barTop, (int) round($center + $width / 2), $bottom, $value >= $highest ? $strongest : $pink);

                // Only the highest bar is named; the table below holds the rest.
                if ($value >= $highest && ! $isNamed) {
                    $isNamed = true;
                    $label = '₱'.number_format($value, fmod($value, 1.0) === 0.0 ? 0 : 2);
                    $box = imagettfbbox(18, 0, $bold, $label);
                    $x = min($right - ($box[2] - $box[0]), max($left, $center - ($box[2] - $box[0]) / 2));
                    imagettftext($image, 18, 0, (int) round($x), $barTop - 12, $strongest, $bold, $label);
                }
            }

            if ($index % $every === 0) {
                $box = imagettfbbox(17, 0, $font, $bucket);
                imagettftext($image, 17, 0, (int) round($center - ($box[2] - $box[0]) / 2), $bottom + 38, $ink, $font, $bucket);
            }
        }

        return $this->encode($image);
    }

    /** The store logo as a small PNG, because emails cannot rely on the WebP original. */
    public function logo(): string
    {
        $original = imagecreatefromwebp(public_path('images/wear-me-maanyag-logo-200.webp'));
        [$width, $height] = [imagesx($original), imagesy($original)];
        $logo = imagecreatetruecolor($width, $height);
        imagefill($logo, 0, 0, imagecolorallocate($logo, 255, 255, 255));
        imagecopy($logo, $original, 0, 0, 0, 0, $width, $height);

        return $this->encode($logo);
    }

    /**
     * @param  Collection<int, Product>  $products
     */
    public function stockBars(Collection $products): string
    {
        return $this->pieceBars($products->pluck('product_name')->all(), $products->map(fn (Product $product): int => (int) $product->quantity)->all());
    }

    /**
     * Lying bars with the number of pieces after each.
     *
     * @param  array<int, string>  $labels
     * @param  array<int, int>  $values
     */
    public function pieceBars(array $labels, array $values): string
    {
        $height = max(220, 30 + count($labels) * 58);
        $image = imagecreatetruecolor(1600, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        $ink = imagecolorallocate($image, 36, 21, 29);
        $track = imagecolorallocate($image, 255, 240, 245);
        $rose = imagecolorallocate($image, 204, 42, 100);
        $font = resource_path('fonts/Inter-Regular.ttf');
        $bold = resource_path('fonts/Inter-Bold.ttf');

        if ($labels === []) {
            imagettftext($image, 20, 0, 600, (int) ($height / 2), $ink, $font, 'No active products to graph.');

            return $this->encode($image);
        }

        $max = max(1, ...array_values($values));

        foreach (array_values($labels) as $index => $label) {
            $pieces = array_values($values)[$index];
            $y = 14 + $index * 58;
            imagettftext($image, 18, 0, 6, $y + 28, $ink, $font, mb_strimwidth($label, 0, 38, '…'));
            $this->bar($image, 520, $y, 1490, $y + 38, $track, 'right');

            if ($pieces > 0) {
                $this->bar($image, 520, $y, 520 + max(6, (int) round(970 * $pieces / $max)), $y + 38, $rose, 'right');
            }

            imagettftext($image, 18, 0, 1512, $y + 28, $ink, $bold, number_format($pieces));
        }

        return $this->encode($image);
    }

    /** A bar with rounded corners; $round names the edge that is not on the axis. */
    private function bar(GdImage $image, int $left, int $top, int $right, int $bottom, int $color, string $round = 'top'): void
    {
        $radius = (int) min(9, ($right - $left) / 2, $bottom - $top);

        if ($round === 'top') {
            imagefilledrectangle($image, $left, $top + $radius, $right, $bottom, $color);
            imagefilledrectangle($image, $left + $radius, $top, $right - $radius, $top + $radius, $color);
        } else {
            $radius = (int) min(9, $right - $left, ($bottom - $top) / 2);
            imagefilledrectangle($image, $left, $top, $right - $radius, $bottom, $color);
            imagefilledrectangle($image, $right - $radius, $top + $radius, $right, $bottom - $radius, $color);
        }

        $corners = $round === 'top'
            ? [[$left + $radius, $top + $radius], [$right - $radius, $top + $radius]]
            : [[$right - $radius, $top + $radius], [$right - $radius, $bottom - $radius]];

        foreach ($corners as [$x, $y]) {
            imagefilledellipse($image, $x, $y, $radius * 2, $radius * 2, $color);
        }
    }

    private function encode(GdImage $image): string
    {
        ob_start();

        try {
            imagepng($image);

            return base64_encode((string) ob_get_contents());
        } finally {
            ob_end_clean();
            imagedestroy($image);
        }
    }
}
