<?php
/**
 * MODUL : Master Barang – daftar, pencarian, filter, pagination, aksi status/hapus
 * PEMILIK: Anggota 2
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_GUDANG]);
require_once __DIR__ . '/_helpers.php';

// ---- Proses aksi POST (toggle status / hapus) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = (string) ($_POST['action'] ?? '');
    $id     = (int) ($_POST['id'] ?? 0);

    $stmt = $pdo->prepare('SELECT id, item_code, name, is_active FROM items WHERE id = ?');
    $stmt->execute([$id]);
    $item = $stmt->fetch();

    if (!$item) {
        flash('danger', 'Data barang tidak ditemukan.');
        redirect('modules/master-data/barang.php');
    }

    if ($action === 'toggle') {
        $newStatus = $item['is_active'] ? 0 : 1;
        $pdo->prepare('UPDATE items SET is_active = ? WHERE id = ?')->execute([$newStatus, $id]);
        log_activity(
            'update',
            'master-data',
            ($newStatus ? 'Mengaktifkan' : 'Menonaktifkan') . ' barang ' . $item['item_code'] . ' - ' . $item['name'],
            'items',
            $id
        );
        flash('success', 'Status barang ' . $item['item_code'] . ' berhasil diubah menjadi ' . ($newStatus ? 'Aktif.' : 'Nonaktif.'));
        redirect('modules/master-data/barang.php');
    }

    if ($action === 'delete') {
        try {
            $pdo->prepare('DELETE FROM items WHERE id = ?')->execute([$id]);
            log_activity('delete', 'master-data', 'Menghapus barang ' . $item['item_code'] . ' - ' . $item['name'], 'items', $id);
            flash('success', 'Barang ' . $item['item_code'] . ' (' . $item['name'] . ') berhasil dihapus.');
        } catch (PDOException $e) {
            if (md_is_fk_error($e)) {
                flash('warning', 'Barang ' . $item['item_code'] . ' sudah tercatat pada stok atau transaksi sehingga tidak bisa dihapus. Nonaktifkan status barang saja.');
            } else {
                throw $e;
            }
        }
        redirect('modules/master-data/barang.php');
    }

    redirect('modules/master-data/barang.php');
}

// ---- Filter & Pencarian ----
$q          = trim((string) ($_GET['q'] ?? ''));
$categoryId = (int) ($_GET['category_id'] ?? 0);
$itemType   = (string) ($_GET['item_type'] ?? '');
$status     = (string) ($_GET['status'] ?? '');
$page       = max(1, (int) ($_GET['page'] ?? 1));
$perPage    = 10;

$where  = [];
$params = [];

if ($q !== '') {
    $where[] = '(i.item_code LIKE ? OR i.name LIKE ? OR i.brand LIKE ? OR i.specification LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($categoryId > 0) {
    $where[]  = 'i.category_id = ?';
    $params[] = $categoryId;
}
if ($itemType !== '' && array_key_exists($itemType, md_item_types())) {
    $where[]  = 'i.item_type = ?';
    $params[] = $itemType;
}
if ($status === 'aktif' || $status === 'nonaktif') {
    $where[]  = 'i.is_active = ?';
    $params[] = $status === 'aktif' ? 1 : 0;
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM items i {$whereSql}");
$countStmt->execute($params);
$total      = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT i.*,
            c.name AS category_name,
            u.name AS unit_name,
            COALESCE(st.total_qty, 0) AS total_stock
     FROM items i
     JOIN categories c ON c.id = i.category_id
     JOIN units_of_measure u ON u.id = i.unit_id
     LEFT JOIN (
         SELECT item_id, SUM(quantity) AS total_qty
         FROM stock
         GROUP BY item_id
     ) st ON st.item_id = i.id
     {$whereSql}
     ORDER BY i.item_code ASC
     LIMIT {$perPage} OFFSET {$offset}"
);
$stmt->execute($params);
$items = $stmt->fetchAll();

$categories = md_get_categories();
$itemTypes  = md_item_types();

$pageUrl = static function (int $p) use ($q, $categoryId, $itemType, $status): string {
    return url('modules/master-data/barang.php?' . http_build_query(array_filter([
        'q'           => $q !== '' ? $q : null,
        'category_id' => $categoryId ?: null,
        'item_type'   => $itemType !== '' ? $itemType : null,
        'status'      => $status !== '' ? $status : null,
        'page'        => $p,
    ])));
};

$pageTitle = 'Master Barang';
require __DIR__ . '/../../layouts/header.php';
?>

<div class="card">
    <div class="card-header d-flex flex-wrap align-items-center gap-2">
        <span>Daftar Master Barang <span class="badge text-bg-light ms-1"><?= number_format($total, 0, ',', '.') ?></span></span>
        <a href="<?= e(url('modules/master-data/barang-form.php')) ?>" class="btn btn-primary btn-sm ms-auto">
            <i class="bi bi-plus-lg me-1"></i>Tambah Barang
        </a>
    </div>

    <div class="card-body border-bottom">
        <form method="get" class="row g-2">
            <div class="col-md-4">
                <input type="search" name="q" value="<?= e($q) ?>" class="form-control" placeholder="Cari kode, nama, merek, atau spesifikasi">
            </div>
            <div class="col-md-3">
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
                <select name="item_type" class="form-select">
                    <option value="">Semua jenis</option>
                    <?php foreach ($itemTypes as $k => $label): ?>
                        <option value="<?= e($k) ?>" <?= $itemType === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-1">
                <select name="status" class="form-select">
                    <option value="">Status</option>
                    <option value="aktif" <?= $status === 'aktif' ? 'selected' : '' ?>>Aktif</option>
                    <option value="nonaktif" <?= $status === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button class="btn btn-outline-primary flex-fill" type="submit"><i class="bi bi-search"></i> Cari</button>
                <?php if ($q !== '' || $categoryId || $itemType !== '' || $status !== ''): ?>
                    <a href="<?= e(url('modules/master-data/barang.php')) ?>" class="btn btn-outline-secondary" title="Reset filter"><i class="bi bi-x-lg"></i></a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
            <tr>
                <th>Kode</th>
                <th>Nama Barang &amp; Merek</th>
                <th>Kategori &amp; Jenis</th>
                <th class="text-end">Harga Satuan</th>
                <th class="text-center">Stok (Min / Maks)</th>
                <th>Kedaluwarsa</th>
                <th>Status</th>
                <th class="text-end">Aksi</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$items): ?>
                <tr><td colspan="8" class="text-center text-muted py-4">Tidak ada data barang yang cocok.</td></tr>
            <?php endif; ?>
            <?php
            $today = date('Y-m-d');
            $soon  = date('Y-m-d', strtotime('+90 days'));
            foreach ($items as $it):
                $stInfo = md_stock_status((int) $it['total_stock'], (int) $it['min_stock'], (int) $it['max_stock']);
                $expBadge = '';
                if ((int) $it['has_expiry'] === 1 && !empty($it['expiry_date'])) {
                    if ($it['expiry_date'] < $today) {
                        $expBadge = '<span class="badge text-bg-danger ms-1">Kedaluwarsa</span>';
                    } elseif ($it['expiry_date'] <= $soon) {
                        $expBadge = '<span class="badge text-bg-warning ms-1">Segera ED</span>';
                    }
                }
            ?>
                <tr>
                    <td class="text-nowrap fw-semibold"><code><?= e($it['item_code']) ?></code></td>
                    <td>
                        <div class="fw-semibold"><?= e($it['name']) ?></div>
                        <div class="small text-muted">
                            <?= $it['brand'] ? e($it['brand']) : 'Tanpa merek' ?>
                            &middot; Satuan: <?= e($it['unit_name']) ?>
                        </div>
                    </td>
                    <td>
                        <div><?= e($it['category_name']) ?></div>
                        <span class="badge text-bg-light border text-dark"><?= e(md_item_type_label($it['item_type'])) ?></span>
                    </td>
                    <td class="text-end text-nowrap"><?= e(format_rupiah($it['unit_price'])) ?></td>
                    <td class="text-center text-nowrap">
                        <a href="<?= e(url('modules/gudang/stok.php?q=' . urlencode($it['item_code']))) ?>"
                           class="badge <?= e($stInfo['badge']) ?> text-decoration-none" title="Lihat rincian stok per gudang">
                            <?= number_format((int) $it['total_stock'], 0, ',', '.') ?> <?= e($it['unit_name']) ?>
                        </a>
                        <div class="small text-muted mt-1">
                            Min <?= (int) $it['min_stock'] ?> / Maks <?= (int) $it['max_stock'] ?>
                        </div>
                    </td>
                    <td class="text-nowrap">
                        <?php if ((int) $it['has_expiry'] === 1 && !empty($it['expiry_date'])): ?>
                            <?= e(format_tanggal($it['expiry_date'])) ?><?= $expBadge ?>
                        <?php else: ?>
                            <span class="text-muted">Tidak relevan</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($it['is_active']): ?>
                            <span class="badge text-bg-success">Aktif</span>
                        <?php else: ?>
                            <span class="badge text-bg-secondary">Nonaktif</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <button type="button" class="btn btn-sm btn-outline-secondary"
                                data-bs-toggle="modal" data-bs-target="#detailModal<?= (int) $it['id'] ?>" title="Detail">
                            <i class="bi bi-eye"></i>
                        </button>
                        <a href="<?= e(url('modules/master-data/barang-form.php?id=' . (int) $it['id'])) ?>"
                           class="btn btn-sm btn-outline-primary" title="Edit">
                            <i class="bi bi-pencil"></i>
                        </a>
                        <form method="post" class="d-inline"
                              data-confirm-title="<?= $it['is_active'] ? 'Nonaktifkan barang?' : 'Aktifkan barang?' ?>"
                              data-confirm="Barang <?= e($it['item_code'] . ' - ' . $it['name']) ?> akan <?= $it['is_active'] ? 'dinonaktifkan.' : 'diaktifkan kembali.' ?>"
                              data-confirm-ok="<?= $it['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?>"
                              data-confirm-variant="<?= $it['is_active'] ? 'warning' : 'success' ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int) $it['id'] ?>">
                            <button type="submit" name="action" value="toggle"
                                    class="btn btn-sm <?= $it['is_active'] ? 'btn-outline-warning' : 'btn-outline-success' ?>"
                                    title="<?= $it['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?>">
                                <i class="bi <?= $it['is_active'] ? 'bi-pause-circle' : 'bi-check-circle' ?>"></i>
                            </button>
                        </form>
                        <form method="post" class="d-inline"
                              data-confirm-title="Hapus barang?"
                              data-confirm="Barang <?= e($it['item_code'] . ' - ' . $it['name']) ?> akan dihapus permanen. Barang yang sudah tercatat di stok/transaksi tidak bisa dihapus."
                              data-confirm-ok="Hapus"
                              data-confirm-variant="danger">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int) $it['id'] ?>">
                            <button type="submit" name="action" value="delete" class="btn btn-sm btn-outline-danger" title="Hapus">
                                <i class="bi bi-trash"></i>
                            </button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php md_render_pagination($page, $totalPages, $total, $pageUrl); ?>
</div>

<?php foreach ($items as $it): ?>
<div class="modal fade" id="detailModal<?= (int) $it['id'] ?>" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><?= e($it['item_code']) ?> &mdash; <?= e($it['name']) ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <dl class="row mb-0 small">
                    <dt class="col-sm-4 text-muted">Kategori</dt>
                    <dd class="col-sm-8"><?= e($it['category_name']) ?></dd>
                    <dt class="col-sm-4 text-muted">Jenis Barang</dt>
                    <dd class="col-sm-8"><?= e(md_item_type_label($it['item_type'])) ?></dd>
                    <dt class="col-sm-4 text-muted">Satuan</dt>
                    <dd class="col-sm-8"><?= e($it['unit_name']) ?></dd>
                    <dt class="col-sm-4 text-muted">Merek</dt>
                    <dd class="col-sm-8"><?= e($it['brand'] ?: '-') ?></dd>
                    <dt class="col-sm-4 text-muted">Harga Satuan</dt>
                    <dd class="col-sm-8"><?= e(format_rupiah($it['unit_price'])) ?></dd>
                    <dt class="col-sm-4 text-muted">Stok Total</dt>
                    <dd class="col-sm-8"><?= number_format((int) $it['total_stock'], 0, ',', '.') ?> <?= e($it['unit_name']) ?> (Min: <?= (int) $it['min_stock'] ?>, Maks: <?= (int) $it['max_stock'] ?>)</dd>
                    <dt class="col-sm-4 text-muted">Kedaluwarsa</dt>
                    <dd class="col-sm-8"><?= ((int) $it['has_expiry'] === 1 && $it['expiry_date']) ? e(format_tanggal($it['expiry_date'])) : 'Tidak relevan' ?></dd>
                    <dt class="col-sm-4 text-muted">Status</dt>
                    <dd class="col-sm-8"><?= $it['is_active'] ? 'Aktif' : 'Nonaktif' ?></dd>
                    <dt class="col-sm-4 text-muted">Spesifikasi</dt>
                    <dd class="col-sm-8 mb-0"><?= nl2br(e($it['specification'] ?: '-')) ?></dd>
                </dl>
            </div>
            <div class="modal-footer">
                <a href="<?= e(url('modules/gudang/stok.php?q=' . urlencode($it['item_code']))) ?>" class="btn btn-sm btn-outline-primary">
                    <i class="bi bi-boxes me-1"></i>Lihat Stok Gudang
                </a>
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>
<?php endforeach; ?>

<?php require __DIR__ . '/../../layouts/footer.php'; ?>
