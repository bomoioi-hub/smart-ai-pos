<?php

namespace App\Services;

use App\Models\Product;
use Picqer\Barcode\Renderers\SvgRenderer;
use Picqer\Barcode\Types\TypeCode128;
use Picqer\Barcode\Types\TypeEan13;

/**
 * Barcode internal toko memakai EAN-13 dengan prefix 2x (rentang "in-store"
 * GS1 yang aman untuk dipakai internal tanpa bentrok dengan kode pabrik).
 */
class BarcodeService
{
    public function generateEan13(): string
    {
        do {
            $base = '20'.str_pad((string) random_int(0, 9999999999), 10, '0', STR_PAD_LEFT);
            $code = $base.$this->checkDigit($base);
        } while (Product::withTrashed()->where('barcode', $code)->exists());

        return $code;
    }

    public function checkDigit(string $twelve): int
    {
        $sum = 0;
        foreach (str_split($twelve) as $i => $d) {
            $sum += (int) $d * ($i % 2 === 0 ? 1 : 3);
        }

        return (10 - $sum % 10) % 10;
    }

    public function isValidEan13(string $code): bool
    {
        return (bool) preg_match('/^\d{13}$/', $code) && (int) $code[12] === $this->checkDigit(substr($code, 0, 12));
    }

    /** SVG barcode: EAN-13 bila valid, selain itu Code128. */
    public function svg(string $code, float $widthFactor = 1.6, int $height = 50): string
    {
        $type = $this->isValidEan13($code) ? new TypeEan13() : new TypeCode128();
        $barcode = $type->getBarcode($code);
        $renderer = new SvgRenderer();
        $renderer->setForegroundColor([0, 0, 0]);

        return $renderer->render($barcode, $barcode->getWidth() * $widthFactor, $height);
    }
}
