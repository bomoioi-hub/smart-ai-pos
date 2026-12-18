<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ekspor tabel ke .xlsx dengan kop laporan (logo + identitas swalayan).
 * $columns: [['label' => 'Nama', 'key' => 'name', 'type' => 'text|money|number|date'], ...]
 */
class ExcelExporter
{
    public function download(string $filename, string $title, array $columns, iterable $rows, array $meta = [], array $totals = []): StreamedResponse
    {
        $book = $this->build($title, $columns, $rows, $meta, $totals);

        return new StreamedResponse(function () use ($book) {
            (new Xlsx($book))->save('php://output');
        }, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    public function build(string $title, array $columns, iterable $rows, array $meta = [], array $totals = []): Spreadsheet
    {
        $book = new Spreadsheet();
        $book->getProperties()->setCreator(setting('app_name'))->setTitle($title);
        $sheet = $book->getActiveSheet();
        $sheet->setTitle(mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', '', $title), 0, 31));
        $lastCol = Coordinate::stringFromColumnIndex(count($columns));

        $logo = setting('store_logo') ? public_path(setting('store_logo')) : null;
        $startCol = 'A';
        if ($logo && is_file($logo) && in_array(strtolower(pathinfo($logo, PATHINFO_EXTENSION)), ['png', 'jpg', 'jpeg'])) {
            $d = new Drawing();
            $d->setPath($logo)->setHeight(48)->setCoordinates('A1')->setWorksheet($sheet);
            $startCol = 'B';
        }
        $sheet->setCellValue($startCol.'1', setting('store_name'))->getStyle($startCol.'1')->getFont()->setBold(true)->setSize(14);
        $sheet->setCellValue($startCol.'2', trim(setting('store_address').' · '.setting('store_phone'), ' ·'));
        $sheet->setCellValue($startCol.'3', $title)->getStyle($startCol.'3')->getFont()->setBold(true)->setSize(12);
        $r = 4;
        foreach ($meta as $label => $value) {
            $sheet->setCellValue($startCol.$r, $label.': '.$value);
            $r++;
        }
        $sheet->setCellValue($startCol.$r, 'Dicetak: '.now()->format('d/m/Y H:i').' oleh '.(auth()->user()->name ?? 'sistem'));
        $headerRow = $r + 2;

        foreach ($columns as $i => $col) {
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($i + 1).$headerRow, $col['label']);
        }
        $sheet->getStyle("A{$headerRow}:{$lastCol}{$headerRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F766E']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);

        $row = $headerRow + 1;
        foreach ($rows as $item) {
            $item = is_array($item) ? $item : (array) $item;
            foreach ($columns as $i => $col) {
                $value = data_get($item, $col['key']);
                $cell = Coordinate::stringFromColumnIndex($i + 1).$row;
                $type = $col['type'] ?? 'text';
                if (in_array($type, ['money', 'number', 'qty'], true) && $value !== null && $value !== '') {
                    $sheet->setCellValueExplicit($cell, (float) $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC);
                } else {
                    $sheet->setCellValueExplicit($cell, (string) $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                }
            }
            $row++;
        }
        $lastRow = max($headerRow, $row - 1);
        if ($totals) {
            $sheet->setCellValue("A{$row}", 'TOTAL');
            foreach ($columns as $i => $col) {
                if (array_key_exists($col['key'], $totals)) {
                    $sheet->setCellValue(Coordinate::stringFromColumnIndex($i + 1).$row, (float) $totals[$col['key']]);
                }
            }
            $sheet->getStyle("A{$row}:{$lastCol}{$row}")->getFont()->setBold(true);
            $lastRow = $row;
        }
        foreach ($columns as $i => $col) {
            $letter = Coordinate::stringFromColumnIndex($i + 1);
            $fmt = match ($col['type'] ?? 'text') { 'money' => '#,##0', 'number' => '#,##0.##', 'qty' => '#,##0.###', default => null };
            if ($fmt) {
                $sheet->getStyle("{$letter}".($headerRow + 1).":{$letter}{$lastRow}")->getNumberFormat()->setFormatCode($fmt);
            }
            $sheet->getColumnDimension($letter)->setAutoSize(true);
        }
        $sheet->getStyle("A{$headerRow}:{$lastCol}{$lastRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('CBD5E1');
        $sheet->freezePane('A'.($headerRow + 1));
        $sheet->setAutoFilter("A{$headerRow}:{$lastCol}{$lastRow}");

        return $book;
    }
}
