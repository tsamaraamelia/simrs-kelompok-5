<?php
/**
 * MODUL : Audit Log – catatan aktivitas pengguna
 * PEMILIK: Anggota 1
 * Hanya bisa dibaca (tidak ada edit/hapus), supaya catatan tidak bisa dimanipulasi.
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_ADMIN]);

// ---- Filter ----
$dateFrom = (string) ($_GET['from'] ?? date('Y-m-d', strtotime('-30 days')));
$dateTo   = (string) ($_GET['to'] ?? date('Y-m-d'));
$userId   = (int) ($_GET['user'] ?? 0);
$module   = (string) ($_GET['module'] ?? '');
$action   = (string) ($_GET['action'] ?? '');
$q        = trim((string) ($_GET['q'] ?? ''));
$page     = max(1, (int) ($_GET['page'] ?? 1));
$perPage  = 20;

// Tanggal tidak valid -> kembali ke default
$isDate = static fn(string $d): bool => (bool) DateTime::createFromFormat('Y-m-d', $d) && date('Y-m-d', strtotime($d)) === $d;
if (!$isDate($dateFrom)) {
    $dateFrom = date('Y-m-d', strtotime('-30 days'));
}
if (!$isDate($dateTo)) {
    $dateTo = date('Y-m-d');
}
if ($dateFrom > $dateTo) {
    [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
}

$where  = ['a.created_at >= ?', 'a.created_at < DATE_ADD(?, INTERVAL 1 DAY)'];
$params = [$dateFrom . ' 00:00:00', $dateTo];
if ($userId > 0) {
    $where[] = 'a.user_id = ?';
    $params[] = $userId;
}
if ($module !== '') {
    $where[] = 'a.module = ?';
    $params[] = $module;
}
if ($action !== '') {
    $where[] = 'a.action = ?';
    $params[] = $action;
}
if ($q !== '') {
    $where[] = '(a.description LIKE ? OR a.ip_address LIKE ?)';
    array_push($params, '%' . $q . '%', '%' . $q . '%');
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

$stmt = $pdo->prepare("SELECT COUNT(*) FROM audit_logs a {$whereSql}");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT a.*, u.name AS user_name, u.username
     FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id
     {$whereSql}
     ORDER BY a.created_at DESC, a.id DESC
     LIMIT {$perPage} OFFSET {$offset}"
);
$stmt->execute($params);
$logs = $stmt->fetchAll();

// Pilihan filter diambil dari data yang benar-benar ada, jadi modul anggota lain otomatis ikut muncul
$users   = $pdo->query('SELECT id, name FROM users ORDER BY name')->fetchAll();
$modules = $pdo->query('SELECT DISTINCT module FROM audit_logs ORDER BY module')->fetchAll(PDO::FETCH_COLUMN);
$actions = $pdo->query('SELECT DISTINCT action FROM audit_logs ORDER BY action')->fetchAll(PDO::FETCH_COLUMN);

$actionBadge = [
    'create'       => ['Tambah', 'success'],
    'update'       => ['Ubah', 'primary'],
    'delete'       => ['Hapus', 'danger'],
    'approve'      => ['Setujui', 'success'],
    'reject'       => ['Tolak', 'warning'],
    'cancel'       => ['Batal', 'secondary'],
    'export'       => ['Ekspor', 'info'],
    'login'        => ['Login', 'info'],
    'logout'       => ['Logout', 'secondary'],
    'login_failed' => ['Login gagal', 'danger'],
];
$actionLabel = static fn(string $a): string => $actionBadge[$a][0] ?? $a;

$filterQuery = ['from' => $dateFrom, 'to' => $dateTo, 'user' => $userId ?: null, 'module' => $module ?: null, 'action' => $action ?: null, 'q' => $q ?: null];
$pageUrl = static fn(int $p): string => url('modules/users/audit-log.php?' . http_build_query(array_filter($filterQuery + ['page' => $p])));

// Nomor halaman yang ditampilkan: maksimal 7 di sekitar halaman aktif
$startPage = max(1, $page - 3);
$endPage   = min($totalPages, $startPage + 6);
$startPage = max(1, $endPage - 6);

$pageTitle = 'Audit Log';
require __DIR__ . '/../../layouts/header.php';
?>

<div class="card">
    <div class="card-header d-flex align-items-center">
        <span>Catatan Aktivitas <span class="badge text-bg-light ms-1"><?= number_format($total, 0, ',', '.') ?></span></span>
        <span class="ms-auto small text-muted fw-normal">
            <?= e(format_tanggal($dateFrom)) ?> – <?= e(format_tanggal($dateTo)) ?>
        </span>
    </div>

    <div class="card-body border-bottom">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1" for="from">Dari</label>
                <input type="date" id="from" name="from" value="<?= e($dateFrom) ?>" class="form-control">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1" for="to">Sampai</label>
                <input type="date" id="to" name="to" value="<?= e($dateTo) ?>" class="form-control">
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1" for="user">Pengguna</label>
                <select id="user" name="user" class="form-select">
                    <option value="">Semua</option>
                    <?php foreach ($users as $u): ?>
                        <option value="<?= (int) $u['id'] ?>" <?= $userId === (int) $u['id'] ? 'selected' : '' ?>><?= e($u['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1" for="module">Modul</label>
                <select id="module" name="module" class="form-select">
                    <option value="">Semua</option>
                    <?php foreach ($modules as $m): ?>
                        <option value="<?= e($m) ?>" <?= $module === $m ? 'selected' : '' ?>><?= e($m) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1" for="action">Aksi</label>
                <select id="action" name="action" class="form-select">
                    <option value="">Semua</option>
                    <?php foreach ($actions as $a): ?>
                        <option value="<?= e($a) ?>" <?= $action === $a ? 'selected' : '' ?>><?= e($actionLabel($a)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1" for="q">Kata kunci</label>
                <input type="search" id="q" name="q" value="<?= e($q) ?>" class="form-control" placeholder="Keterangan / IP">
            </div>
            <div class="col-12 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-funnel me-1"></i>Terapkan Filter</button>
                <a href="<?= e(url('modules/users/audit-log.php')) ?>" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
            <tr>
                <th>Waktu</th>
                <th>Pengguna</th>
                <th>Aksi</th>
                <th>Modul</th>
                <th>Keterangan</th>
                <th>Data</th>
                <th>IP</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$logs): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">Tidak ada aktivitas pada filter ini.</td></tr>
            <?php endif; ?>
            <?php foreach ($logs as $log):
                [$label, $color] = $actionBadge[$log['action']] ?? [$log['action'], 'light']; ?>
                <tr>
                    <td class="text-nowrap small"><?= e(format_tanggal($log['created_at'], true)) ?></td>
                    <td>
                        <?php if ($log['user_name']): ?>
                            <?= e($log['user_name']) ?>
                            <div class="small text-muted"><?= e($log['username']) ?></div>
                        <?php else: ?>
                            <span class="text-muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td><span class="badge text-bg-<?= e($color) ?>"><?= e($label) ?></span></td>
                    <td><span class="module-badge" data-module="<?= e($log['module']) ?>"><?= e($log['module']) ?></span></td>
                    <td><?= e($log['description']) ?></td>
                    <td class="small text-muted text-nowrap">
                        <?= $log['ref_table'] ? e($log['ref_table']) . ' #' . (int) $log['ref_id'] : '—' ?>
                    </td>
                    <td class="small text-muted text-nowrap" title="<?= e($log['user_agent']) ?>"><?= e($log['ip_address'] ?? '—') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
        <div class="card-body d-flex justify-content-between align-items-center">
            <span class="small text-muted">Halaman <?= $page ?> dari <?= $totalPages ?></span>
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="<?= e($pageUrl($page - 1)) ?>">&laquo;</a></li>
                <?php for ($p = $startPage; $p <= $endPage; $p++): ?>
                    <li class="page-item <?= $p === $page ? 'active' : '' ?>"><a class="page-link" href="<?= e($pageUrl($p)) ?>"><?= $p ?></a></li>
                <?php endfor; ?>
                <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>"><a class="page-link" href="<?= e($pageUrl($page + 1)) ?>">&raquo;</a></li>
            </ul>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../../layouts/footer.php'; ?>