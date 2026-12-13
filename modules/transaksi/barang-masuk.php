<?php
/** MODUL: Transaksi Logistik - daftar Barang Masuk (Anggota 3) */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_GUDANG]);
require_once __DIR__ . '/../master-data/_helpers.php';

$q           = trim((string) ($_GET['q'] ?? ''));
$warehouseId = (int) ($_GET['warehouse_id'] ?? 0);
$from        = (string) ($_GET['from'] ?? '');
$to          = (string) ($_GET['to'] ?? '');
$page        = max(1, (int) ($_GET['page'] ?? 1));
$perPage     = 10;

$where  = ["t.transaction_type = 'barang_masuk'"];
$params = [];
if ($q !== '') {
    $where[] = '(t.transaction_no LIKE ? OR i.name LIKE ? OR i.item_code LIKE ? OR t.source LIKE ? OR t.invoice_no LIKE ?)';
    array_push($params, ...array_fill(0, 5, "%{$q}%"));
}
if ($warehouseId > 0) {
    $where[]  = 't.warehouse_id = ?';
    $params[] = $warehouseId;
}
if ($from !== '') {
    $where[]  = 'DATE(t.transaction_date) >= ?';
    $params[] = $from;
}
if ($to !== '') {
    $where[]  = 'DATE(t.transaction_date) <= ?';
    $params[] = $to;
}
$whereSql = 'WHERE ' . implode(' AND ', $where);
$joins = 'FROM stock_transactions t
          JOIN items i ON i.id = t.item_id
          JOIN units_of_measure u ON u.id = i.unit_id
          JOIN warehouses w ON w.id = t.warehouse_id
          JOIN users usr ON usr.id = t.created_by
          LEFT JOIN stock_transactions r ON r.reversal_of = t.id';

$stmt = $pdo->prepare("SELECT COUNT(*) {$joins} {$whereSql}");
$stmt->execute($params);
$total      = (int) $stmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT t.*, i.item_code, i.name AS item_name, u.name AS unit_name, w.name AS warehouse_name,
            usr.name AS actor_name, r.id AS reversed_id
     {$joins} {$whereSql}
     ORDER BY t.id DESC LIMIT {$perPage} OFFSET {$offset}"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$pageUrl = static function (int $p) use ($q, $warehouseId, $from, $to): string {
    return url('modules/transaksi/barang-masuk.php?' . http_build_query(array_filter([
        'q' => $q, 'warehouse_id' => $warehouseId ?: null, 'from' => $from, 'to' => $to, 'page' => $p,
    ])));
};

$pageTitle = 'Barang Masuk';
require __DIR__ . '/../../layouts/header.php';
?>
<div class="card">
    <div class="card-header d-flex flex-wrap align-items-center gap-2">
        <span>Daftar Barang Masuk <span class="badge text-bg-light ms-1"><?= number_format($total, 0, ',', '.') ?></span></span>
        <a href="<?= e(url('modules/transaksi/barang-masuk-form.php')) ?>" class="btn btn-primary btn-sm ms-auto">
            <i class="bi bi-plus-lg me-1"></i>Catat Barang Masuk
        </a>
    </div>

    <div class="card-body border-bottom">
        <form method="get" class="row g-2">
            <div class="col-md-4">
                <input type="search" name="q" value="<?= e($q) ?>" class="form-control" placeholder="Cari nomor, barang, asal, atau faktur">
            </div>
            <div class="col-md-3">
                <select name="warehouse_id" class="form-select">
                    <option value="">Semua gudang</option>
                    <?php foreach (md_get_warehouses() as $w): ?>
                        <option value="<?= (int) $w['id'] ?>" <?= $warehouseId === (int) $w['id'] ? 'selected' : '' ?>><?= e($w['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2"><input type="date" name="from" value="<?= e($from) ?>" class="form-control" title="Dari tanggal"></div>
            <div class="col-md-2"><input type="date" name="to" value="<?= e($to) ?>" class="form-control" title="Sampai tanggal"></div>
            <div class="col-md-1 d-flex gap-1">
                <button type="submit" class="btn btn-outline-primary flex-fill" title="Cari"><i class="bi bi-search"></i></button>
                <a href="<?= e(url('modules/transaksi/barang-masuk.php')) ?>" class="btn btn-outline-secondary" title="Reset"><i class="bi bi-x-lg"></i></a>
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
            <tr>
                <th>No. Transaksi</th><th>Tanggal</th><th>Barang</th><th>Gudang</th>
                <th>Asal</th><th class="text-end">Jumlah</th><th>Petugas</th><th>Status</th><th class="text-end">Aksi</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr><td colspan="9" class="text-center text-muted py-4">Belum ada transaksi barang masuk.</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td class="text-nowrap"><code><?= e($row['transaction_no']) ?></code></td>
                    <td class="text-nowrap"><?= e(format_tanggal($row['transaction_date'])) ?></td>
                    <td><div class="fw-semibold"><?= e($row['item_name']) ?></div><div class="small text-muted"><?= e($row['item_code']) ?></div></td>
                    <td><?= e($row['warehouse_name']) ?></td>
                    <td><?= e($row['source']) ?></td>
                    <td class="text-end text-nowrap fw-semibold">+<?= number_format((int) $row['quantity'], 0, ',', '.') ?> <?= e($row['unit_name']) ?></td>
                    <td><?= e($row['actor_name']) ?></td>
                    <td>
                        <?php if ($row['reversed_id']): ?>
                            <span class="badge text-bg-secondary">Dibatalkan</span>
                        <?php else: ?>
                            <span class="badge text-bg-success">Selesai</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end">
                        <a href="<?= e(url('modules/transaksi/barang-masuk-detail.php?id=' . (int) $row['id'])) ?>" class="btn btn-sm btn-outline-primary" title="Bukti penerimaan">
                            <i class="bi bi-receipt"></i>
                        </a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php md_render_pagination($page, $totalPages, $total, $pageUrl); ?>
</div>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
