<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penomoran dokumen (INV, PO, GRN, ...) per prefix per hari.
 * Penambahan nomor memakai satu pernyataan atomik INSERT ... ON DUPLICATE KEY UPDATE
 * sehingga dua kasir yang bertransaksi bersamaan tidak pernah mendapat nomor yang sama
 * dan tidak terjadi deadlock (kunci tulis langsung diambil, tanpa peningkatan dari kunci baca).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Tanpa kolom auto-increment agar LAST_INSERT_ID(expr) dipakai murni sebagai penghitung.
        Schema::create('document_sequences', function (Blueprint $t) {
            $t->string('prefix', 10);
            $t->string('period', 8); // YYYYMMDD
            $t->unsignedInteger('last_number')->default(0);
            $t->primary(['prefix', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_sequences');
    }
};
