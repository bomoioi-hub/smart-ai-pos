<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Pelanggaran aturan bisnis (stok kurang, status dokumen tidak valid, dsb.).
 * Pesannya aman ditampilkan ke pengguna.
 */
class BusinessException extends RuntimeException
{
}
