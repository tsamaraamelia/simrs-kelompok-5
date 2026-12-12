<?php
/**
 * Fungsi bantu khusus modul Master Data & Gudang (Anggota 2).
 * Hanya dipakai di modules/master-data dan modules/gudang.
 */
defined('APP_NAME') || exit;

/** Daftar jenis barang standar (kode => label tampilan). */
function md_item_types(): array
{
    return [
        'bhp'   => 'Bahan Habis Pakai (BHP)',
        'alkes' => 'Alat Kesehatan',
        'obat'  => 'Obat & Cairan',
        'atk'   => 'Alat Tulis Kantor (ATK)',
        'umum'  => 'Perlengkapan Umum',
    ];
}

function md_item_type_label(string $type): string
{
    $types = md_item_types();
    return $types[$type] ?? ucfirst($type);
}

/** Semua kategori untuk dropdown. */
function md_get_categories(): array
{
    global $pdo;
    return $pdo->query('SELECT id, category_code, name FROM categories ORDER BY name')->fetchAll();
}

/** Semua satuan untuk dropdown. */
function md_get_units(): array
{
    global $pdo;
    return $pdo->query('SELECT id, name FROM units_of_measure ORDER BY name')->fetchAll();
}

/** Semua gudang untuk dropdown (opsional hanya yang aktif). */
function md_get_warehouses(bool $onlyActive = false): array
{
    global $pdo;
    $where = $onlyActive ? 'WHERE is_active = 1' : '';
    return $pdo->query("SELECT id, warehouse_code, name, location, is_active FROM warehouses {$where} ORDER BY name")->fetchAll();
}

/** Semua barang untuk dropdown (opsional hanya yang aktif). */
function md_get_items(bool $onlyActive = false): array
{
    global $pdo;
    $where = $onlyActive ? 'WHERE i.is_active = 1' : '';
    return $pdo->query(
        "SELECT i.id, i.item_code, i.name, u.name AS unit_name
         FROM items i
         JOIN units_of_measure u ON u.id = i.unit_id
         {$where}
         ORDER BY i.name"
    )->fetchAll();
}

/**
 * Hitung status stok berdasarkan jumlah, stok minimum, dan stok maksimum.
 * Mengembalikan ['code' => ..., 'label' => ..., 'badge' => ...].
 */
function md_stock_status(int $qty, int $minStock, int $maxStock): array
{
    if ($qty <= 0) {
        return ['code' => 'habis', 'label' => 'Habis', 'badge' => 'text-bg-danger'];
    }
    if ($minStock > 0 && $qty <= $minStock) {
        return ['code' => 'menipis', 'label' => 'Stok Menipis', 'badge' => 'text-bg-warning'];
    }
    if ($maxStock > 0 && $qty > $maxStock) {
        return ['code' => 'berlebih', 'label' => 'Melebihi Maks', 'badge' => 'text-bg-info'];
    }
    return ['code' => 'aman', 'label' => 'Aman', 'badge' => 'text-bg-success'];
}

/**
 * Render pagination seragam bergaya Bootstrap 5.
 * $pageUrlCallback menerima nomor halaman (int) dan mengembalikan URL lengkap.
 */
function md_render_pagination(int $page, int $totalPages, int $totalRows, callable $pageUrlCallback): void
{
    if ($totalPages <= 1) {
        return;
    }
    $start = max(1, $page - 2);
    $end   = min($totalPages, $page + 2);
    ?>
    <div class="card-body border-top d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="small text-muted">Halaman <?= $page ?> dari <?= $totalPages ?> (total <?= number_format($totalRows, 0, ',', '.') ?> data)</span>
        <nav aria-label="Navigasi halaman">
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= e($pageUrlCallback(max(1, $page - 1))) ?>">&laquo;</a>
                </li>
                <?php if ($start > 1): ?>
                    <li class="page-item"><a class="page-link" href="<?= e($pageUrlCallback(1)) ?>">1</a></li>
                    <?php if ($start > 2): ?><li class="page-item disabled"><span class="page-link">&hellip;</span></li><?php endif; ?>
                <?php endif; ?>
                <?php for ($p = $start; $p <= $end; $p++): ?>
                    <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                        <a class="page-link" href="<?= e($pageUrlCallback($p)) ?>"><?= $p ?></a>
                    </li>
                <?php endfor; ?>
                <?php if ($end < $totalPages): ?>
                    <?php if ($end < $totalPages - 1): ?><li class="page-item disabled"><span class="page-link">&hellip;</span></li><?php endif; ?>
                    <li class="page-item"><a class="page-link" href="<?= e($pageUrlCallback($totalPages)) ?>"><?= $totalPages ?></a></li>
                <?php endif; ?>
                <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= e($pageUrlCallback(min($totalPages, $page + 1))) ?>">&raquo;</a>
                </li>
            </ul>
        </nav>
    </div>
    <?php
}

/** Cek apakah error PDO adalah foreign key constraint violation (MySQL error 1451). */
function md_is_fk_error(PDOException $e): bool
{
    return (int) ($e->errorInfo[1] ?? 0) === 1451;
}

/** Cek apakah error PDO adalah duplicate unique key (MySQL error 1062). */
function md_is_duplicate_error(PDOException $e): bool
{
    return (int) ($e->errorInfo[1] ?? 0) === 1062;
}
