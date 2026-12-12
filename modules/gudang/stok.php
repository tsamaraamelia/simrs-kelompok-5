<?php
/**
 * MODUL : Manajemen Stok per Gudang
 * PEMILIK: Anggota 2
 *
 * Menampilkan stok per gudang, batas min/maks, indikator stok menipis,
 * lokasi penyimpanan (rak/lemari), dan tautan ke riwayat transaksi stok.
 *
 * ATURAN INTEGRASI:
 *   Kolom stock.quantity TIDAK pernah diubah secara manual di sini;
 *   hanya modul Transaksi (Anggota 3) yang mengubah jumlah stok.
 *   Di sini Petugas Gudang hanya mengatur informasi lokasi penyimpanan (storage_location).
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_GUDANG, ROLE_MANAJEMEN]);
require_once __DIR__ . '/../master-data/_helpers.php';

$canEdit = has_role(ROLE_PETUGAS_GUDANG);

// ---- Proses simpan/ubah lokasi penyimpanan (TIDAK mengubah quantity!) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canEdit) {
        flash('danger', 'Role Anda hanya memiliki akses lihat pada halaman Stok.');
        redirect('modules/gudang/stok.php');
    }
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'update_location') {
        $stockId  = (int) ($_POST['stock_id'] ?? 0);
        $location = trim((string) ($_POST['storage_location'] ?? ''));

        $stmt = $pdo->prepare(
            'SELECT s.id, i.item_code, i.name AS item_name, w.name AS warehouse_name
             FROM stock s
             JOIN items i ON i.id = s.item_id
             JOIN warehouses w ON w.id = s.warehouse_id
             WHERE s.id = ?'
        );
        $stmt->execute([$stockId]);
        $row = $stmt->fetch();

        if (!$row) {
            flash('danger', 'Data stok tidak ditemukan.');
            redirect('modules/gudang/stok.php');
        }
        if (mb_strlen($location) > 100) {
            flash('danger', 'Lokasi penyimpanan maksimal 100 karakter.');
            redirect('modules/gudang/stok.php');
        }

        $pdo->prepare('UPDATE stock SET storage_location = ? WHERE id = ?')
            ->execute([$location !== '' ? $location : null, $stockId]);

        log_activity(
            'update',
            'gudang',
            'Mengatur lokasi penyimpanan ' . $row['item_code'] . ' di ' . $row['warehouse_name'] . ' menjadi: ' . ($location !== '' ? $location : '-'),
            'stock',
            $stockId
        );
        flash('success', 'Lokasi penyimpanan untuk ' . $row['item_code'] . ' berhasil diperbarui.');
        redirect('modules/gudang/stok.php');
    }

    if ($action === 'assign_location') {
        $itemId      = (int) ($_POST['item_id'] ?? 0);
        $warehouseId = (int) ($_POST['warehouse_id'] ?? 0);
        $location    = trim((string) ($_POST['storage_location'] ?? ''));

        if ($itemId <= 0 || $warehouseId <= 0 || $location === '' || mb_strlen($location) > 100) {
            flash('danger', 'Pilih barang, gudang, dan isi lokasi penyimpanan (maks. 100 karakter).');
            redirect('modules/gudang/stok.php');
        }

        $itemStmt = $pdo->prepare('SELECT id, item_code, name FROM items WHERE id = ?');
        $itemStmt->execute([$itemId]);
        $itemRow = $itemStmt->fetch();

        $whStmt = $pdo->prepare('SELECT id, warehouse_code, name FROM warehouses WHERE id = ?');
        $whStmt->execute([$warehouseId]);
        $whRow = $whStmt->fetch();

        if (!$itemRow || !$whRow) {
            flash('danger', 'Barang atau gudang tidak valid.');
            redirect('modules/gudang/stok.php');
        }

        // Jika sudah ada baris stok, hanya perbarui storage_location (quantity tetap tidak berubah).
        // Jika belum ada, buat baris lokasi awal dengan quantity = 0.
        $checkStmt = $pdo->prepare('SELECT id FROM stock WHERE item_id = ? AND warehouse_id = ?');
        $checkStmt->execute([$itemId, $warehouseId]);
        $existingId = (int) $checkStmt->fetchColumn();

        if ($existingId > 0) {
            $pdo->prepare('UPDATE stock SET storage_location = ? WHERE id = ?')->execute([$location, $existingId]);
            $refId = $existingId;
        } else {
            $pdo->prepare('INSERT INTO stock (item_id, warehouse_id, quantity, storage_location) VALUES (?, ?, 0, ?)')
                ->execute([$itemId, $warehouseId, $location]);
            $refId = (int) $pdo->lastInsertId();
        }

        log_activity(
            'update',
            'gudang',
            'Menetapkan lokasi penyimpanan ' . $itemRow['item_code'] . ' di ' . $whRow['name'] . ': ' . $location,
            'stock',
            $refId
        );
        flash('success', 'Lokasi penyimpanan ' . $itemRow['item_code'] . ' di ' . $whRow['name'] . ' berhasil disimpan.');
        redirect('modules/gudang/stok.php');
    }

    redirect('modules/gudang/stok.php');
}

// ---- Ringkasan statistik stok ----
$summary = $pdo->query(
    'SELECT COUNT(*) AS total_rows,
            COALESCE(SUM(s.quantity), 0) AS total_units,
            SUM(CASE WHEN s.quantity <= 0 THEN 1 ELSE 0 END) AS count_empty,
            SUM(CASE WHEN s.quantity > 0 AND i.min_stock > 0 AND s.quantity <= i.min_stock THEN 1 ELSE 0 END) AS count_low,
            SUM(CASE WHEN i.max_stock > 0 AND s.quantity > i.max_stock THEN 1 ELSE 0 END) AS count_over
     FROM stock s
     JOIN items i ON i.id = s.item_id'
)->fetch();

// ---- Filter & Pencarian ----
$q           = trim((string) ($_GET['q'] ?? ''));
$warehouseId = (int) ($_GET['warehouse_id'] ?? 0);
$categoryId  = (int) ($_GET['category_id'] ?? 0);
$stockState  = (string) ($_GET['state'] ?? '');
$page        = max(1, (int) ($_GET['page'] ?? 1));
$perPage     = 10;

$where  = [];
$params = [];

if ($q !== '') {
    $where[] = '(i.item_code LIKE ? OR i.name LIKE ? OR w.name LIKE ? OR s.storage_location LIKE ?)';
    $like    = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($warehouseId > 0) {
    $where[]  = 's.warehouse_id = ?';
    $params[] = $warehouseId;
}
if ($categoryId > 0) {
    $where[]  = 'i.category_id = ?';
    $params[] = $categoryId;
}
if ($stockState === 'habis') {
    $where[] = 's.quantity <= 0';
} elseif ($stockState === 'menipis') {
    $where[] = '(s.quantity <= 0 OR (i.min_stock > 0 AND s.quantity <= i.min_stock))';
} elseif ($stockState === 'aman') {
    $where[] = '(s.quantity > 0 AND (i.min_stock = 0 OR s.quantity > i.min_stock) AND (i.max_stock = 0 OR s.quantity <= i.max_stock))';
} elseif ($stockState === 'berlebih') {
    $where[] = '(i.max_stock > 0 AND s.quantity > i.max_stock)';
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$countStmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM stock s
     JOIN items i ON i.id = s.item_id
     JOIN warehouses w ON w.id = s.warehouse_id
     {$whereSql}"
);
$countStmt->execute($params);
$total      = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT s.id, s.item_id, s.warehouse_id, s.quantity, s.storage_location, s.updated_at,
            i.item_code, i.name AS item_name, i.min_stock, i.max_stock, i.is_active AS item_active,
            c.name AS category_name,
            u.name AS unit_name,
            w.warehouse_code, w.name AS warehouse_name
     FROM stock s
     JOIN items i ON i.id = s.item_id
     JOIN categories c ON c.id = i.category_id
     JOIN units_of_measure u ON u.id = i.unit_id
     JOIN warehouses w ON w.id = s.warehouse_id
     {$whereSql}
     ORDER BY (s.quantity <= 0) DESC,
              (i.min_stock > 0 AND s.quantity <= i.min_stock) DESC,
              w.warehouse_code ASC,
              i.item_code ASC
     LIMIT {$perPage} OFFSET {$offset}"
);
$stmt->execute($params);
$stocks = $stmt->fetchAll();

$warehouses = md_get_warehouses();
$categories = md_get_categories();
$allItems   = $canEdit ? md_get_items(true) : [];
$activeWh   = $canEdit ? md_get_warehouses(true) : [];

$pageUrl = static function (int $p) use ($q, $warehouseId, $categoryId, $stockState): string {
    return url('modules/gudang/stok.php?' . http_build_query(array_filter([
        'q'            => $q !== '' ? $q : null,
        'warehouse_id' => $warehouseId ?: null,
        'category_id'  => $categoryId ?: null,
        'state'        => $stockState !== '' ? $stockState : null,
        'page'         => $p,
    ])));
};

$lowTotal = (int) ($summary['count_empty'] ?? 0) + (int) ($summary['count_low'] ?? 0);

$pageTitle = 'Manajemen Stok per Gudang';
require __DIR__ . '/../../layouts/header.php';
?>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon"><i class="bi bi-boxes"></i></div>
                <div>
                    <div class="stat-value"><?= number_format((int) ($summary['total_rows'] ?? 0), 0, ',', '.') ?></div>
                    <div class="stat-label">Posisi Stok Barang</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon"><i class="bi bi-stack"></i></div>
                <div>
                    <div class="stat-value"><?= number_format((int) ($summary['total_units'] ?? 0), 0, ',', '.') ?></div>
                    <div class="stat-label">Total Jumlah Stok</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <a href="<?= e(url('modules/gudang/stok.php?state=menipis')) ?>" class="text-decoration-none text-reset">
            <div class="card stat-card h-100 <?= $lowTotal > 0 ? 'border-warning' : '' ?>">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="stat-icon" style="background:var(--bs-warning-bg-subtle);color:#b8860b;"><i class="bi bi-exclamation-triangle"></i></div>
                    <div>
                        <div class="stat-value"><?= number_format($lowTotal, 0, ',', '.') ?></div>
                        <div class="stat-label">Stok Menipis / Habis</div>
                    </div>
                </div>
            </div>
        </a>
    </div>
    <div class="col-sm-6 col-xl-3">
        <a href="<?= e(url('modules/gudang/stok.php?state=berlebih')) ?>" class="text-decoration-none text-reset">
            <div class="card stat-card h-100">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="stat-icon" style="background:var(--bs-info-bg-subtle);color:var(--bs-info-text-emphasis);"><i class="bi bi-arrow-up-circle"></i></div>
                    <div>
                        <div class="stat-value"><?= number_format((int) ($summary['count_over'] ?? 0), 0, ',', '.') ?></div>
                        <div class="stat-label">Melebihi Stok Maksimum</div>
                    </div>
                </div>
            </div>
        </a>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex flex-wrap align-items-center gap-2">
        <span>Stok Barang per Gudang <span class="badge text-bg-light ms-1"><?= number_format($total, 0, ',', '.') ?></span></span>
        <div class="ms-auto d-flex gap-2">
            <a href="<?= e(url('modules/gudang/riwayat-stok.php')) ?>" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-clock-history me-1"></i>Riwayat Stok
            </a>
            <?php if ($canEdit): ?>
                <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#assignLocationModal">
                    <i class="bi bi-geo-alt me-1"></i>Tetapkan Lokasi Rak
                </button>
            <?php endif; ?>
        </div>
    </div>

    <div class="card-body border-bottom">
        <form method="get" class="row g-2">
            <div class="col-md-4">
                <input type="search" name="q" value="<?= e($q) ?>" class="form-control" placeholder="Cari kode, nama barang, gudang, atau rak">
            </div>
            <div class="col-md-2">
                <select name="warehouse_id" class="form-select">
                    <option value="">Semua gudang</option>
                    <?php foreach ($warehouses as $w): ?>
                        <option value="<?= (int) $w['id'] ?>" <?= $warehouseId === (int) $w['id'] ? 'selected' : '' ?>>
                            <?= e($w['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <select name="category_id" class="form-select">
                    <option value="">Semua kategori</option>
                    <?php foreach ($categories as $c): ?>
                        <option value="<?= (int) $c['id'] ?>" <?= $categoryId === (int) $c['id'] ? 'selected' : '' ?>>
                            <?= e($c['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <select name="state" class="form-select">
                    <option value="">Semua indikator</option>
                    <option value="menipis" <?= $stockState === 'menipis' ? 'selected' : '' ?>>Menipis &amp; Habis</option>
                    <option value="habis" <?= $stockState === 'habis' ? 'selected' : '' ?>>Habis (0)</option>
                    <option value="aman" <?= $stockState === 'aman' ? 'selected' : '' ?>>Aman</option>
                    <option value="berlebih" <?= $stockState === 'berlebih' ? 'selected' : '' ?>>Melebihi Maks</option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button class="btn btn-outline-primary flex-fill" type="submit"><i class="bi bi-search"></i> Filter</button>
                <?php if ($q !== '' || $warehouseId || $categoryId || $stockState !== ''): ?>
                    <a href="<?= e(url('modules/gudang/stok.php')) ?>" class="btn btn-outline-secondary" title="Reset"><i class="bi bi-x-lg"></i></a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
            <tr>
                <th>Barang</th>
                <th>Gudang</th>
                <th>Lokasi Penyimpanan</th>
                <th class="text-end">Jumlah Stok</th>
                <th class="text-center">Min / Maks</th>
                <th>Indikator</th>
                <th>Update Terakhir</th>
                <th class="text-end">Aksi</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$stocks): ?>
                <tr><td colspan="8" class="text-center text-muted py-4">Tidak ada data stok yang cocok.</td></tr>
            <?php endif; ?>
            <?php foreach ($stocks as $st):
                $ind = md_stock_status((int) $st['quantity'], (int) $st['min_stock'], (int) $st['max_stock']);
                $rowClass = $ind['code'] === 'habis' ? 'table-danger' : ($ind['code'] === 'menipis' ? 'table-warning' : '');
            ?>
                <tr class="<?= e($rowClass) ?>">
                    <td>
                        <div class="fw-semibold">
                            <code><?= e($st['item_code']) ?></code> &middot; <?= e($st['item_name']) ?>
                        </div>
                        <div class="small text-muted"><?= e($st['category_name']) ?></div>
                    </td>
                    <td>
                        <div class="fw-semibold"><?= e($st['warehouse_name']) ?></div>
                        <div class="small text-muted"><?= e($st['warehouse_code']) ?></div>
                    </td>
                    <td>
                        <?php if ($st['storage_location']): ?>
                            <span class="badge text-bg-light border text-dark">
                                <i class="bi bi-geo-alt me-1 text-primary"></i><?= e($st['storage_location']) ?>
                            </span>
                        <?php else: ?>
                            <span class="text-muted small">Belum diatur</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap fw-bold">
                        <?= number_format((int) $st['quantity'], 0, ',', '.') ?>
                        <span class="fw-normal text-muted small"><?= e($st['unit_name']) ?></span>
                    </td>
                    <td class="text-center text-nowrap small">
                        <?= (int) $st['min_stock'] ?> / <?= (int) $st['max_stock'] ?>
                    </td>
                    <td>
                        <span class="badge <?= e($ind['badge']) ?>"><?= e($ind['label']) ?></span>
                    </td>
                    <td class="text-nowrap small text-muted"><?= e(format_tanggal($st['updated_at'], true)) ?></td>
                    <td class="text-end text-nowrap">
                        <?php if ($canEdit): ?>
                            <button type="button" class="btn btn-sm btn-outline-primary"
                                    data-bs-toggle="modal" data-bs-target="#locModal<?= (int) $st['id'] ?>" title="Ubah Lokasi Rak">
                                <i class="bi bi-geo-alt"></i>
                            </button>
                        <?php endif; ?>
                        <a href="<?= e(url('modules/gudang/riwayat-stok.php?item_id=' . (int) $st['item_id'] . '&warehouse_id=' . (int) $st['warehouse_id'])) ?>"
                           class="btn btn-sm btn-outline-secondary" title="Riwayat Transaksi Stok">
                            <i class="bi bi-clock-history"></i>
                        </a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php md_render_pagination($page, $totalPages, $total, $pageUrl); ?>
</div>

<?php if ($canEdit): ?>
    <?php foreach ($stocks as $st): ?>
    <div class="modal fade" id="locModal<?= (int) $st['id'] ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="post" class="modal-content">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_location">
                <input type="hidden" name="stock_id" value="<?= (int) $st['id'] ?>">
                <div class="modal-header">
                    <h5 class="modal-title">Lokasi Penyimpanan</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="small text-muted mb-3">
                        <strong><?= e($st['item_code'] . ' - ' . $st['item_name']) ?></strong><br>
                        Gudang: <?= e($st['warehouse_name']) ?> &middot; Stok saat ini: <strong><?= number_format((int) $st['quantity'], 0, ',', '.') ?> <?= e($st['unit_name']) ?></strong>
                    </div>
                    <label class="form-label" for="locInput<?= (int) $st['id'] ?>">Lokasi Rak / Lemari</label>
                    <input type="text" id="locInput<?= (int) $st['id'] ?>" name="storage_location" maxlength="100"
                           class="form-control" value="<?= e($st['storage_location'] ?? '') ?>" placeholder="Mis. Rak A-01, Lemari Pendingin B-2">
                    <div class="form-text">Hanya mengubah lokasi penyimpanan. Jumlah stok hanya berubah melalui modul Transaksi.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-save me-1"></i>Simpan</button>
                </div>
            </form>
        </div>
    </div>
    <?php endforeach; ?>

    <div class="modal fade" id="assignLocationModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="post" class="modal-content">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="assign_location">
                <div class="modal-header">
                    <h5 class="modal-title">Tetapkan Lokasi Penyimpanan Barang</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-info py-2 small">
                        Penetapan lokasi hanya mencatat posisi rak penyimpanan (stok awal 0 jika belum pernah ada transaksi).
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="assign_item_id">Barang <span class="text-danger">*</span></label>
                        <select id="assign_item_id" name="item_id" class="form-select" required>
                            <option value="">Pilih barang</option>
                            <?php foreach ($allItems as $it): ?>
                                <option value="<?= (int) $it['id'] ?>"><?= e($it['item_code'] . ' - ' . $it['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="assign_warehouse_id">Gudang <span class="text-danger">*</span></label>
                        <select id="assign_warehouse_id" name="warehouse_id" class="form-select" required>
                            <option value="">Pilih gudang</option>
                            <?php foreach ($activeWh as $aw): ?>
                                <option value="<?= (int) $aw['id'] ?>"><?= e($aw['warehouse_code'] . ' - ' . $aw['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-0">
                        <label class="form-label" for="assign_location">Lokasi Rak / Lemari <span class="text-danger">*</span></label>
                        <input type="text" id="assign_location" name="storage_location" maxlength="100" class="form-control" placeholder="Mis. Rak A-06" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-save me-1"></i>Simpan</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../../layouts/footer.php'; ?>
