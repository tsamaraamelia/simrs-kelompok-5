<?php
/**
 * MODUL : Dashboard
 * PEMILIK: Anggota 1
 *
 * TODO Anggota 1: isi kartu statistik & grafik setelah tabel anggota lain tersedia:
 *   - Total jenis barang & barang stok minimum -> items, stock          (Anggota 2)
 *   - Barang masuk/keluar & aktivitas          -> stock_transactions    (Anggota 3)
 *   - Total aset & barang rusak                -> assets                (Anggota 5)
 * Nama kolom WAJIB dicek dulu di file SQL masing-masing anggota.
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_login();

$user = current_user();

$stmt = $pdo->query(
    'SELECT a.action, a.module, a.description, a.created_at, u.name
     FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id
     ORDER BY a.created_at DESC LIMIT 8'
);
$recentActivities = $stmt->fetchAll();

$stats = [
    ['label' => 'Total Jenis Barang', 'icon' => 'bi-box-seam',          'value' => '—'],
    ['label' => 'Total Stok',         'icon' => 'bi-stack',             'value' => '—'],
    ['label' => 'Total Aset',         'icon' => 'bi-hdd-rack',          'value' => '—'],
    ['label' => 'Stok Minimum',       'icon' => 'bi-exclamation-triangle', 'value' => '—'],
];

$pageTitle = 'Dashboard';
require __DIR__ . '/../../layouts/header.php';
?>

<div class="mb-4">
    <h2 class="h5 mb-1">Selamat datang, <?= e($user['name']) ?></h2>
    <p class="text-muted mb-0"><?= e($user['role_name']) ?> &middot; <?= e(format_tanggal(date('Y-m-d'))) ?></p>
</div>

<div class="row g-3 mb-4">
    <?php foreach ($stats as $s): ?>
        <div class="col-sm-6 col-xl-3">
            <div class="card stat-card h-100">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="stat-icon"><i class="bi <?= e($s['icon']) ?>"></i></div>
                    <div>
                        <div class="stat-value"><?= e($s['value']) ?></div>
                        <div class="stat-label"><?= e($s['label']) ?></div>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="card">
    <div class="card-header">Aktivitas Terbaru</div>
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead><tr><th>Waktu</th><th>Pengguna</th><th>Modul</th><th>Keterangan</th></tr></thead>
            <tbody>
            <?php if (!$recentActivities): ?>
                <tr><td colspan="4" class="text-center text-muted">Belum ada aktivitas.</td></tr>
            <?php endif; ?>
            <?php foreach ($recentActivities as $a): ?>
                <tr>
                    <td class="text-nowrap"><?= e(format_tanggal($a['created_at'], true)) ?></td>
                    <td><?= e($a['name'] ?? '-') ?></td>
                    <td><span class="badge text-bg-light"><?= e($a['module']) ?></span></td>
                    <td><?= e($a['description']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/../../layouts/footer.php'; ?>
