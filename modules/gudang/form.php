<?php
/**
 * MODUL : Master Gudang – tambah & edit
 * PEMILIK: Anggota 2
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_GUDANG]);
require_once __DIR__ . '/../master-data/_helpers.php';

$id     = (int) ($_GET['id'] ?? 0);
$isEdit = $id > 0;

$existing = null;
if ($isEdit) {
    $stmt = $pdo->prepare('SELECT * FROM warehouses WHERE id = ?');
    $stmt->execute([$id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        flash('danger', 'Data gudang tidak ditemukan.');
        redirect('modules/gudang/index.php');
    }
}

$data = [
    'warehouse_code'   => $existing['warehouse_code'] ?? '(Otomatis GDG-XXXXX)',
    'name'             => $existing['name'] ?? '',
    'location'         => $existing['location'] ?? '',
    'person_in_charge' => $existing['person_in_charge'] ?? '',
    'description'      => $existing['description'] ?? '',
    'is_active'        => (int) ($existing['is_active'] ?? 1),
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $data['name']             = trim((string) ($_POST['name'] ?? ''));
    $data['location']         = trim((string) ($_POST['location'] ?? ''));
    $data['person_in_charge'] = trim((string) ($_POST['person_in_charge'] ?? ''));
    $data['description']      = trim((string) ($_POST['description'] ?? ''));
    $data['is_active']        = isset($_POST['is_active']) ? 1 : 0;

    if ($data['name'] === '' || mb_strlen($data['name']) > 100) {
        $errors['name'] = 'Nama gudang wajib diisi (maksimal 100 karakter).';
    }
    if ($data['location'] === '' || mb_strlen($data['location']) > 150) {
        $errors['location'] = 'Lokasi gudang wajib diisi (maksimal 150 karakter).';
    }
    if ($data['person_in_charge'] === '' || mb_strlen($data['person_in_charge']) > 100) {
        $errors['person_in_charge'] = 'Penanggung jawab wajib diisi (maksimal 100 karakter).';
    }

    if (!$errors) {
        $descVal = $data['description'] !== '' ? $data['description'] : null;

        if ($isEdit) {
            $pdo->prepare(
                'UPDATE warehouses
                 SET name = ?, location = ?, person_in_charge = ?, description = ?, is_active = ?
                 WHERE id = ?'
            )->execute([
                $data['name'], $data['location'], $data['person_in_charge'], $descVal, $data['is_active'], $id,
            ]);
            log_activity('update', 'gudang', 'Mengubah gudang ' . $existing['warehouse_code'] . ' - ' . $data['name'], 'warehouses', $id);
            flash('success', 'Data gudang ' . $existing['warehouse_code'] . ' berhasil diperbarui.');
        } else {
            $pdo->beginTransaction();
            try {
                $code = generate_number('GDG', 'warehouses', 'warehouse_code', false);
                $pdo->prepare(
                    'INSERT INTO warehouses (warehouse_code, name, location, person_in_charge, description, is_active, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                )->execute([
                    $code, $data['name'], $data['location'], $data['person_in_charge'],
                    $descVal, $data['is_active'], current_user()['id'],
                ]);
                $newId = (int) $pdo->lastInsertId();
                $pdo->commit();
                log_activity('create', 'gudang', 'Menambah gudang ' . $code . ' - ' . $data['name'], 'warehouses', $newId);
                flash('success', 'Gudang ' . $code . ' (' . $data['name'] . ') berhasil ditambahkan.');
            } catch (Throwable $e) {
                $pdo->rollBack();
                throw $e;
            }
        }
        redirect('modules/gudang/index.php');
    }
}

$invalid  = static fn(string $f): string => isset($errors[$f]) ? ' is-invalid' : '';
$feedback = static fn(string $f): string => isset($errors[$f]) ? '<div class="invalid-feedback">' . e($errors[$f]) . '</div>' : '';

$pageTitle = $isEdit ? 'Edit Gudang' : 'Tambah Gudang';
require __DIR__ . '/../../layouts/header.php';
?>

<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb small mb-0">
        <li class="breadcrumb-item"><a href="<?= e(url('modules/gudang/index.php')) ?>">Master Gudang</a></li>
        <li class="breadcrumb-item active"><?= e($pageTitle) ?></li>
    </ol>
</nav>

<div class="card" style="max-width: 760px">
    <div class="card-header"><?= e($pageTitle) ?></div>
    <div class="card-body">
        <?php if ($errors): ?>
            <div class="alert alert-danger py-2 small">Periksa kembali isian yang ditandai merah.</div>
        <?php endif; ?>

        <form method="post" novalidate>
            <?= csrf_field() ?>

            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label" for="warehouse_code">Kode Gudang</label>
                    <input type="text" id="warehouse_code" class="form-control bg-light" value="<?= e($data['warehouse_code']) ?>" readonly disabled>
                </div>
                <div class="col-md-8">
                    <label class="form-label" for="name">Nama Gudang <span class="text-danger">*</span></label>
                    <input type="text" id="name" name="name" maxlength="100" class="form-control<?= $invalid('name') ?>" value="<?= e($data['name']) ?>" placeholder="Mis. Gudang Logistik Pusat" required>
                    <?= $feedback('name') ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="location">Lokasi <span class="text-danger">*</span></label>
                    <input type="text" id="location" name="location" maxlength="150" class="form-control<?= $invalid('location') ?>" value="<?= e($data['location']) ?>" placeholder="Mis. Gedung Penunjang Lt. 1" required>
                    <?= $feedback('location') ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="person_in_charge">Penanggung Jawab <span class="text-danger">*</span></label>
                    <input type="text" id="person_in_charge" name="person_in_charge" maxlength="100" class="form-control<?= $invalid('person_in_charge') ?>" value="<?= e($data['person_in_charge']) ?>" required>
                    <?= $feedback('person_in_charge') ?>
                </div>
                <div class="col-12">
                    <label class="form-label" for="description">Keterangan</label>
                    <textarea id="description" name="description" rows="3" class="form-control" placeholder="Jenis barang yang disimpan atau catatan operasional gudang"><?= e($data['description']) ?></textarea>
                </div>
                <div class="col-12">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" <?= $data['is_active'] ? 'checked' : '' ?>>
                        <label class="form-check-label" for="is_active">Gudang aktif (dapat menerima &amp; mengeluarkan stok)</label>
                    </div>
                </div>
            </div>

            <div class="d-flex gap-2 mt-4">
                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Simpan</button>
                <a href="<?= e(url('modules/gudang/index.php')) ?>" class="btn btn-outline-secondary">Batal</a>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/../../layouts/footer.php'; ?>
