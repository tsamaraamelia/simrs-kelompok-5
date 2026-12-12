<?php
/**
 * MODUL : Dashboard
 * PEMILIK: Anggota 1
 *
 * Sumber data:
 *   - Jenis barang, stok, stok minimum -> items, stock, warehouses   (Anggota 2) ✔ sudah dipakai
 *   - Total aset                       -> assets                     (Anggota 5) dipakai otomatis jika tabelnya sudah ada
 *   - Grafik barang masuk/keluar       -> stock_transactions         (Anggota 3) menunggu tabelnya
 * Selama tabel modul lain belum diimport, kartunya menampilkan "—" dan tidak error.
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_login();

$user = current_user();

// Sapu stok menipis -> notifikasi untuk Petugas Gudang (paling sering 5 menit sekali per sesi)
if (time() - ($_SESSION['low_stock_sync_at'] ?? 0) > 300) {
    sync_low_stock_notifications();
    $_SESSION['low_stock_sync_at'] = time();
}

$hasStock  = table_exists('stock') && table_exists('items') && table_exists('warehouses');
$hasAssets = table_exists('assets');

// ---- Angka kartu statistik ----
$itemCount = $totalQty = $inventoryValue = $warehouseCount = $restockCount = $emptyCount = $assetCount = null;

if ($hasStock) {
    $itemCount = (int) $pdo->query('SELECT COUNT(*) FROM items WHERE is_active = 1')->fetchColumn();

    $row = $pdo->query(
        'SELECT COALESCE(SUM(s.quantity), 0) AS qty,
                COALESCE(SUM(s.quantity * i.unit_price), 0) AS value,
                COUNT(DISTINCT w.id) AS warehouses
         FROM stock s
         JOIN items i ON i.id = s.item_id AND i.is_active = 1
         JOIN warehouses w ON w.id = s.warehouse_id AND w.is_active = 1'
    )->fetch();
    $totalQty       = (int) $row['qty'];
    $inventoryValue = (float) $row['value'];
    $warehouseCount = (int) $row['warehouses'];

    $row = $pdo->query(
        'SELECT COUNT(*) AS restock, COALESCE(SUM(s.quantity <= 0), 0) AS empty
         FROM stock s
         JOIN items i ON i.id = s.item_id AND i.is_active = 1
         JOIN warehouses w ON w.id = s.warehouse_id AND w.is_active = 1
         WHERE ' . LOW_STOCK_SQL
    )->fetch();
    $restockCount = (int) $row['restock'];
    $emptyCount   = (int) $row['empty'];
}
if ($hasAssets) {
    $assetCount = (int) $pdo->query('SELECT COUNT(*) FROM assets')->fetchColumn();
}

$canOpenStock = has_role([ROLE_PETUGAS_GUDANG, ROLE_MANAJEMEN]);
$num = static fn(?int $n): string => $n === null ? '—' : number_format($n, 0, ',', '.');

/** Rp 32,1 jt / Rp 1,2 M */
$shortRupiah = static function (float $v): string {
    if ($v >= 1e9) return 'Rp ' . number_format($v / 1e9, 1, ',', '.') . ' M';
    if ($v >= 1e6) return 'Rp ' . number_format($v / 1e6, 1, ',', '.') . ' jt';
    return format_rupiah($v);
};

// 'module' menentukan warna zona kartu (lihat style.css); 'tone' => 'alert' untuk kartu peringatan
$stats = [
    [
        'label' => 'Jenis barang aktif',
        'icon'  => 'bi-box-seam', 'module' => 'master-data',
        'value' => $num($itemCount),
        'note'  => $hasStock ? null : 'Menunggu modul Master Data',
    ],
    [
        'label' => $hasStock ? 'Total stok di ' . $warehouseCount . ' gudang' : 'Total stok',
        'icon'  => 'bi-stack', 'module' => 'gudang',
        'value' => $num($totalQty),
        'note'  => $hasStock ? 'Nilai persediaan ' . $shortRupiah($inventoryValue) : 'Menunggu modul Gudang',
    ],
    [
        'label' => 'Total aset rumah sakit',
        'icon'  => 'bi-hdd-rack', 'module' => 'aset',
        'value' => $num($assetCount),
        'note'  => $hasAssets ? null : 'Menunggu modul Aset',
    ],
    [
        'label' => 'Perlu restock',
        'icon'  => 'bi-exclamation-triangle', 'module' => 'gudang', 'tone' => 'alert',
        'value' => $num($restockCount),
        'note'  => $hasStock ? ($emptyCount . ' di antaranya habis') : 'Menunggu modul Gudang',
        'link'  => ($hasStock && $canOpenStock) ? 'modules/gudang/stok.php?state=menipis' : null,
    ],
];

// ---- Daftar barang yang perlu restock (paling kritis di atas) ----
$restockList = [];
if ($hasStock) {
    $restockList = $pdo->query(
        'SELECT i.item_code, i.name AS item_name, i.min_stock, s.quantity, s.warehouse_id,
                w.name AS warehouse_name, u.name AS unit_name
         FROM stock s
         JOIN items i ON i.id = s.item_id AND i.is_active = 1
         JOIN warehouses w ON w.id = s.warehouse_id AND w.is_active = 1
         LEFT JOIN units_of_measure u ON u.id = i.unit_id
         WHERE ' . LOW_STOCK_SQL . '
         ORDER BY (s.quantity <= 0) DESC, s.quantity / NULLIF(i.min_stock, 0) ASC, i.name
         LIMIT 6'
    )->fetchAll();
}

$recentActivities = $pdo->query(
    'SELECT a.action, a.module, a.description, a.created_at, u.name
     FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id
     ORDER BY a.created_at DESC, a.id DESC LIMIT 8'
)->fetchAll();

$hari  = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
$bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$todayLabel = $hari[(int) date('w')] . ', ' . date('j') . ' ' . $bulan[(int) date('n')] . ' ' . date('Y');

$pageTitle = 'Dashboard';
require __DIR__ . '/../../layouts/header.php';
?>

<div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-4">
    <div>
        <h2 class="h4 mb-1">Selamat datang, <?= e($user['name']) ?></h2>
        <p class="text-muted mb-0">Anda masuk sebagai <?= e($user['role_name']) ?> di <?= e(HOSPITAL_NAME) ?>.</p>
    </div>
    <p class="text-muted mb-0"><i class="bi bi-calendar3 me-1"></i><?= e($todayLabel) ?></p>
</div>

<div class="row g-3 mb-4">
    <?php foreach ($stats as $s): ?>
        <div class="col-sm-6 col-xl-3">
            <div class="card stat-card h-100 position-relative" data-module="<?= e($s['module']) ?>" <?= isset($s['tone']) ? 'data-tone="' . e($s['tone']) . '"' : '' ?>>
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="stat-icon"><i class="bi <?= e($s['icon']) ?>"></i></div>
                    <div class="min-w-0">
                        <div class="stat-value"><?= e($s['value']) ?></div>
                        <div class="stat-label"><?= e($s['label']) ?></div>
                        <?php if (!empty($s['note'])): ?>
                            <div class="stat-note"><?= e($s['note']) ?></div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if (!empty($s['link'])): ?>
                    <a href="<?= e(url($s['link'])) ?>" class="stretched-link" aria-label="Lihat daftar barang yang perlu restock"></a>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php if ($hasStock): ?>
<div class="card mb-4">
    <div class="card-header d-flex align-items-center">
        <span>Barang yang perlu restock</span>
        <?php if ($canOpenStock && $restockCount > count($restockList)): ?>
            <a href="<?= e(url('modules/gudang/stok.php?state=menipis')) ?>" class="ms-auto small fw-semibold">Lihat semua (<?= $restockCount ?>)</a>
        <?php endif; ?>
    </div>
    <?php if (!$restockList): ?>
        <div class="card-body text-center text-muted py-4">
            <i class="bi bi-check-circle text-success fs-3 d-block mb-2"></i>
            Semua stok di atas batas minimum.
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table align-middle">
                <thead>
                <tr><th>Barang</th><th>Gudang</th><th class="text-end">Sisa</th><th class="text-end">Minimum</th><th>Status</th></tr>
                </thead>
                <tbody>
                <?php foreach ($restockList as $r):
                    $empty = (int) $r['quantity'] <= 0; ?>
                    <tr>
                        <td>
                            <div class="fw-semibold"><?= e($r['item_name']) ?></div>
                            <div class="small text-muted"><?= e($r['item_code']) ?></div>
                        </td>
                        <td><?= e($r['warehouse_name']) ?></td>
                        <td class="text-end fw-semibold <?= $empty ? 'text-danger' : '' ?>"><?= max(0, (int) $r['quantity']) ?> <span class="fw-normal text-muted small"><?= e($r['unit_name'] ?? '') ?></span></td>
                        <td class="text-end text-muted"><?= (int) $r['min_stock'] ?></td>
                        <td>
                            <?php if ($empty): ?>
                                <span class="badge text-bg-danger">Habis</span>
                            <?php else: ?>
                                <span class="badge text-bg-warning">Menipis</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header">Aktivitas terbaru</div>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>Waktu</th><th>Pengguna</th><th>Modul</th><th>Keterangan</th></tr></thead>
            <tbody>
            <?php if (!$recentActivities): ?>
                <tr><td colspan="4" class="text-center text-muted py-4">Belum ada aktivitas.</td></tr>
            <?php endif; ?>
            <?php foreach ($recentActivities as $a): ?>
                <tr>
                    <td class="text-nowrap"><?= e(format_tanggal($a['created_at'], true)) ?></td>
                    <td><?= e($a['name'] ?? '—') ?></td>
                    <td><span class="module-badge" data-module="<?= e($a['module']) ?>"><?= e($a['module']) ?></span></td>
                    <td><?= e($a['description']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/../../layouts/footer.php'; ?>