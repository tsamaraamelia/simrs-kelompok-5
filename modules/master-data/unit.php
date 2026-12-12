<?php
/**
 * MODUL : Master Unit & Ruangan – daftar, pencarian, filter, pagination, aksi
 * PEMILIK: Anggota 2
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_GUDANG]);
require_once __DIR__ . '/_helpers.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $id     = (int) ($_POST['id'] ?? 0);

    $stmt = $pdo->prepare('SELECT id, unit_code, unit_name, is_active FROM hospital_units WHERE id = ?');
    $stmt->execute([$id]);
    $unit = $stmt->fetch();

    if (!$unit) {
        flash('danger', 'Data unit tidak ditemukan.');
        redirect('modules/master-data/unit.php');
    }

    if ($action === 'toggle') {
        $newStatus = $unit['is_active'] ? 0 : 1;
        $pdo->prepare('UPDATE hospital_units SET is_active = ? WHERE id = ?')->execute([$newStatus, $id]);
        log_activity(
            'update',
            'master-data',
            ($newStatus ? 'Mengaktifkan' : 'Menonaktifkan') . ' unit ' . $unit['unit_code'] . ' - ' . $unit['unit_name'],
            'hospital_units',
            $id
        );
        flash('success', 'Status unit ' . $unit['unit_code'] . ' sekarang ' . ($newStatus ? 'Aktif.' : 'Nonaktif.'));
        redirect('modules/master-data/unit.php');
    }

    if ($action === 'delete') {
        try {
            $pdo->prepare('DELETE FROM hospital_units WHERE id = ?')->execute([$id]);
            log_activity('delete', 'master-data', 'Menghapus unit ' . $unit['unit_code'] . ' - ' . $unit['unit_name'], 'hospital_units', $id);
            flash('success', 'Unit ' . $unit['unit_code'] . ' (' . $unit['unit_name'] . ') berhasil dihapus.');
        } catch (PDOException $e) {
            if (md_is_fk_error($e)) {
                flash('warning', 'Unit ' . $unit['unit_name'] . ' masih digunakan oleh data transaksi/aset sehingga tidak bisa dihapus. Nonaktifkan saja.');
            } else {
                throw $e;
            }
        }
        redirect('modules/master-data/unit.php');
    }

    redirect('modules/master-data/unit.php');
}

$q       = trim((string) ($_GET['q'] ?? ''));
$status  = (string) ($_GET['status'] ?? '');
$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;

$where  = [];
$params = [];
if ($q !== '') {
    $where[] = '(hu.unit_code LIKE ? OR hu.unit_name LIKE ? OR hu.room_name LIKE ? OR hu.person_in_charge LIKE ? OR hu.location LIKE ?)';
    $like    = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
if ($status === 'aktif' || $status === 'nonaktif') {
    $where[]  = 'hu.is_active = ?';
    $params[] = $status === 'aktif' ? 1 : 0;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM hospital_units hu {$whereSql}");
$countStmt->execute($params);
$total      = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT hu.*, COUNT(u.id) AS linked_users
     FROM hospital_units hu
     LEFT JOIN users u ON u.hospital_unit_id = hu.id
     {$whereSql}
     GROUP BY hu.id
     ORDER BY hu.unit_code ASC
     LIMIT {$perPage} OFFSET {$offset}"
);
$stmt->execute($params);
$units = $stmt->fetchAll();

$pageUrl = static function (int $p) use ($q, $status): string {
    return url('modules/master-data/unit.php?' . http_build_query(array_filter([
        'q'      => $q !== '' ? $q : null,
        'status' => $status !== '' ? $status : null,
        'page'   => $p,
    ])));
};

$pageTitle = 'Master Unit & Ruangan';
require __DIR__ . '/../../layouts/header.php';
?>

<div class="card">
    <div class="card-header d-flex flex-wrap align-items-center gap-2">
        <span>Daftar Unit &amp; Ruangan <span class="badge text-bg-light ms-1"><?= number_format($total, 0, ',', '.') ?></span></span>
        <a href="<?= e(url('modules/master-data/unit-form.php')) ?>" class="btn btn-primary btn-sm ms-auto">
            <i class="bi bi-plus-lg me-1"></i>Tambah Unit
        </a>
    </div>

    <div class="card-body border-bottom">
        <form method="get" class="row g-2">
            <div class="col-md-7">
                <input type="search" name="q" value="<?= e($q) ?>" class="form-control" placeholder="Cari kode, nama unit, ruangan, penanggung jawab, atau lokasi">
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
                    <a href="<?= e(url('modules/master-data/unit.php')) ?>" class="btn btn-outline-secondary" title="Reset"><i class="bi bi-x-lg"></i></a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
            <tr>
                <th>Kode Unit</th>
                <th>Nama Unit</th>
                <th>Nama Ruangan</th>
                <th>Penanggung Jawab</th>
                <th>Lokasi Rumah Sakit</th>
                <th>Status</th>
                <th class="text-end">Aksi</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$units): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">Tidak ada unit/ruangan yang cocok.</td></tr>
            <?php endif; ?>
            <?php foreach ($units as $u): ?>
                <tr>
                    <td class="text-nowrap fw-semibold"><code><?= e($u['unit_code']) ?></code></td>
                    <td class="fw-semibold">
                        <?= e($u['unit_name']) ?>
                        <?php if ((int) $u['linked_users'] > 0): ?>
                            <span class="badge text-bg-light border text-muted ms-1" title="Jumlah akun Kepala Unit terkait"><?= (int) $u['linked_users'] ?> user</span>
                        <?php endif; ?>
                    </td>
                    <td><?= e($u['room_name']) ?></td>
                    <td><?= e($u['person_in_charge']) ?></td>
                    <td><?= e($u['location']) ?></td>
                    <td>
                        <?php if ($u['is_active']): ?>
                            <span class="badge text-bg-success">Aktif</span>
                        <?php else: ?>
                            <span class="badge text-bg-secondary">Nonaktif</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <a href="<?= e(url('modules/master-data/unit-form.php?id=' . (int) $u['id'])) ?>" class="btn btn-sm btn-outline-primary" title="Edit">
                            <i class="bi bi-pencil"></i>
                        </a>
                        <form method="post" class="d-inline"
                              data-confirm-title="<?= $u['is_active'] ? 'Nonaktifkan unit?' : 'Aktifkan unit?' ?>"
                              data-confirm="Unit <?= e($u['unit_code'] . ' - ' . $u['unit_name']) ?> akan <?= $u['is_active'] ? 'dinonaktifkan.' : 'diaktifkan kembali.' ?>"
                              data-confirm-ok="<?= $u['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?>"
                              data-confirm-variant="<?= $u['is_active'] ? 'warning' : 'success' ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                            <button type="submit" name="action" value="toggle"
                                    class="btn btn-sm <?= $u['is_active'] ? 'btn-outline-warning' : 'btn-outline-success' ?>"
                                    title="<?= $u['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?>">
                                <i class="bi <?= $u['is_active'] ? 'bi-pause-circle' : 'bi-check-circle' ?>"></i>
                            </button>
                        </form>
                        <form method="post" class="d-inline"
                              data-confirm-title="Hapus unit?"
                              data-confirm="Unit <?= e($u['unit_code'] . ' - ' . $u['unit_name']) ?> akan dihapus permanen."
                              data-confirm-ok="Hapus"
                              data-confirm-variant="danger">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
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
