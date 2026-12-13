<?php
/** Daftar Barang Keluar (Anggota 3) */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_GUDANG]);
require_once __DIR__ . '/_helpers.php';

$q = trim((string) ($_GET['q'] ?? ''));
$params = [];
$from = 'FROM stock_transactions t
         JOIN items i ON i.id = t.item_id
         JOIN warehouses w ON w.id = t.warehouse_id
         JOIN hospital_units hu ON hu.id = t.hospital_unit_id
         JOIN users usr ON usr.id = t.created_by
         LEFT JOIN stock_transactions r ON r.reversal_of = t.id
         WHERE t.transaction_type = \'barang_keluar\'';
if ($q !== '') {
    $from  .= ' AND (t.transaction_no LIKE ? OR i.name LIKE ? OR hu.unit_name LIKE ?)';
    $params = array_fill(0, 3, "%{$q}%");
}
[$page, $pages, $total, $limit] = trx_paginate($from, $params);
$rows = trx_all("SELECT t.*, i.name AS item_name, w.name AS warehouse_name, hu.unit_name, usr.name AS actor_name, r.id AS reversed_id
                 {$from} ORDER BY t.id DESC {$limit}", $params);

$pageTitle = 'Barang Keluar';
require __DIR__ . '/../../layouts/header.php';
?>
<div class="card">
    <div class="card-header d-flex flex-wrap align-items-center gap-2">
        <span>Daftar Barang Keluar <span class="badge text-bg-light ms-1"><?= $total ?></span></span>
        <a href="<?= e(url('modules/transaksi/barang-keluar-form.php')) ?>" class="btn btn-primary btn-sm ms-auto"><i class="bi bi-plus-lg me-1"></i>Catat Barang Keluar</a>
    </div>
    <div class="card-body border-bottom">
        <form method="get" class="d-flex gap-2">
            <input type="search" name="q" value="<?= e($q) ?>" class="form-control" placeholder="Cari nomor, barang, atau unit">
            <button type="submit" class="btn btn-outline-primary"><i class="bi bi-search"></i></button>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>No.</th><th>Tanggal</th><th>Barang</th><th>Gudang asal</th><th>Unit penerima</th><th class="text-end">Jumlah</th><th>Petugas</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php if (!$rows): ?><tr><td colspan="9" class="text-center text-muted py-4">Belum ada transaksi barang keluar.</td></tr><?php endif; ?>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td class="text-nowrap"><code><?= e($r['transaction_no']) ?></code></td>
                    <td class="text-nowrap"><?= e(format_tanggal($r['transaction_date'])) ?></td>
                    <td><?= e($r['item_name']) ?></td>
                    <td><?= e($r['warehouse_name']) ?></td>
                    <td><?= e($r['unit_name']) ?></td>
                    <td class="text-end fw-semibold">-<?= (int) $r['quantity'] ?></td>
                    <td><?= e($r['actor_name']) ?></td>
                    <td><?= trx_badge($r['reversed_id'] ? 'dibatalkan' : 'selesai') ?></td>
                    <td><a class="btn btn-sm btn-outline-primary" title="Bukti pengeluaran" href="<?= e(url('modules/transaksi/barang-keluar-detail.php?id=' . (int) $r['id'])) ?>"><i class="bi bi-receipt"></i></a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php md_render_pagination($page, $pages, $total, trx_page_url('barang-keluar.php')); ?>
</div>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
