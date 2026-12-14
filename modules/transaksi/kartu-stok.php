<?php
/** Kartu stok per barang (Anggota 3) */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_GUDANG, ROLE_MANAJEMEN]);
require_once __DIR__ . '/_helpers.php';

$itemId      = (int) ($_GET['item_id'] ?? 0);
$warehouseId = (int) ($_GET['warehouse_id'] ?? 0);
$from        = (string) ($_GET['from'] ?? '');
$to          = (string) ($_GET['to'] ?? '');

$rows = [];
$page = $pages = 1;
$total = 0;
if ($itemId) {
    $sql = 'FROM stock_transactions t JOIN warehouses w ON w.id = t.warehouse_id JOIN users u ON u.id = t.created_by WHERE t.item_id = ?';
    $params = [$itemId];
    if ($warehouseId) { $sql .= ' AND t.warehouse_id = ?'; $params[] = $warehouseId; }
    if ($from !== '') { $sql .= ' AND DATE(t.transaction_date) >= ?'; $params[] = $from; }
    if ($to !== '')   { $sql .= ' AND DATE(t.transaction_date) <= ?'; $params[] = $to; }
    [$page, $pages, $total, $limit] = trx_paginate($sql, $params, 25);
    // Urut sesuai pencatatan supaya kolom saldo selalu runtut
    $rows = trx_all("SELECT t.*, w.name AS warehouse_name, u.name AS actor_name {$sql} ORDER BY COALESCE(t.notes, '') LIKE '[demo]%' DESC, t.id {$limit}", $params);
}
$stocks = $itemId ? trx_all('SELECT w.name, s.quantity FROM stock s JOIN warehouses w ON w.id = s.warehouse_id WHERE s.item_id = ? ORDER BY w.name', [$itemId]) : [];

$pageTitle = 'Kartu Stok';
require __DIR__ . '/../../layouts/header.php';
trx_print_style();
?>
<div class="card mb-3"><div class="card-body">
    <form method="get" class="row g-2">
        <div class="col-md-4"><select name="item_id" class="form-select" required><option value="">Pilih barang</option>
            <?php foreach (md_get_items() as $it): ?><option value="<?= (int) $it['id'] ?>" <?= $itemId === (int) $it['id'] ? 'selected' : '' ?>><?= e($it['item_code'] . ' - ' . $it['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-3"><select name="warehouse_id" class="form-select"><option value="">Semua gudang</option>
            <?php foreach (md_get_warehouses() as $w): ?><option value="<?= (int) $w['id'] ?>" <?= $warehouseId === (int) $w['id'] ? 'selected' : '' ?>><?= e($w['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-2"><input type="date" name="from" value="<?= e($from) ?>" class="form-control" title="Dari tanggal"></div>
        <div class="col-md-2"><input type="date" name="to" value="<?= e($to) ?>" class="form-control" title="Sampai tanggal"></div>
        <div class="col-md-1 d-grid"><button type="submit" class="btn btn-outline-primary"><i class="bi bi-search"></i></button></div>
    </form>
</div></div>

<?php if (!$itemId): ?>
    <div class="alert alert-info">Pilih barang untuk melihat kartu stoknya.</div>
<?php else: ?>
<div class="card" id="bukti">
    <div class="card-header d-flex flex-wrap gap-2 align-items-center">
        <span>Stok saat ini:</span>
        <?php foreach ($stocks as $s): ?><span class="badge text-bg-light border"><?= e($s['name']) ?>: <?= (int) $s['quantity'] ?></span><?php endforeach; ?>
        <button type="button" class="btn btn-outline-primary btn-sm ms-auto" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak</button>
    </div>
    <div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>Tanggal</th><th>No. Dokumen</th><th>Gudang</th><th class="text-end">Masuk</th><th class="text-end">Keluar</th><th class="text-end">Saldo gudang</th><th>Keterangan</th><th>Petugas</th></tr></thead>
        <tbody>
        <?php if (!$rows): ?><tr><td colspan="8" class="text-center text-muted py-4">Belum ada pergerakan stok.</td></tr><?php endif; ?>
        <?php foreach ($rows as $r): $in = STOK_ARAH[$r['transaction_type']] > 0; ?>
            <tr>
                <td class="text-nowrap"><?= e(format_tanggal($r['transaction_date'], true)) ?></td>
                <td class="text-nowrap"><code><?= e($r['transaction_no']) ?></code></td>
                <td><?= e($r['warehouse_name']) ?></td>
                <td class="text-end text-success"><?= $in ? (int) $r['quantity'] : '' ?></td>
                <td class="text-end text-danger"><?= $in ? '' : (int) $r['quantity'] ?></td>
                <td class="text-end fw-bold"><?= (int) $r['balance_after'] ?></td>
                <td class="small"><?= e($r['notes'] ?: ucfirst(str_replace('_', ' ', $r['transaction_type'])) . ($r['source'] ? ' dari ' . $r['source'] : '')) ?></td>
                <td class="small"><?= e($r['actor_name']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php md_render_pagination($page, $pages, $total, trx_page_url('kartu-stok.php')); ?>
</div>
<?php endif; ?>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
