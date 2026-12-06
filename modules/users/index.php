<?php
/**
 * MODUL : Manajemen Pengguna – daftar pengguna
 * PEMILIK: Anggota 1
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_ADMIN]);
require_once __DIR__ . '/_helpers.php';

// ---- Filter & pencarian ----
$q      = trim((string) ($_GET['q'] ?? ''));
$roleId = (int) ($_GET['role'] ?? 0);
$status = (string) ($_GET['status'] ?? '');
$page   = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;

$where  = [];
$params = [];
if ($q !== '') {
    $where[] = '(u.name LIKE ? OR u.username LIKE ? OR u.email LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
if ($roleId > 0) {
    $where[] = 'u.role_id = ?';
    $params[] = $roleId;
}
if ($status === 'aktif' || $status === 'nonaktif') {
    $where[] = 'u.is_active = ?';
    $params[] = $status === 'aktif' ? 1 : 0;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare("SELECT COUNT(*) FROM users u {$whereSql}");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT u.id, u.name, u.username, u.email, u.is_active, u.last_login_at, r.name AS role_name, r.code AS role_code
     FROM users u JOIN roles r ON r.id = u.role_id
     {$whereSql}
     ORDER BY u.name
     LIMIT {$perPage} OFFSET {$offset}"
);
$stmt->execute($params);
$users = $stmt->fetchAll();

$roles = users_get_roles();
$me = current_user();

/** Link halaman dengan filter yang sama */
$pageUrl = static function (int $p) use ($q, $roleId, $status): string {
    return url('modules/users/index.php?' . http_build_query(array_filter([
        'q' => $q, 'role' => $roleId ?: null, 'status' => $status ?: null, 'page' => $p,
    ])));
};

$pageTitle = 'Manajemen Pengguna';
require __DIR__ . '/../../layouts/header.php';
?>

<div class="card">
    <div class="card-header d-flex flex-wrap align-items-center gap-2">
        <span>Daftar Pengguna <span class="badge text-bg-light ms-1"><?= $total ?></span></span>
        <a href="<?= e(url('modules/users/form.php')) ?>" class="btn btn-primary btn-sm ms-auto">
            <i class="bi bi-person-plus me-1"></i>Tambah Pengguna
        </a>
    </div>

    <div class="card-body border-bottom">
        <form method="get" class="row g-2">
            <div class="col-md-5">
                <input type="search" name="q" value="<?= e($q) ?>" class="form-control" placeholder="Cari nama, username, atau email">
            </div>
            <div class="col-md-3">
                <select name="role" class="form-select">
                    <option value="">Semua role</option>
                    <?php foreach ($roles as $r): ?>
                        <option value="<?= (int) $r['id'] ?>" <?= $roleId === (int) $r['id'] ? 'selected' : '' ?>><?= e($r['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select">
                    <option value="">Semua status</option>
                    <option value="aktif" <?= $status === 'aktif' ? 'selected' : '' ?>>Aktif</option>
                    <option value="nonaktif" <?= $status === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button class="btn btn-outline-primary flex-fill" type="submit"><i class="bi bi-search"></i> Cari</button>
                <?php if ($q !== '' || $roleId || $status !== ''): ?>
                    <a href="<?= e(url('modules/users/index.php')) ?>" class="btn btn-outline-secondary" title="Reset filter"><i class="bi bi-x-lg"></i></a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
            <tr>
                <th>Nama</th>
                <th>Username</th>
                <th>Email</th>
                <th>Role</th>
                <th>Status</th>
                <th>Login Terakhir</th>
                <th class="text-end">Aksi</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$users): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">Tidak ada pengguna yang cocok.</td></tr>
            <?php endif; ?>
            <?php foreach ($users as $u): $isMe = (int) $u['id'] === (int) $me['id']; ?>
                <tr>
                    <td>
                        <?= e($u['name']) ?>
                        <?php if ($isMe): ?><span class="badge text-bg-info ms-1">Anda</span><?php endif; ?>
                    </td>
                    <td><?= e($u['username']) ?></td>
                    <td><?= e($u['email']) ?></td>
                    <td><?= e($u['role_name']) ?></td>
                    <td>
                        <?php if ($u['is_active']): ?>
                            <span class="badge text-bg-success">Aktif</span>
                        <?php else: ?>
                            <span class="badge text-bg-secondary">Nonaktif</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-nowrap"><?= e(format_tanggal($u['last_login_at'], true)) ?></td>
                    <td class="text-end text-nowrap">
                        <a href="<?= e(url('modules/users/form.php?id=' . $u['id'])) ?>" class="btn btn-sm btn-outline-primary" title="Edit">
                            <i class="bi bi-pencil"></i>
                        </a>
                        <?php if (!$isMe): ?>
                            <form method="post" action="<?= e(url('modules/users/aksi.php')) ?>" class="d-inline"
                                  data-confirm-title="<?= $u['is_active'] ? 'Nonaktifkan akun?' : 'Aktifkan akun?' ?>"
                                  data-confirm="<?= e($u['name']) . ($u['is_active'] ? ' tidak akan bisa login sampai akunnya diaktifkan kembali.' : ' akan bisa login kembali.') ?>"
                                  data-confirm-ok="<?= $u['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?>"
                                  data-confirm-variant="<?= $u['is_active'] ? 'warning' : 'success' ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                <button type="submit" name="action" value="toggle" class="btn btn-sm <?= $u['is_active'] ? 'btn-outline-warning' : 'btn-outline-success' ?>"
                                        title="<?= $u['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?>">
                                    <i class="bi <?= $u['is_active'] ? 'bi-person-slash' : 'bi-person-check' ?>"></i>
                                </button>
                            </form>
                            <form method="post" action="<?= e(url('modules/users/aksi.php')) ?>" class="d-inline"
                                  data-confirm-title="Hapus pengguna?"
                                  data-confirm="Akun <?= e($u['name']) ?> akan dihapus permanen. Akun yang sudah punya riwayat transaksi tidak bisa dihapus, nonaktifkan saja."
                                  data-confirm-ok="Hapus"
                                  data-confirm-variant="danger">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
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

    <?php if ($totalPages > 1): ?>
        <div class="card-body d-flex justify-content-between align-items-center">
            <span class="small text-muted">Halaman <?= $page ?> dari <?= $totalPages ?></span>
            <nav>
                <ul class="pagination pagination-sm mb-0">
                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= e($pageUrl($page - 1)) ?>">&laquo;</a>
                    </li>
                    <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                        <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                            <a class="page-link" href="<?= e($pageUrl($p)) ?>"><?= $p ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= e($pageUrl($page + 1)) ?>">&raquo;</a>
                    </li>
                </ul>
            </nav>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../../layouts/footer.php'; ?>