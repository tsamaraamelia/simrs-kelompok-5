<?php
/**
 * MODUL : Riwayat Stok (Integrasi Anggota 3 & Anggota 4)
 * PEMILIK: Anggota 2
 *
 * Menampilkan kartu/riwayat pergerakan stok yang dicatat oleh modul
 * Transaksi Logistik (Anggota 3: stock_transactions) dan penerimaan
 * pembelian (Anggota 4: purchase_receipts yang terintegrasi ke stock_transactions).
 *
 * Jika tabel stock_transactions belum diimport oleh Anggota 3, halaman tetap
 * tampil rapi dengan informasi status integrasi.
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_GUDANG, ROLE_MANAJEMEN]);
require_once __DIR__ . '/../master-data/_helpers.php';

$itemId      = (int) ($_GET['item_id'] ?? 0);
$warehouseId = (int) ($_GET['warehouse_id'] ?? 0);
$page        = max(1, (int) ($_GET['page'] ?? 1));
$perPage     = 15;

$allItems   = md_get_items();
$warehouses = md_get_warehouses();

// Info ringkas barang & gudang terpilih (jika difilter)
$selectedStock = null;
if ($itemId > 0) {
    $params = [$itemId];
    $whFilter = '';
    if ($warehouseId > 0) {
        $whFilter = 'AND s.warehouse_id = ?';
        $params[] = $warehouseId;
    }
    $stmt = $pdo->prepare(
        "SELECT i.item_code, i.name AS item_name, i.min_stock, i.max_stock, u.name AS unit_name,
                COALESCE(SUM(s.quantity), 0) AS total_qty,
                GROUP_CONCAT(CONCAT(w.name, IF(s.storage_location IS NOT NULL AND s.storage_location <> '', CONCAT(' (', s.storage_location, ')'), ''), ': ', s.quantity) SEPARATOR ' | ') AS breakdown
         FROM items i
         JOIN units_of_measure u ON u.id = i.unit_id
         LEFT JOIN stock s ON s.item_id = i.id {$whFilter}
         LEFT JOIN warehouses w ON w.id = s.warehouse_id
         WHERE i.id = ?
         GROUP BY i.id"
    );
    // Urutan parameter: $warehouseId dulu jika ada (di LEFT JOIN), lalu $itemId (di WHERE)
    $execParams = $warehouseId > 0 ? [$warehouseId, $itemId] : [$itemId];
    $stmt->execute($execParams);
    $selectedStock = $stmt->fetch() ?: null;
}

// Deteksi otomatis tabel stock_transactions milik Anggota 3
$hasTxTable  = (bool) $pdo->query("SHOW TABLES LIKE 'stock_transactions'")->fetchColumn();
$txRows      = [];
$total       = 0;
$totalPages  = 1;

if ($hasTxTable) {
    $cols = array_column($pdo->query('SHOW COLUMNS FROM stock_transactions')->fetchAll(), 'Field');

    $pick = static function (array $candidates) use ($cols): ?string {
        foreach ($candidates as $c) {
            if (in_array($c, $cols, true)) {
                return $c;
            }
        }
        return null;
    };

    $colNo   = $pick(['transaction_no', 'reference_no', 'code']);
    $colType = $pick(['transaction_type', 'type', 'jenis']);
    $colQty  = $pick(['quantity', 'qty', 'amount']);
    $colDate = $pick(['transaction_date', 'created_at', 'date']);
    $colItem = $pick(['item_id']);
    $colWh   = $pick(['warehouse_id']);
    $colUser = $pick(['created_by', 'user_id']);
    $colRefT = $pick(['ref_type']);
    $colRefI = $pick(['ref_id']);
    $colNote = $pick(['notes', 'description', 'keterangan']);

    if ($colItem && $colQty) {
        $where  = [];
        $params = [];
        if ($itemId > 0) {
            $where[]  = "t.{$colItem} = ?";
            $params[] = $itemId;
        }
        if ($warehouseId > 0 && $colWh) {
            $where[]  = "t.{$colWh} = ?";
            $params[] = $warehouseId;
        }
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM stock_transactions t {$whereSql}");
        $countStmt->execute($params);
        $total      = (int) $countStmt->fetchColumn();
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page       = min($page, $totalPages);
        $offset     = ($page - 1) * $perPage;

        $selectParts = [
            't.id',
            ($colNo ? "t.{$colNo}" : "CONCAT('TX-', t.id)") . ' AS tx_no',
            ($colType ? "t.{$colType}" : "'transaksi'") . ' AS tx_type',
            "t.{$colQty} AS tx_qty",
            ($colDate ? "t.{$colDate}" : 'NULL') . ' AS tx_date',
            ($colRefT ? "t.{$colRefT}" : 'NULL') . ' AS ref_type',
            ($colRefI ? "t.{$colRefI}" : 'NULL') . ' AS ref_id',
            ($colNote ? "t.{$colNote}" : 'NULL') . ' AS tx_note',
            'i.item_code',
            'i.name AS item_name',
            'u.name AS unit_name',
            ($colWh ? 'w.name' : 'NULL') . ' AS warehouse_name',
            ($colUser ? 'usr.name' : 'NULL') . ' AS actor_name',
        ];

        $joins = [
            "JOIN items i ON i.id = t.{$colItem}",
            'JOIN units_of_measure u ON u.id = i.unit_id',
        ];
        if ($colWh) {
            $joins[] = "LEFT JOIN warehouses w ON w.id = t.{$colWh}";
        }
        if ($colUser) {
            $joins[] = "LEFT JOIN users usr ON usr.id = t.{$colUser}";
        }

        $orderBy = $colDate ? "t.{$colDate} DESC, t.id DESC" : 't.id DESC';
        $sql = 'SELECT ' . implode(', ', $selectParts)
            . ' FROM stock_transactions t '
            . implode(' ', $joins)
            . " {$whereSql} ORDER BY {$orderBy} LIMIT {$perPage} OFFSET {$offset}";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $txRows = $stmt->fetchAll();
    }
}

$pageUrl = static function (int $p) use ($itemId, $warehouseId): string {
    return url('modules/gudang/riwayat-stok.php?' . http_build_query(array_filter([
        'item_id'      => $itemId ?: null,
        'warehouse_id' => $warehouseId ?: null,
        'page'         => $p,
    ])));
};

$pageTitle = 'Riwayat Stok';
require __DIR__ . '/../../layouts/header.php';
?>

<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb small mb-0">
        <li class="breadcrumb-item"><a href="<?= e(url('modules/gudang/stok.php')) ?>">Stok per Gudang</a></li>
        <li class="breadcrumb-item active">Riwayat Stok</li>
    </ol>
</nav>

<?php if ($selectedStock):
    $ind = md_stock_status((int) $selectedStock['total_qty'], (int) $selectedStock['min_stock'], (int) $selectedStock['max_stock']);
?>
<div class="card mb-3">
    <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div>
            <div class="small text-muted">Ringkasan Stok Barang</div>
            <h5 class="mb-1"><code><?= e($selectedStock['item_code']) ?></code> &mdash; <?= e($selectedStock['item_name']) ?></h5>
            <div class="small text-muted">
                <?= $selectedStock['breakdown'] ? e($selectedStock['breakdown']) : 'Belum tercatat di gudang mana pun.' ?>
            </div>
        </div>
        <div class="text-md-end">
            <div class="fs-4 fw-bold">
                <?= number_format((int) $selectedStock['total_qty'], 0, ',', '.') ?>
                <span class="fs-6 fw-normal text-muted"><?= e($selectedStock['unit_name']) ?></span>
            </div>
            <span class="badge <?= e($ind['badge']) ?>"><?= e($ind['label']) ?></span>
            <span class="small text-muted ms-1">(Min <?= (int) $selectedStock['min_stock'] ?> / Maks <?= (int) $selectedStock['max_stock'] ?>)</span>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header d-flex flex-wrap align-items-center gap-2">
        <span>Riwayat Transaksi Stok <span class="badge text-bg-light ms-1"><?= number_format($total, 0, ',', '.') ?></span></span>
        <a href="<?= e(url('modules/gudang/stok.php')) ?>" class="btn btn-outline-secondary btn-sm ms-auto">
            <i class="bi bi-arrow-left me-1"></i>Kembali ke Stok
        </a>
    </div>

    <div class="card-body border-bottom">
        <form method="get" class="row g-2">
            <div class="col-md-5">
                <select name="item_id" class="form-select">
                    <option value="">Semua barang</option>
                    <?php foreach ($allItems as $it): ?>
                        <option value="<?= (int) $it['id'] ?>" <?= $itemId === (int) $it['id'] ? 'selected' : '' ?>>
                            <?= e($it['item_code'] . ' - ' . $it['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <select name="warehouse_id" class="form-select">
                    <option value="">Semua gudang</option>
                    <?php foreach ($warehouses as $w): ?>
                        <option value="<?= (int) $w['id'] ?>" <?= $warehouseId === (int) $w['id'] ? 'selected' : '' ?>>
                            <?= e($w['warehouse_code'] . ' - ' . $w['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button class="btn btn-outline-primary flex-fill" type="submit"><i class="bi bi-funnel me-1"></i>Tampilkan</button>
                <?php if ($itemId || $warehouseId): ?>
                    <a href="<?= e(url('modules/gudang/riwayat-stok.php')) ?>" class="btn btn-outline-secondary" title="Reset"><i class="bi bi-x-lg"></i></a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <?php if (!$hasTxTable): ?>
        <div class="card-body text-center py-5">
            <i class="bi bi-arrow-left-right display-5 text-secondary"></i>
            <h6 class="mt-3 mb-1">Menunggu Integrasi Tabel Transaksi (Anggota 3 &amp; 4)</h6>
            <p class="text-muted small mb-0 mx-auto" style="max-width: 520px">
                Riwayat barang masuk, barang keluar, mutasi, stok opname, dan penerimaan pembelian akan tampil otomatis
                di halaman ini setelah file <code>03_transaksi_anggota3.sql</code> (tabel <code>stock_transactions</code>)
                dan <code>04_pengadaan_anggota4.sql</code> diimport ke database <code>simrs_inventaris</code>.
            </p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>No. Transaksi</th>
                    <th>Barang</th>
                    <th>Gudang</th>
                    <th>Jenis / Sumber</th>
                    <th class="text-end">Jumlah</th>
                    <th>Petugas</th>
                    <th>Keterangan</th>
                </tr>
                </thead>
                <tbody>
                <?php if (!$txRows): ?>
                    <tr><td colspan="8" class="text-center text-muted py-4">Belum ada riwayat transaksi stok untuk filter ini.</td></tr>
                <?php endif; ?>
                <?php foreach ($txRows as $tx):
                    $typeRaw = strtolower((string) $tx['tx_type']);
                    $isIn    = in_array($typeRaw, ['in', 'masuk', 'barang_masuk', 'penerimaan', 'purchase_receipt', 'mutasi_masuk'], true);
                    $isOut   = in_array($typeRaw, ['out', 'keluar', 'barang_keluar', 'retur', 'mutasi_keluar'], true);
                    $badge   = $isIn ? 'text-bg-success' : ($isOut ? 'text-bg-danger' : 'text-bg-secondary');
                    $sign    = $isIn ? '+' : ($isOut ? '-' : '');
                ?>
                    <tr>
                        <td class="text-nowrap small"><?= e(format_tanggal($tx['tx_date'], true)) ?></td>
                        <td class="text-nowrap"><code><?= e($tx['tx_no']) ?></code></td>
                        <td>
                            <div class="fw-semibold"><?= e($tx['item_name']) ?></div>
                            <div class="small text-muted"><?= e($tx['item_code']) ?></div>
                        </td>
                        <td><?= e($tx['warehouse_name'] ?: '-') ?></td>
                        <td>
                            <span class="badge <?= e($badge) ?>"><?= e(strtoupper(str_replace('_', ' ', $typeRaw))) ?></span>
                            <?php if ($tx['ref_type']): ?>
                                <div class="small text-muted"><?= e($tx['ref_type'] . ($tx['ref_id'] ? ' #' . $tx['ref_id'] : '')) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="text-end text-nowrap fw-semibold">
                            <?= e($sign) . number_format((int) $tx['tx_qty'], 0, ',', '.') ?> <?= e($tx['unit_name']) ?>
                        </td>
                        <td class="small"><?= e($tx['actor_name'] ?: '-') ?></td>
                        <td class="small text-muted"><?= e($tx['tx_note'] ?: '-') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php md_render_pagination($page, $totalPages, $total, $pageUrl); ?>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../../layouts/footer.php'; ?>
