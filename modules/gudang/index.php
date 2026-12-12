<?php
/**
 * MODUL : Master Gudang – daftar, pencarian, filter, pagination, aksi
 * PEMILIK: Anggota 2
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_GUDANG, ROLE_MANAJEMEN]);
require_once __DIR__ . '/../master-data/_helpers.php';

$canEdit = has_role(ROLE_PETUGAS_GUDANG);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canEdit) {
        flash('danger', 'Role Anda hanya memiliki akses lihat pada Data Gudang.');
        redirect('modules/gudang/index.php');
    }
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $id     = (int) ($_POST['id'] ?? 0);

    $stmt = $pdo->prepare('SELECT id, warehouse_code, name, is_active FROM warehouses WHERE id = ?');
    $stmt->execute([$id]);
    $wh = $stmt->fetch();

    if (!$wh) {
        flash('danger', 'Data gudang tidak ditemukan.');
        redirect('modules/gudang/index.php');
    }

    if ($action === 'toggle') {
        $newStatus = $wh['is_active'] ? 0 : 1;
        $pdo->prepare('UPDATE warehouses SET is_active = ? WHERE id = ?')->execute([$newStatus, $id]);
        log_activity(
            'update',
            'gudang',
            ($newStatus ? 'Mengaktifkan' : 'Menonaktifkan') . ' gudang ' . $wh['warehouse_code'] . ' - ' . $wh['name'],
            'warehouses',
            $id
        );
        flash('success', 'Status gudang ' . $wh['warehouse_code'] . ' sekarang ' . ($newStatus ? 'Aktif.' : 'Nonaktif.'));
        redirect('modules/gudang/index.php');
    }

    if ($action === 'delete') {
        try {
            $pdo->prepare('DELETE FROM warehouses WHERE id = ?')->execute([$id]);
            log_activity('delete', 'gudang', 'Menghapus gudang ' . $wh['warehouse_code'] . ' - ' . $wh['name'], 'warehouses', $id);
            flash('success', 'Gudang ' . $wh['warehouse_code'] . ' (' . $wh['name'] . ') berhasil dihapus.');
        } catch (PDOException $e) {
            if (md_is_fk_error($e)) {
                flash('warning', 'Gudang ' . $wh['name'] . ' masih memiliki data stok atau transaksi sehingga tidak bisa dihapus. Nonaktifkan gudang ini saja.');
            } else {
                throw $e;
            }
        }
        redirect('modules/gudang/index.php');
    }

    redirect('modules/gudang/index.php');
}

$q       = trim((string) ($_GET['q'] ?? ''));
$status  = (string) ($_GET['status'] ?? '');
$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;

$where  = [];
$params = [];
if ($q !== '') {
    $where[] = '(w.warehouse_code LIKE ? OR w.name LIKE ? OR w.location LIKE ? OR w.person_in_charge LIKE ? OR w.description LIKE ?)';
    $like    = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
if ($status === 'aktif' || $status === 'nonaktif') {
    $where[]  = 'w.is_active = ?';
    $params[] = $status === 'aktif' ? 1 : 0;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM warehouses w {$whereSql}");
$countStmt->execute($params);
$total      = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT w.*,
            COUNT(s.id) AS item_types,
            COALESCE(SUM(s.quantity), 0) AS total_qty
     FROM warehouses w
     LEFT JOIN stock s ON s.warehouse_id = w.id
     {$whereSql}
     GROUP BY w.id
     ORDER BY w.warehouse_code ASC
     LIMIT {$perPage} OFFSET {$offset}"
);
$stmt->execute($params);
$warehouses = $stmt->fetchAll();

$pageUrl = static function (int $p) use ($q, $status): string {
    return url('modules/gudang/index.php?' . http_build_query(array_filter([
        'q'      => $q !== '' ? $q : null,
        'status' => $status !== '' ? $status : null,
        'page'   => $p,
    ])));
};

$pageTitle = 'Master Gudang';
require __DIR__ . '/../../layouts/header.php';
?>

<div class="card">
    <div class="card-header d-flex flex-wrap align-items-center gap-2">
        <span>Daftar Gudang <span class="badge text-bg-light ms-1"><?= number_format($total, 0, ',', '.') ?></span></span>
        <?php if ($canEdit): ?>
            <a href="<?= e(url('modules/gudang/form.php')) ?>" class="btn btn-primary btn-sm ms-auto">
                <i class="bi bi-plus-lg me-1"></i>Tambah Gudang
            </a>
        <?php endif; ?>
    </div>

    <div class="card-body border-bottom">
        <form method="get" class="row g-2">
            <div class="col-md-7">
                <input type="search" name="q" value="<?= e($q) ?>" class="form-control" placeholder="Cari kode, nama gudang, lokasi, penanggung jawab, atau keterangan">
            </div>
            <div class="col-md-3">
                <select name="status" class="form-select">
                    <option value="">Semua status</option>
                    <option value="aktif" <?= $status === 'aktif' ? 'selected' : '' ?>>Aktif</option>
                    <option value="nonaktif" <?= $status === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button class="btn btn-outline-primary flex-fill" type="submit"><i class="bi bi-search"></i> Cari</button>
                <?php if ($q !== '' || $status !== ''): ?>
                    <a href="<?= e(url('modules/gudang/index.php')) ?>" class="btn btn-outline-secondary" title="Reset"><i class="bi bi-x-lg"></i></a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
            <tr>
                <th>Kode</th>
                <th>Nama Gudang &amp; Keterangan</th>
                <th>Lokasi</th>
                <th>Penanggung Jawab</th>
                <th class="text-center">Isi Stok</th>
                <th>Status</th>
                <th class="text-end">Aksi</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$warehouses): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">Tidak ada data gudang yang cocok.</td></tr>
            <?php endif; ?>
            <?php foreach ($warehouses as $w): ?>
                <tr>
                    <td class="text-nowrap fw-semibold"><code><?= e($w['warehouse_code']) ?></code></td>
                    <td>
                        <div class="fw-semibold"><?= e($w['name']) ?></div>
                        <?php if ($w['description']): ?>
                            <div class="small text-muted"><?= e($w['description']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td><?= e($w['location']) ?></td>
                    <td><?= e($w['person_in_charge']) ?></td>
                    <td class="text-center text-nowrap">
                        <a href="<?= e(url('modules/gudang/stok.php?warehouse_id=' . (int) $w['id'])) ?>" class="badge text-bg-light border text-primary text-decoration-none">
                            <?= (int) $w['item_types'] ?> item &middot; <?= number_format((int) $w['total_qty'], 0, ',', '.') ?> stok
                        </a>
                    </td>
                    <td>
                        <?php if ($w['is_active']): ?>
                            <span class="badge text-bg-success">Aktif</span>
                        <?php else: ?>
                            <span class="badge text-bg-secondary">Nonaktif</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <a href="<?= e(url('modules/gudang/stok.php?warehouse_id=' . (int) $w['id'])) ?>" class="btn btn-sm btn-outline-secondary" title="Lihat Stok Gudang">
                            <i class="bi bi-boxes"></i>
                        </a>
                        <?php if ($canEdit): ?>
                            <a href="<?= e(url('modules/gudang/form.php?id=' . (int) $w['id'])) ?>" class="btn btn-sm btn-outline-primary" title="Edit">
                                <i class="bi bi-pencil"></i>
                            </a>
                            <form method="post" class="d-inline"
                                  data-confirm-title="<?= $w['is_active'] ? 'Nonaktifkan gudang?' : 'Aktifkan gudang?' ?>"
                                  data-confirm="Gudang <?= e($w['warehouse_code'] . ' - ' . $w['name']) ?> akan <?= $w['is_active'] ? 'dinonaktifkan.' : 'diaktifkan kembali.' ?>"
                                  data-confirm-ok="<?= $w['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?>"
                                  data-confirm-variant="<?= $w['is_active'] ? 'warning' : 'success' ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= (int) $w['id'] ?>">
                                <button type="submit" name="action" value="toggle"
                                        class="btn btn-sm <?= $w['is_active'] ? 'btn-outline-warning' : 'btn-outline-success' ?>"
                                        title="<?= $w['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?>">
                                    <i class="bi <?= $w['is_active'] ? 'bi-pause-circle' : 'bi-check-circle' ?>"></i>
                                </button>
                            </form>
                            <form method="post" class="d-inline"
                                  data-confirm-title="Hapus gudang?"
                                  data-confirm="Gudang <?= e($w['warehouse_code'] . ' - ' . $w['name']) ?> akan dihapus permanen."
                                  data-confirm-ok="Hapus"
                                  data-confirm-variant="danger">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= (int) $w['id'] ?>">
                                <button type="submit" name="action" value="delete" class="btn btn-sm btn-outline-danger" title="Hapus">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php md_render_pagination($page, $totalPages, $total, $pageUrl); ?>
</div>

<?php require __DIR__ . '/../../layouts/footer.php'; ?>
