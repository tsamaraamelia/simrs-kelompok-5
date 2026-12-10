<?php
/**
 * MODUL : Master Unit & Ruangan – tambah & edit
 * PEMILIK: Anggota 2
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_GUDANG]);
require_once __DIR__ . '/_helpers.php';

$id     = (int) ($_GET['id'] ?? 0);
$isEdit = $id > 0;

$existing = null;
if ($isEdit) {
    $stmt = $pdo->prepare('SELECT * FROM hospital_units WHERE id = ?');
    $stmt->execute([$id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        flash('danger', 'Data unit tidak ditemukan.');
        redirect('modules/master-data/unit.php');
    }
}

$data = [
    'unit_code'        => $existing['unit_code'] ?? '(Otomatis UNT-XXXXX)',
    'unit_name'        => $existing['unit_name'] ?? '',
    'room_name'        => $existing['room_name'] ?? '',
    'person_in_charge' => $existing['person_in_charge'] ?? '',
    'location'         => $existing['location'] ?? '',
    'is_active'        => (int) ($existing['is_active'] ?? 1),
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $data['unit_name']        = trim((string) ($_POST['unit_name'] ?? ''));
    $data['room_name']        = trim((string) ($_POST['room_name'] ?? ''));
    $data['person_in_charge'] = trim((string) ($_POST['person_in_charge'] ?? ''));
    $data['location']         = trim((string) ($_POST['location'] ?? ''));
    $data['is_active']        = isset($_POST['is_active']) ? 1 : 0;

    if ($data['unit_name'] === '' || mb_strlen($data['unit_name']) > 100) {
        $errors['unit_name'] = 'Nama unit wajib diisi (maksimal 100 karakter).';
    }
    if ($data['room_name'] === '' || mb_strlen($data['room_name']) > 100) {
        $errors['room_name'] = 'Nama ruangan wajib diisi (maksimal 100 karakter).';
    }
    if ($data['person_in_charge'] === '' || mb_strlen($data['person_in_charge']) > 100) {
        $errors['person_in_charge'] = 'Penanggung jawab wajib diisi (maksimal 100 karakter).';
    }
    if ($data['location'] === '' || mb_strlen($data['location']) > 150) {
        $errors['location'] = 'Lokasi rumah sakit wajib diisi (maksimal 150 karakter).';
    }

    if (!$errors) {
        if ($isEdit) {
            $pdo->prepare(
                'UPDATE hospital_units
                 SET unit_name = ?, room_name = ?, person_in_charge = ?, location = ?, is_active = ?
                 WHERE id = ?'
            )->execute([
                $data['unit_name'], $data['room_name'], $data['person_in_charge'], $data['location'], $data['is_active'], $id,
            ]);
            log_activity('update', 'master-data', 'Mengubah unit ' . $existing['unit_code'] . ' - ' . $data['unit_name'], 'hospital_units', $id);
            flash('success', 'Data unit ' . $existing['unit_code'] . ' berhasil diperbarui.');
        } else {
            $pdo->beginTransaction();
            try {
                $code = generate_number('UNT', 'hospital_units', 'unit_code', false);
                $pdo->prepare(
                    'INSERT INTO hospital_units (unit_code, unit_name, room_name, person_in_charge, location, is_active, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                )->execute([
                    $code, $data['unit_name'], $data['room_name'], $data['person_in_charge'],
                    $data['location'], $data['is_active'], current_user()['id'],
                ]);
                $newId = (int) $pdo->lastInsertId();
                $pdo->commit();
                log_activity('create', 'master-data', 'Menambah unit ' . $code . ' - ' . $data['unit_name'], 'hospital_units', $newId);
                flash('success', 'Unit ' . $code . ' (' . $data['unit_name'] . ') berhasil ditambahkan.');
            } catch (Throwable $e) {
                $pdo->rollBack();
                throw $e;
            }
        }
        redirect('modules/master-data/unit.php');
    }
}

$invalid  = static fn(string $f): string => isset($errors[$f]) ? ' is-invalid' : '';
$feedback = static fn(string $f): string => isset($errors[$f]) ? '<div class="invalid-feedback">' . e($errors[$f]) . '</div>' : '';

$pageTitle = $isEdit ? 'Edit Unit & Ruangan' : 'Tambah Unit & Ruangan';
require __DIR__ . '/../../layouts/header.php';
?>

<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb small mb-0">
        <li class="breadcrumb-item"><a href="<?= e(url('modules/master-data/unit.php')) ?>">Master Unit &amp; Ruangan</a></li>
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
                    <label class="form-label" for="unit_code">Kode Unit</label>
                    <input type="text" id="unit_code" class="form-control bg-light" value="<?= e($data['unit_code']) ?>" readonly disabled>
                </div>
                <div class="col-md-8">
                    <label class="form-label" for="unit_name">Nama Unit <span class="text-danger">*</span></label>
                    <input type="text" id="unit_name" name="unit_name" maxlength="100" class="form-control<?= $invalid('unit_name') ?>" value="<?= e($data['unit_name']) ?>" placeholder="Mis. Instalasi Gawat Darurat" required>
                    <?= $feedback('unit_name') ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="room_name">Nama Ruangan <span class="text-danger">*</span></label>
                    <input type="text" id="room_name" name="room_name" maxlength="100" class="form-control<?= $invalid('room_name') ?>" value="<?= e($data['room_name']) ?>" placeholder="Mis. Ruang Triase & Tindakan IGD" required>
                    <?= $feedback('room_name') ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="person_in_charge">Penanggung Jawab <span class="text-danger">*</span></label>
                    <input type="text" id="person_in_charge" name="person_in_charge" maxlength="100" class="form-control<?= $invalid('person_in_charge') ?>" value="<?= e($data['person_in_charge']) ?>" placeholder="Mis. dr. Sari Wulandari" required>
                    <?= $feedback('person_in_charge') ?>
                </div>
                <div class="col-12">
                    <label class="form-label" for="location">Lokasi Rumah Sakit <span class="text-danger">*</span></label>
                    <input type="text" id="location" name="location" maxlength="150" class="form-control<?= $invalid('location') ?>" value="<?= e($data['location']) ?>" placeholder="Mis. Gedung A Lantai 1" required>
                    <?= $feedback('location') ?>
                </div>
                <div class="col-12">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" <?= $data['is_active'] ? 'checked' : '' ?>>
                        <label class="form-check-label" for="is_active">Unit aktif</label>
                    </div>
                </div>
            </div>

            <div class="d-flex gap-2 mt-4">
                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Simpan</button>
                <a href="<?= e(url('modules/master-data/unit.php')) ?>" class="btn btn-outline-secondary">Batal</a>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/../../layouts/footer.php'; ?>
