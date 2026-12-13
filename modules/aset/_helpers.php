<?php
/**
 * HELPER MODUL MANAJEMEN ASET (Anggota 5)
 */
defined('APP_NAME') || exit;

/**
 * Mengecek apakah error PDO disebabkan oleh relasi Foreign Key (data masih dipakai tabel lain).
 */
function aset_is_fk_error(PDOException $e): bool
{
    return $e->getCode() === '23000' || (int) ($e->errorInfo[1] ?? 0) === 1451;
}

/**
 * Format angka ke Rupiah (contoh: Rp 12.500.000).
 */
function aset_rupiah($nominal): string
{
    return 'Rp ' . number_format((float) $nominal, 0, ',', '.');
}

/**
 * Format tanggal YYYY-MM-DD ke format rapi Indonesia (contoh: 13 Des 2026).
 */
function aset_tgl(?string $date): string
{
    if (!$date || $date === '0000-00-00') {
        return '-';
    }
    $ts = strtotime($date);
    if (!$ts) {
        return '-';
    }
    $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return date('d', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
}

/**
 * Komponen pagination Bootstrap 5 seragam di bagian bawah kartu tabel.
 */
function aset_render_pagination(int $page, int $totalPages, int $total, callable $pageUrl): void
{
    if ($total <= 0 || $totalPages <= 1) {
        return;
    }
    ?>
    <div class="card-footer d-flex flex-wrap align-items-center justify-content-between gap-2 bg-white">
        <div class="small text-muted">
            Halaman <strong><?= $page ?></strong> dari <strong><?= $totalPages ?></strong>
            (Total <?= number_format($total, 0, ',', '.') ?> data)
        </div>
        <nav aria-label="Navigasi halaman">
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= e($pageUrl(max(1, $page - 1))) ?>">«</a>
                </li>
                <?php
                $start = max(1, $page - 2);
                $end   = min($totalPages, $page + 2);
                for ($i = $start; $i <= $end; $i++): ?>
                    <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                        <a class="page-link" href="<?= e($pageUrl($i)) ?>"><?= $i ?></a>
                    </li>
                <?php endfor; ?>
                <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= e($pageUrl(min($totalPages, $page + 1))) ?>">»</a>
                </li>
            </ul>
        </nav>
    </div>
    <?php
}