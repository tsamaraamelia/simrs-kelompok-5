<?php
/**
 * MODUL : Master Kategori – CRUD, pencarian, pagination
 * PEMILIK: Anggota 2
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_GUDANG]);
require_once __DIR__ . '/_helpers.php';

$editId = (int) ($_GET['edit'] ?? 0);
$editing = null;
if ($editId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM categories WHERE id = ?');
    $stmt->execute([$editId]);
    $editing = $stmt->fetch();
    if (!$editing) {
        flash('danger', 'Kategori tidak ditemukan.');
        redirect('modules/master-data/kategori.php');
    }
}

$form = [
    'id'            => (int) ($editing['id'] ?? 0),
    'category_code' => $editing['category_code'] ?? '(Otomatis KAT-XXXXX)',
    'name'          => $editing['name'] ?? '',
    'description'   => $editing['description'] ?? '',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? 'save');

    if ($action === 'delete') {
        $delId = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT id, category_code, name FROM categories WHERE id = ?');
        $stmt->execute([$delId]);
        $row = $stmt->fetch();
        if (!$row) {
            flash('danger', 'Kategori tidak ditemukan.');
            redirect('modules/master-data/kategori.php');
        }
        try {
            $pdo->prepare('DELETE FROM categories WHERE id = ?')->execute([$delId]);
            log_activity('delete', 'master-data', 'Menghapus kategori ' . $row['category_code'] . ' - ' . $row['name'], 'categories', $delId);
            flash('success', 'Kategori ' . $row['category_code'] . ' (' . $row['name'] . ') berhasil dihapus.');
        } catch (PDOException $e) {
            if (md_is_fk_error($e)) {
                flash('warning', 'Kategori ' . $row['name'] . ' masih digunakan oleh data barang sehingga tidak bisa dihapus.');
            } else {
                throw $e;
            }
        }
        redirect('modules/master-data/kategori.php');
    }

    // Simpan tambah / edit
    $form['id']          = (int) ($_POST['id'] ?? 0);
    $form['name']        = trim((string) ($_POST['name'] ?? ''));
    $form['description'] = trim((string) ($_POST['description'] ?? ''));

    if ($form['name'] === '' || mb_strlen($form['name']) > 100) {
        $errors['name'] = 'Nama kategori wajib diisi (maksimal 100 karakter).';
    } else {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM categories WHERE name = ? AND id <> ?');
        $stmt->execute([$form['name'], $form['id']]);
        if ($stmt->fetchColumn()) {
            $errors['name'] = 'Nama kategori sudah terdaftar.';
        }
    }

    if (!$errors) {
        $descVal = $form['description'] !== '' ? $form['description'] : null;

        if ($form['id'] > 0) {
            $stmt = $pdo->prepare('SELECT category_code FROM categories WHERE id = ?');
            $stmt->execute([$form['id']]);
            $code = (string) $stmt->fetchColumn();
            if ($code === '') {
                flash('danger', 'Kategori tidak ditemukan.');
                redirect('modules/master-data/kategori.php');
            }
            $pdo->prepare('UPDATE categories SET name = ?, description = ? WHERE id = ?')
                ->execute([$form['name'], $descVal, $form['id']]);
            log_activity('update', 'master-data', 'Mengubah kategori ' . $code . ' - ' . $form['name'], 'categories', $form['id']);
            flash('success', 'Kategori ' . $code . ' berhasil diperbarui.');
        } else {
            $pdo->beginTransaction();
            try {
                $code = generate_number('KAT', 'categories', 'category_code', false);
                $pdo->prepare(
                    'INSERT INTO categories (category_code, name, description, created_by) VALUES (?, ?, ?, ?)'
                )->execute([$code, $form['name'], $descVal, current_user()['id']]);
                $newId = (int) $pdo->lastInsertId();
                $pdo->commit();
                log_activity('create', 'master-data', 'Menambah kategori ' . $code . ' - ' . $form['name'], 'categories', $newId);
                flash('success', 'Kategori ' . $code . ' (' . $form['name'] . ') berhasil ditambahkan.');
            } catch (Throwable $e) {
                $pdo->rollBack();
                throw $e;
            }
        }
        redirect('modules/master-data/kategori.php');
    } elseif ($form['id'] > 0) {
        $stmt = $pdo->prepare('SELECT category_code FROM categories WHERE id = ?');
        $stmt->execute([$form['id']]);
        $form['category_code'] = (string) ($stmt->fetchColumn() ?: $form['category_code']);
    }
}

// ---- Pencarian & Pagination ----
$q       = trim((string) ($_GET['q'] ?? ''));
$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;

$whereSql = '';
$params   = [];
if ($q !== '') {
    $whereSql = 'WHERE (c.category_code LIKE ? OR c.name LIKE ? OR c.description LIKE ?)';
    $like     = '%' . $q . '%';
    $params   = [$like, $like, $like];
}

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM categories c {$whereSql}");
$countStmt->execute($params);
$total      = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT c.*, COUNT(i.id) AS item_count
     FROM categories c
     LEFT JOIN items i ON i.category_id = c.id
     {$whereSql}
     GROUP BY c.id
     ORDER BY c.category_code ASC
     LIMIT {$perPage} OFFSET {$offset}"
);
$stmt->execute($params);
$categories = $stmt->fetchAll();

$pageUrl = static function (int $p) use ($q): string {
    return url('modules/master-data/kategori.php?' . http_build_query(array_filter([
        'q'    => $q !== '' ? $q : null,
        'page' => $p,
    ])));
};

$invalid  = static fn(string $f): string => isset($errors[$f]) ? ' is-invalid' : '';
$feedback = static fn(string $f): string => isset($errors[$f]) ? '<div class="invalid-feedback">' . e($errors[$f]) . '</div>' : '';

$pageTitle = 'Master Kategori';
require __DIR__ . '/../../layouts/header.php';
?>

<div class="row g-3">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><?= $form['id'] > 0 ? 'Edit Kategori' : 'Tambah Kategori' ?></div>
            <div class="card-body">
                <form method="post" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">

                    <div class="mb-3">
                        <label class="form-label" for="category_code">Kode Kategori</label>
                        <input type="text" id="category_code" class="form-control bg-light" value="<?= e($form['category_code']) ?>" readonly disabled>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="name">Nama Kategori <span class="text-danger">*</span></label>
                        <input type="text" id="name" name="name" maxlength="100" class="form-control<?= $invalid('name') ?>" value="<?= e($form['name']) ?>" required>
                        <?= $feedback('name') ?>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="description">Deskripsi</label>
                        <textarea id="description" name="description" rows="3" class="form-control" placeholder="Penjelasan singkat kelompok barang"><?= e($form['description']) ?></textarea>
                    </div>

                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary btn-sm">
                            <i class="bi bi-save me-1"></i><?= $form['id'] > 0 ? 'Perbarui' : 'Simpan' ?>
                        </button>
                        <?php if ($form['id'] > 0): ?>
                            <a href="<?= e(url('modules/master-data/kategori.php')) ?>" class="btn btn-outline-secondary btn-sm">Batal</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card">
            <div class="card-header d-flex align-items-center justify-content-between">
                <span>Daftar Kategori <span class="badge text-bg-light ms-1"><?= number_format($total, 0, ',', '.') ?></span></span>
            </div>
            <div class="card-body border-bottom">
                <form method="get" class="d-flex gap-2">
                    <input type="search" name="q" value="<?= e($q) ?>" class="form-control" placeholder="Cari kode, nama, atau deskripsi kategori">
                    <button class="btn btn-outline-primary text-nowrap" type="submit"><i class="bi bi-search"></i> Cari</button>
                    <?php if ($q !== ''): ?>
                        <a href="<?= e(url('modules/master-data/kategori.php')) ?>" class="btn btn-outline-secondary" title="Reset"><i class="bi bi-x-lg"></i></a>
                    <?php endif; ?>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                    <tr>
                        <th>Kode</th>
                        <th>Nama Kategori</th>
                        <th>Deskripsi</th>
                        <th class="text-center">Jumlah Barang</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (!$categories): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">Tidak ada kategori yang cocok.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($categories as $c): ?>
                        <tr>
                            <td class="text-nowrap fw-semibold"><code><?= e($c['category_code']) ?></code></td>
                            <td class="fw-semibold"><?= e($c['name']) ?></td>
                            <td class="small text-muted"><?= e($c['description'] ?: '-') ?></td>
                            <td class="text-center">
                                <span class="badge text-bg-light border text-dark"><?= (int) $c['item_count'] ?></span>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="<?= e(url('modules/master-data/kategori.php?edit=' . (int) $c['id'])) ?>" class="btn btn-sm btn-outline-primary" title="Edit">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <form method="post" class="d-inline"
                                      data-confirm-title="Hapus kategori?"
                                      data-confirm="Kategori <?= e($c['category_code'] . ' - ' . $c['name']) ?> akan dihapus permanen."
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
            <?php md_render_pagination($page, $totalPages, $total, $pageUrl); ?>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../../layouts/footer.php'; ?>
