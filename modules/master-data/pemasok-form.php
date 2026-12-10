<?php
/**
 * MODUL : Master Pemasok – tambah & edit
 * PEMILIK: Anggota 2 (juga dapat diakses Petugas Pengadaan)
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_GUDANG, ROLE_PETUGAS_PENGADAAN]);
require_once __DIR__ . '/_helpers.php';

$id     = (int) ($_GET['id'] ?? 0);
$isEdit = $id > 0;

$existing = null;
if ($isEdit) {
    $stmt = $pdo->prepare('SELECT * FROM suppliers WHERE id = ?');
    $stmt->execute([$id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        flash('danger', 'Data pemasok tidak ditemukan.');
        redirect('modules/master-data/pemasok.php');
    }
}

$data = [
    'supplier_code'  => $existing['supplier_code'] ?? '(Otomatis SUP-XXXXX)',
    'company_name'   => $existing['company_name'] ?? '',
    'address'        => $existing['address'] ?? '',
    'phone'          => $existing['phone'] ?? '',
    'email'          => $existing['email'] ?? '',
    'contact_person' => $existing['contact_person'] ?? '',
    'is_active'      => (int) ($existing['is_active'] ?? 1),
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $data['company_name']   = trim((string) ($_POST['company_name'] ?? ''));
    $data['address']        = trim((string) ($_POST['address'] ?? ''));
    $data['phone']          = trim((string) ($_POST['phone'] ?? ''));
    $data['email']          = strtolower(trim((string) ($_POST['email'] ?? '')));
    $data['contact_person'] = trim((string) ($_POST['contact_person'] ?? ''));
    $data['is_active']      = isset($_POST['is_active']) ? 1 : 0;

    if ($data['company_name'] === '' || mb_strlen($data['company_name']) > 150) {
        $errors['company_name'] = 'Nama perusahaan wajib diisi (maksimal 150 karakter).';
    }
    if ($data['address'] === '') {
        $errors['address'] = 'Alamat wajib diisi.';
    }
    if ($data['phone'] === '' || mb_strlen($data['phone']) > 30 || !preg_match('/^[0-9+\-\s()]{6,30}$/', $data['phone'])) {
        $errors['phone'] = 'Nomor telepon wajib diisi (6–30 karakter angka/tanda +, -, spasi).';
    }
    if ($data['email'] !== '' && (!filter_var($data['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($data['email']) > 100)) {
        $errors['email'] = 'Format email tidak valid.';
    }
    if ($data['contact_person'] === '' || mb_strlen($data['contact_person']) > 100) {
        $errors['contact_person'] = 'Nama kontak person wajib diisi (maksimal 100 karakter).';
    }

    if (!$errors) {
        $emailVal = $data['email'] !== '' ? $data['email'] : null;

        if ($isEdit) {
            $pdo->prepare(
                'UPDATE suppliers
                 SET company_name = ?, address = ?, phone = ?, email = ?, contact_person = ?, is_active = ?
                 WHERE id = ?'
            )->execute([
                $data['company_name'], $data['address'], $data['phone'], $emailVal,
                $data['contact_person'], $data['is_active'], $id,
            ]);
            log_activity('update', 'master-data', 'Mengubah pemasok ' . $existing['supplier_code'] . ' - ' . $data['company_name'], 'suppliers', $id);
            flash('success', 'Data pemasok ' . $existing['supplier_code'] . ' berhasil diperbarui.');
        } else {
            $pdo->beginTransaction();
            try {
                $code = generate_number('SUP', 'suppliers', 'supplier_code', false);
                $pdo->prepare(
                    'INSERT INTO suppliers (supplier_code, company_name, address, phone, email, contact_person, is_active, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([
                    $code, $data['company_name'], $data['address'], $data['phone'],
                    $emailVal, $data['contact_person'], $data['is_active'], current_user()['id'],
                ]);
                $newId = (int) $pdo->lastInsertId();
                $pdo->commit();
                log_activity('create', 'master-data', 'Menambah pemasok ' . $code . ' - ' . $data['company_name'], 'suppliers', $newId);
                flash('success', 'Pemasok ' . $code . ' (' . $data['company_name'] . ') berhasil ditambahkan.');
            } catch (Throwable $e) {
                $pdo->rollBack();
                throw $e;
            }
        }
        redirect('modules/master-data/pemasok.php');
    }
}

$invalid  = static fn(string $f): string => isset($errors[$f]) ? ' is-invalid' : '';
$feedback = static fn(string $f): string => isset($errors[$f]) ? '<div class="invalid-feedback">' . e($errors[$f]) . '</div>' : '';

$pageTitle = $isEdit ? 'Edit Pemasok' : 'Tambah Pemasok';
require __DIR__ . '/../../layouts/header.php';
?>

<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb small mb-0">
        <li class="breadcrumb-item"><a href="<?= e(url('modules/master-data/pemasok.php')) ?>">Master Pemasok</a></li>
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
                    <label class="form-label" for="supplier_code">Kode Pemasok</label>
                    <input type="text" id="supplier_code" class="form-control bg-light" value="<?= e($data['supplier_code']) ?>" readonly disabled>
                </div>
                <div class="col-md-8">
                    <label class="form-label" for="company_name">Nama Perusahaan <span class="text-danger">*</span></label>
                    <input type="text" id="company_name" name="company_name" maxlength="150" class="form-control<?= $invalid('company_name') ?>" value="<?= e($data['company_name']) ?>" required>
                    <?= $feedback('company_name') ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="contact_person">Kontak Person <span class="text-danger">*</span></label>
                    <input type="text" id="contact_person" name="contact_person" maxlength="100" class="form-control<?= $invalid('contact_person') ?>" value="<?= e($data['contact_person']) ?>" required>
                    <?= $feedback('contact_person') ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="phone">Nomor Telepon <span class="text-danger">*</span></label>
                    <input type="text" id="phone" name="phone" maxlength="30" class="form-control<?= $invalid('phone') ?>" value="<?= e($data['phone']) ?>" placeholder="Mis. 021-5551201" required>
                    <?= $feedback('phone') ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="email">Email</label>
                    <input type="email" id="email" name="email" maxlength="100" class="form-control<?= $invalid('email') ?>" value="<?= e($data['email']) ?>" placeholder="opsional@perusahaan.com">
                    <?= $feedback('email') ?>
                </div>
                <div class="col-12">
                    <label class="form-label" for="address">Alamat <span class="text-danger">*</span></label>
                    <textarea id="address" name="address" rows="3" class="form-control<?= $invalid('address') ?>" required><?= e($data['address']) ?></textarea>
                    <?= $feedback('address') ?>
                </div>
                <div class="col-12">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" <?= $data['is_active'] ? 'checked' : '' ?>>
                        <label class="form-check-label" for="is_active">Pemasok aktif (dapat dipilih di modul Pengadaan)</label>
                    </div>
                </div>
            </div>

            <div class="d-flex gap-2 mt-4">
                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Simpan</button>
                <a href="<?= e(url('modules/master-data/pemasok.php')) ?>" class="btn btn-outline-secondary">Batal</a>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/../../layouts/footer.php'; ?>
