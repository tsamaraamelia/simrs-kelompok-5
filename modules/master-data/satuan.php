<?php
/**
 * MODUL : Master Satuan – CRUD, pencarian, pagination
 * PEMILIK: Anggota 2
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_GUDANG]);
require_once __DIR__ . '/_helpers.php';

$editId  = (int) ($_GET['edit'] ?? 0);
$editing = null;
if ($editId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM units_of_measure WHERE id = ?');
    $stmt->execute([$editId]);
    $editing = $stmt->fetch();
    if (!$editing) {
        flash('danger', 'Data satuan tidak ditemukan.');
        redirect('modules/master-data/satuan.php');
    }
}

$form = [
    'id'          => (int) ($editing['id'] ?? 0),
    'name'        => $editing['name'] ?? '',
    'description' => $editing['description'] ?? '',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? 'save');

    if ($action === 'delete') {
        $delId = (int) ($_POST['id'] ?? 0);
        $stmt  = $pdo->prepare('SELECT id, name FROM units_of_measure WHERE id = ?');
        $stmt->execute([$delId]);
        $row = $stmt->fetch();
        if (!$row) {
            flash('danger', 'Data satuan tidak ditemukan.');
            redirect('modules/master-data/satuan.php');
        }
        try {
            $pdo->prepare('DELETE FROM units_of_measure WHERE id = ?')->execute([$delId]);
            log_activity('delete', 'master-data', 'Menghapus satuan ' . $row['name'], 'units_of_measure', $delId);
            flash('success', 'Satuan ' . $row['name'] . ' berhasil dihapus.');
        } catch (PDOException $e) {
            if (md_is_fk_error($e)) {
                flash('warning', 'Satuan ' . $row['name'] . ' masih digunakan oleh data barang sehingga tidak bisa dihapus.');
            } else {
                throw $e;
            }
        }
        redirect('modules/master-data/satuan.php');
    }

    $form['id']          = (int) ($_POST['id'] ?? 0);
    $form['name']        = trim((string) ($_POST['name'] ?? ''));
    $form['description'] = trim((string) ($_POST['description'] ?? ''));

    if ($form['name'] === '' || mb_strlen($form['name']) > 50) {
        $errors['name'] = 'Nama satuan wajib diisi (maksimal 50 karakter).';
    } else {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM units_of_measure WHERE name = ? AND id <> ?');
        $stmt->execute([$form['name'], $form['id']]);
        if ($stmt->fetchColumn()) {
            $errors['name'] = 'Nama satuan sudah terdaftar.';
        }
    }
    if (mb_strlen($form['description']) > 255) {
        $errors['description'] = 'Keterangan maksimal 255 karakter.';
    }

    if (!$errors) {
        $descVal = $form['description'] !== '' ? $form['description'] : null;

        if ($form['id'] > 0) {
            $pdo->prepare('UPDATE units_of_measure SET name = ?, description = ? WHERE id = ?')
                ->execute([$form['name'], $descVal, $form['id']]);
            log_activity('update', 'master-data', 'Mengubah satuan ' . $form['name'], 'units_of_measure', $form['id']);
            flash('success', 'Satuan ' . $form['name'] . ' berhasil diperbarui.');
        } else {
            $pdo->prepare('INSERT INTO units_of_measure (name, description, created_by) VALUES (?, ?, ?)')
                ->execute([$form['name'], $descVal, current_user()['id']]);
            $newId = (int) $pdo->lastInsertId();
            log_activity('create', 'master-data', 'Menambah satuan ' . $form['name'], 'units_of_measure', $newId);
            flash('success', 'Satuan ' . $form['name'] . ' berhasil ditambahkan.');
        }
        redirect('modules/master-data/satuan.php');
    }
}

$q       = trim((string) ($_GET['q'] ?? ''));
$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;

$whereSql = '';
$params   = [];
if ($q !== '') {
    $whereSql = 'WHERE (u.name LIKE ? OR u.description LIKE ?)';
    $like     = '%' . $q . '%';
    $params   = [$like, $like];
}

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM units_of_measure u {$whereSql}");
$countStmt->execute($params);
$total      = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT u.*, COUNT(i.id) AS item_count
     FROM units_of_measure u
     LEFT JOIN items i ON i.unit_id = u.id
     {$whereSql}
     GROUP BY u.id
     ORDER BY u.name ASC
     LIMIT {$perPage} OFFSET {$offset}"
);
$stmt->execute($params);
$units = $stmt->fetchAll();

$pageUrl = static function (int $p) use ($q): string {
    return url('modules/master-data/satuan.php?' . http_build_query(array_filter([
        'q'    => $q !== '' ? $q : null,
        'page' => $p,
    ])));
};

$invalid  = static fn(string $f): string => isset($errors[$f]) ? ' is-invalid' : '';
$feedback = static fn(string $f): string => isset($errors[$f]) ? '<div class="invalid-feedback">' . e($errors[$f]) . '</div>' : '';

$pageTitle = 'Master Satuan';
require __DIR__ . '/../../layouts/header.php';
?>

<div class="row g-3">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><?= $form['id'] > 0 ? 'Edit Satuan' : 'Tambah Satuan' ?></div>
            <div class="card-body">
                <form method="post" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">

                    <div class="mb-3">
                        <label class="form-label" for="name">Nama Satuan <span class="text-danger">*</span></label>
                        <input type="text" id="name" name="name" maxlength="50" class="form-control<?= $invalid('name') ?>" value="<?= e($form['name']) ?>" placeholder="Mis. Unit, Pcs, Box, Pack, Botol, Set" required>
                        <?= $feedback('name') ?>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="description">Keterangan</label>
                        <input type="text" id="description" name="description" maxlength="255" class="form-control<?= $invalid('description') ?>" value="<?= e($form['description']) ?>" placeholder="Opsional">
                        <?= $feedback('description') ?>
                    </div>

                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary btn-sm">
                            <i class="bi bi-save me-1"></i><?= $form['id'] > 0 ? 'Perbarui' : 'Simpan' ?>
                        </button>
                        <?php if ($form['id'] > 0): ?>
                            <a href="<?= e(url('modules/master-data/satuan.php')) ?>" class="btn btn-outline-secondary btn-sm">Batal</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card">
            <div class="card-header">
                Daftar Satuan <span class="badge text-bg-light ms-1"><?= number_format($total, 0, ',', '.') ?></span>
            </div>
            <div class="card-body border-bottom">
                <form method="get" class="d-flex gap-2">
                    <input type="search" name="q" value="<?= e($q) ?>" class="form-control" placeholder="Cari nama atau keterangan satuan">
                    <button class="btn btn-outline-primary text-nowrap" type="submit"><i class="bi bi-search"></i> Cari</button>
                    <?php if ($q !== ''): ?>
                        <a href="<?= e(url('modules/master-data/satuan.php')) ?>" class="btn btn-outline-secondary" title="Reset"><i class="bi bi-x-lg"></i></a>
                    <?php endif; ?>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                    <tr>
                        <th>Nama Satuan</th>
                        <th>Keterangan</th>
                        <th class="text-center">Jumlah Barang</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (!$units): ?>
                        <tr><td colspan="4" class="text-center text-muted py-4">Tidak ada satuan yang cocok.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($units as $u): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($u['name']) ?></td>
                            <td class="small text-muted"><?= e($u['description'] ?: '-') ?></td>
                            <td class="text-center">
                                <span class="badge text-bg-light border text-dark"><?= (int) $u['item_count'] ?></span>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="<?= e(url('modules/master-data/satuan.php?edit=' . (int) $u['id'])) ?>" class="btn btn-sm btn-outline-primary" title="Edit">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <form method="post" class="d-inline"
                                      data-confirm-title="Hapus satuan?"
                                      data-confirm="Satuan <?= e($u['name']) ?> akan dihapus permanen."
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
    </div>
</div>

<?php require __DIR__ . '/../../layouts/footer.php'; ?>
