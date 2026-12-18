<?php
/**
 * MODUL  : Kategori Aset Tetap – CRUD, pencarian, pagination
 * PEMILIK: Anggota 5
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_IPSRS, ROLE_MANAJEMEN]);
require_once __DIR__ . '/_helpers.php';

$editId  = (int) ($_GET['edit'] ?? 0);
$editing = null;
if ($editId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM asset_categories WHERE id = ?');
    $stmt->execute([$editId]);
    $editing = $stmt->fetch();
    if (!$editing) {
        flash('danger', 'Kategori aset tidak ditemukan.');
        redirect('modules/aset/kategori.php');
    }
}

$form = [
    'id'                   => (int) ($editing['id'] ?? 0),
    'code'                 => $editing['code'] ?? '(Otomatis KTA-XXXXX)',
    'name'                 => $editing['name'] ?? '',
    'description'          => $editing['description'] ?? '',
    'requires_calibration' => isset($editing['requires_calibration']) ? (int) $editing['requires_calibration'] : 0,
    'is_active'            => isset($editing['is_active']) ? (int) $editing['is_active'] : 1,
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? 'save');

    if ($action === 'delete') {
        $delId = (int) ($_POST['id'] ?? 0);
        $stmt  = $pdo->prepare('SELECT id, code, name FROM asset_categories WHERE id = ?');
        $stmt->execute([$delId]);
        $row = $stmt->fetch();
        if (!$row) {
            flash('danger', 'Kategori aset tidak ditemukan.');
            redirect('modules/aset/kategori.php');
        }
        try {
            $pdo->prepare('DELETE FROM asset_categories WHERE id = ?')->execute([$delId]);
            log_activity('delete', 'aset', 'Menghapus kategori aset ' . $row['code'] . ' - ' . $row['name'], 'asset_categories', $delId);
            flash('success', 'Kategori aset ' . $row['code'] . ' (' . $row['name'] . ') berhasil dihapus.');
        } catch (PDOException $e) {
            if (aset_is_fk_error($e)) {
                flash('warning', 'Kategori ' . $row['name'] . ' masih digunakan oleh data aset sehingga tidak bisa dihapus.');
            } else {
                throw $e;
            }
        }
        redirect('modules/aset/kategori.php');
    }

    // Simpan tambah / edit
    $form['id']                   = (int) ($_POST['id'] ?? 0);
    $form['name']                 = trim((string) ($_POST['name'] ?? ''));
    $form['description']          = trim((string) ($_POST['description'] ?? ''));
    $form['requires_calibration'] = !empty($_POST['requires_calibration']) ? 1 : 0;
    $form['is_active']            = !empty($_POST['is_active']) ? 1 : 0;

    if ($form['name'] === '' || mb_strlen($form['name']) > 100) {
        $errors['name'] = 'Nama kategori aset wajib diisi (maksimal 100 karakter).';
    } else {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM asset_categories WHERE name = ? AND id <> ?');
        $stmt->execute([$form['name'], $form['id']]);
        if ($stmt->fetchColumn()) {
            $errors['name'] = 'Nama kategori aset sudah terdaftar.';
        }
    }

    if (!$errors) {
        $descVal = $form['description'] !== '' ? $form['description'] : null;

        if ($form['id'] > 0) {
            $stmt = $pdo->prepare('SELECT code FROM asset_categories WHERE id = ?');
            $stmt->execute([$form['id']]);
            $code = (string) $stmt->fetchColumn();
            if ($code === '') {
                flash('danger', 'Kategori aset tidak ditemukan.');
                redirect('modules/aset/kategori.php');
            }
            $pdo->prepare(
                'UPDATE asset_categories SET name = ?, description = ?, requires_calibration = ?, is_active = ? WHERE id = ?'
            )->execute([$form['name'], $descVal, $form['requires_calibration'], $form['is_active'], $form['id']]);

            log_activity('update', 'aset', 'Mengubah kategori aset ' . $code . ' - ' . $form['name'], 'asset_categories', $form['id']);
            flash('success', 'Kategori aset ' . $code . ' berhasil diperbarui.');
        } else {
            $pdo->beginTransaction();
            try {
                $code = generate_number('KTA', 'asset_categories', 'code', false);
                $pdo->prepare(
                    'INSERT INTO asset_categories (code, name, description, requires_calibration, is_active) VALUES (?, ?, ?, ?, ?)'
                )->execute([$code, $form['name'], $descVal, $form['requires_calibration'], $form['is_active']]);
                $newId = (int) $pdo->lastInsertId();
                $pdo->commit();

                log_activity('create', 'aset', 'Menambah kategori aset ' . $code . ' - ' . $form['name'], 'asset_categories', $newId);
                flash('success', 'Kategori aset ' . $code . ' (' . $form['name'] . ') berhasil ditambahkan.');
            } catch (Throwable $e) {
                $pdo->rollBack();
                throw $e;
            }
        }
        redirect('modules/aset/kategori.php');
    } elseif ($form['id'] > 0) {
        $stmt = $pdo->prepare('SELECT code FROM asset_categories WHERE id = ?');
        $stmt->execute([$form['id']]);
        $form['code'] = (string) ($stmt->fetchColumn() ?: $form['code']);
    }
}

// ---- Pencarian & Pagination ----
$q       = trim((string) ($_GET['q'] ?? ''));
$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;

$whereSql = '';
$params   = [];
if ($q !== '') {
    $whereSql = 'WHERE (c.code LIKE ? OR c.name LIKE ? OR c.description LIKE ?)';
    $like     = '%' . $q . '%';
    $params   = [$like, $like, $like];
}

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM asset_categories c {$whereSql}");
$countStmt->execute($params);
$total      = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT c.*, COUNT(a.id) AS asset_count
     FROM asset_categories c
     LEFT JOIN assets a ON a.category_id = c.id
     {$whereSql}
     GROUP BY c.id
     ORDER BY c.code ASC
     LIMIT {$perPage} OFFSET {$offset}"
);
$stmt->execute($params);
$categories = $stmt->fetchAll();

$pageUrl = static function (int $p) use ($q): string {
    return url('modules/aset/kategori.php?' . http_build_query(array_filter([
        'q'    => $q !== '' ? $q : null,
        'page' => $p,
    ])));
};

$invalid  = static fn(string $f): string => isset($errors[$f]) ? ' is-invalid' : '';
$feedback = static fn(string $f): string => isset($errors[$f]) ? '<div class="invalid-feedback">' . e($errors[$f]) . '</div>' : '';

$pageTitle = 'Kategori Aset Tetap';
require __DIR__ . '/../../layouts/header.php';
?>

<div class="row g-3">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><?= $form['id'] > 0 ? 'Edit Kategori Aset' : 'Tambah Kategori Aset' ?></div>
            <div class="card-body">
                <form method="post" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">

                    <div class="mb-3">
                        <label class="form-label" for="code">Kode Kategori</label>
                        <input type="text" id="code" class="form-control bg-light" value="<?= e($form['code']) ?>" readonly disabled>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="name">Nama Kategori <span class="text-danger">*</span></label>
                        <input type="text" id="name" name="name" maxlength="100" class="form-control<?= $invalid('name') ?>" value="<?= e($form['name']) ?>" placeholder="Mis. Alat Kesehatan Diagnostik" required>
                        <?= $feedback('name') ?>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="description">Deskripsi</label>
                        <textarea id="description" name="description" rows="3" class="form-control" placeholder="Penjelasan singkat kelompok aset tetap"><?= e($form['description']) ?></textarea>
                    </div>
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" role="switch" id="requires_calibration" name="requires_calibration" value="1" <?= $form['requires_calibration'] ? 'checked' : '' ?>>
                        <label class="form-check-label" for="requires_calibration">Default Wajib Kalibrasi (Alkes)</label>
                    </div>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" <?= $form['is_active'] ? 'checked' : '' ?>>
                        <label class="form-check-label" for="is_active">Status Aktif</label>
                    </div>

                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary btn-sm">
                            <i class="bi bi-save me-1"></i><?= $form['id'] > 0 ? 'Perbarui' : 'Simpan' ?>
                        </button>
                        <?php if ($form['id'] > 0): ?>
                            <a href="<?= e(url('modules/aset/kategori.php')) ?>" class="btn btn-outline-secondary btn-sm">Batal</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card">
            <div class="card-header d-flex align-items-center justify-content-between">
                <span>Daftar Kategori Aset <span class="badge text-bg-light ms-1"><?= number_format($total, 0, ',', '.') ?></span></span>
            </div>
            <div class="card-body border-bottom">
                <form method="get" class="d-flex gap-2">
                    <input type="search" name="q" value="<?= e($q) ?>" class="form-control" placeholder="Cari kode, nama, atau deskripsi kategori aset">
                    <button class="btn btn-outline-primary text-nowrap" type="submit"><i class="bi bi-search"></i> Cari</button>
                    <?php if ($q !== ''): ?>
                        <a href="<?= e(url('modules/aset/kategori.php')) ?>" class="btn btn-outline-secondary" title="Reset"><i class="bi bi-x-lg"></i></a>
                    <?php endif; ?>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                    <tr>
                        <th>Kode</th>
                        <th>Nama Kategori</th>
                        <th class="text-center">Kalibrasi</th>
                        <th class="text-center">Status</th>
                        <th class="text-center">Jml Aset</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (!$categories): ?>
                        <tr><td colspan="6" class="text-center text-muted py-4">Belum ada kategori aset yang cocok.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($categories as $c): ?>
                        <tr>
                            <td class="text-nowrap fw-semibold"><code><?= e($c['code']) ?></code></td>
                            <td>
                                <div class="fw-semibold"><?= e($c['name']) ?></div>
                                <?php if (!empty($c['description'])): ?>
                                    <div class="small text-muted"><?= e($c['description']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php if ((int) $c['requires_calibration'] === 1): ?>
                                    <span class="badge text-bg-info">Wajib</span>
                                <?php else: ?>
                                    <span class="badge text-bg-light border text-muted">Tidak</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php if ((int) $c['is_active'] === 1): ?>
                                    <span class="badge text-bg-success">Aktif</span>
                                <?php else: ?>
                                    <span class="badge text-bg-secondary">Nonaktif</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <span class="badge text-bg-light border text-dark"><?= (int) $c['asset_count'] ?></span>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="<?= e(url('modules/aset/kategori.php?edit=' . (int) $c['id'])) ?>" class="btn btn-sm btn-outline-primary" title="Edit">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <form method="post" class="d-inline"
                                      data-confirm-title="Hapus kategori aset?"
                                      data-confirm="Kategori <?= e($c['code'] . ' - ' . $c['name']) ?> akan dihapus permanen."
                                      data-confirm-ok="Hapus"
                                      data-confirm-variant="danger">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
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
            <?php aset_render_pagination($page, $totalPages, $total, $pageUrl); ?>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../../layouts/footer.php'; ?>