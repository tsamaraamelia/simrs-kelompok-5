<?php
/**
 * MODUL : Master Pemasok – daftar, pencarian, filter, pagination, aksi
 * PEMILIK: Anggota 2 (juga dapat diakses Petugas Pengadaan)
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_GUDANG, ROLE_PETUGAS_PENGADAAN]);
require_once __DIR__ . '/_helpers.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $id     = (int) ($_POST['id'] ?? 0);

    $stmt = $pdo->prepare('SELECT id, supplier_code, company_name, is_active FROM suppliers WHERE id = ?');
    $stmt->execute([$id]);
    $sup = $stmt->fetch();

    if (!$sup) {
        flash('danger', 'Data pemasok tidak ditemukan.');
        redirect('modules/master-data/pemasok.php');
    }

    if ($action === 'toggle') {
        $newStatus = $sup['is_active'] ? 0 : 1;
        $pdo->prepare('UPDATE suppliers SET is_active = ? WHERE id = ?')->execute([$newStatus, $id]);
        log_activity(
            'update',
            'master-data',
            ($newStatus ? 'Mengaktifkan' : 'Menonaktifkan') . ' pemasok ' . $sup['supplier_code'] . ' - ' . $sup['company_name'],
            'suppliers',
            $id
        );
        flash('success', 'Status pemasok ' . $sup['supplier_code'] . ' sekarang ' . ($newStatus ? 'Aktif.' : 'Nonaktif.'));
        redirect('modules/master-data/pemasok.php');
    }

    if ($action === 'delete') {
        try {
            $pdo->prepare('DELETE FROM suppliers WHERE id = ?')->execute([$id]);
            log_activity('delete', 'master-data', 'Menghapus pemasok ' . $sup['supplier_code'] . ' - ' . $sup['company_name'], 'suppliers', $id);
            flash('success', 'Pemasok ' . $sup['supplier_code'] . ' (' . $sup['company_name'] . ') berhasil dihapus.');
        } catch (PDOException $e) {
            if (md_is_fk_error($e)) {
                flash('warning', 'Pemasok ' . $sup['company_name'] . ' sudah tercatat pada data pengadaan sehingga tidak bisa dihapus. Nonaktifkan saja.');
            } else {
                throw $e;
            }
        }
        redirect('modules/master-data/pemasok.php');
    }

    redirect('modules/master-data/pemasok.php');
}

$q       = trim((string) ($_GET['q'] ?? ''));
$status  = (string) ($_GET['status'] ?? '');
$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;

$where  = [];
$params = [];
if ($q !== '') {
    $where[] = '(supplier_code LIKE ? OR company_name LIKE ? OR contact_person LIKE ? OR phone LIKE ? OR email LIKE ? OR address LIKE ?)';
    $like    = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like, $like);
}
if ($status === 'aktif' || $status === 'nonaktif') {
    $where[]  = 'is_active = ?';
    $params[] = $status === 'aktif' ? 1 : 0;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM suppliers {$whereSql}");
$countStmt->execute($params);
$total      = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT * FROM suppliers
     {$whereSql}
     ORDER BY supplier_code ASC
     LIMIT {$perPage} OFFSET {$offset}"
);
$stmt->execute($params);
$suppliers = $stmt->fetchAll();

$pageUrl = static function (int $p) use ($q, $status): string {
    return url('modules/master-data/pemasok.php?' . http_build_query(array_filter([
        'q'      => $q !== '' ? $q : null,
        'status' => $status !== '' ? $status : null,
        'page'   => $p,
    ])));
};

$pageTitle = 'Master Pemasok';
require __DIR__ . '/../../layouts/header.php';
?>

<div class="card">
    <div class="card-header d-flex flex-wrap align-items-center gap-2">
        <span>Daftar Pemasok <span class="badge text-bg-light ms-1"><?= number_format($total, 0, ',', '.') ?></span></span>
        <a href="<?= e(url('modules/master-data/pemasok-form.php')) ?>" class="btn btn-primary btn-sm ms-auto">
            <i class="bi bi-plus-lg me-1"></i>Tambah Pemasok
        </a>
    </div>

    <div class="card-body border-bottom">
        <form method="get" class="row g-2">
            <div class="col-md-7">
                <input type="search" name="q" value="<?= e($q) ?>" class="form-control" placeholder="Cari kode, nama perusahaan, kontak person, telepon, atau alamat">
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
                    <a href="<?= e(url('modules/master-data/pemasok.php')) ?>" class="btn btn-outline-secondary" title="Reset"><i class="bi bi-x-lg"></i></a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
            <tr>
                <th>Kode</th>
                <th>Nama Perusahaan &amp; Alamat</th>
                <th>Kontak Person</th>
                <th>Telepon &amp; Email</th>
                <th>Status</th>
                <th class="text-end">Aksi</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$suppliers): ?>
                <tr><td colspan="6" class="text-center text-muted py-4">Tidak ada pemasok yang cocok.</td></tr>
            <?php endif; ?>
            <?php foreach ($suppliers as $s): ?>
                <tr>
                    <td class="text-nowrap fw-semibold"><code><?= e($s['supplier_code']) ?></code></td>
                    <td>
                        <div class="fw-semibold"><?= e($s['company_name']) ?></div>
                        <div class="small text-muted"><?= e($s['address']) ?></div>
                    </td>
                    <td><?= e($s['contact_person']) ?></td>
                    <td class="small">
                        <div><i class="bi bi-telephone me-1 text-muted"></i><?= e($s['phone']) ?></div>
                        <?php if ($s['email']): ?>
                            <div><i class="bi bi-envelope me-1 text-muted"></i><?= e($s['email']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($s['is_active']): ?>
                            <span class="badge text-bg-success">Aktif</span>
                        <?php else: ?>
                            <span class="badge text-bg-secondary">Nonaktif</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <a href="<?= e(url('modules/master-data/pemasok-form.php?id=' . (int) $s['id'])) ?>" class="btn btn-sm btn-outline-primary" title="Edit">
                            <i class="bi bi-pencil"></i>
                        </a>
                        <form method="post" class="d-inline"
                              data-confirm-title="<?= $s['is_active'] ? 'Nonaktifkan pemasok?' : 'Aktifkan pemasok?' ?>"
                              data-confirm="Pemasok <?= e($s['supplier_code'] . ' - ' . $s['company_name']) ?> akan <?= $s['is_active'] ? 'dinonaktifkan.' : 'diaktifkan kembali.' ?>"
                              data-confirm-ok="<?= $s['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?>"
                              data-confirm-variant="<?= $s['is_active'] ? 'warning' : 'success' ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                            <button type="submit" name="action" value="toggle"
                                    class="btn btn-sm <?= $s['is_active'] ? 'btn-outline-warning' : 'btn-outline-success' ?>"
                                    title="<?= $s['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?>">
                                <i class="bi <?= $s['is_active'] ? 'bi-pause-circle' : 'bi-check-circle' ?>"></i>
                            </button>
                        </form>
                        <form method="post" class="d-inline"
                              data-confirm-title="Hapus pemasok?"
                              data-confirm="Pemasok <?= e($s['supplier_code'] . ' - ' . $s['company_name']) ?> akan dihapus permanen."
                              data-confirm-ok="Hapus"
                              data-confirm-variant="danger">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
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

<?php require __DIR__ . '/../../layouts/footer.php'; ?>
