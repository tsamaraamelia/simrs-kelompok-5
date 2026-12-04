<?php
/**
 * MODUL : Manajemen Pengguna – tambah & edit pengguna
 * PEMILIK: Anggota 1
 * form.php        -> tambah pengguna baru
 * form.php?id=5   -> edit pengguna id 5
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_ADMIN]);
require_once __DIR__ . '/_helpers.php';

$id     = (int) ($_GET['id'] ?? 0);
$isEdit = $id > 0;
$me     = current_user();
$isSelf = $isEdit && $id === (int) $me['id'];

$existing = $isEdit ? users_find($id) : null;
if ($isEdit && !$existing) {
    flash('danger', 'Pengguna tidak ditemukan.');
    redirect('modules/users/index.php');
}

$roles         = users_get_roles();
$roleIds       = array_map('intval', array_column($roles, 'id'));
$roleCodeById  = array_column($roles, 'code', 'id');
$hospitalUnits = users_get_hospital_units();
$unitIds       = array_map('intval', array_column($hospitalUnits, 'id'));

$data = [
    'name'             => $existing['name'] ?? '',
    'username'         => $existing['username'] ?? '',
    'email'            => $existing['email'] ?? '',
    'role_id'          => (int) ($existing['role_id'] ?? 0),
    'hospital_unit_id' => $existing['hospital_unit_id'] ?? null,
    'is_active'        => (int) ($existing['is_active'] ?? 1),
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $data['name']     = trim((string) ($_POST['name'] ?? ''));
    $data['username'] = strtolower(trim((string) ($_POST['username'] ?? '')));
    $data['email']    = strtolower(trim((string) ($_POST['email'] ?? '')));
    $data['role_id']  = (int) ($_POST['role_id'] ?? 0);
    $data['is_active'] = isset($_POST['is_active']) ? 1 : 0;
    $unitInput = (int) ($_POST['hospital_unit_id'] ?? 0);
    $password  = (string) ($_POST['password'] ?? '');
    $password2 = (string) ($_POST['password_confirm'] ?? '');

    // Admin tidak boleh mengubah role & status akunnya sendiri (supaya tidak terkunci)
    if ($isSelf) {
        $data['role_id']   = (int) $existing['role_id'];
        $data['is_active'] = 1;
    }

    // ---- Validasi ----
    if ($data['name'] === '' || mb_strlen($data['name']) > 100) {
        $errors['name'] = 'Nama wajib diisi (maksimal 100 karakter).';
    }
    if (!preg_match('/^[a-z0-9._]{3,50}$/', $data['username'])) {
        $errors['username'] = 'Username 3–50 karakter, hanya huruf kecil, angka, titik, dan garis bawah.';
    }
    if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($data['email']) > 100) {
        $errors['email'] = 'Format email tidak valid.';
    }
    if (!in_array($data['role_id'], $roleIds, true)) {
        $errors['role_id'] = 'Pilih role.';
    }

    // Unit hanya relevan untuk Kepala Unit
    $isKepalaUnit = ($roleCodeById[$data['role_id']] ?? '') === ROLE_KEPALA_UNIT;
    $data['hospital_unit_id'] = null;
    if ($isKepalaUnit && $hospitalUnits) {
        if (!in_array($unitInput, $unitIds, true)) {
            $errors['hospital_unit_id'] = 'Kepala Unit wajib memilih unit yang dipimpin.';
        } else {
            $data['hospital_unit_id'] = $unitInput;
        }
    }

    // Password: wajib saat tambah, opsional saat edit (kosong = tidak diubah)
    if (!$isEdit || $password !== '') {
        if (strlen($password) < 8) {
            $errors['password'] = 'Password minimal 8 karakter.';
        } elseif (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
            $errors['password'] = 'Password harus mengandung huruf dan angka.';
        } elseif ($password !== $password2) {
            $errors['password_confirm'] = 'Konfirmasi password tidak sama.';
        }
    }

    // Username & email harus unik
    if (!isset($errors['username'])) {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = ? AND id <> ?');
        $stmt->execute([$data['username'], $id]);
        if ($stmt->fetchColumn()) {
            $errors['username'] = 'Username sudah dipakai.';
        }
    }
    if (!isset($errors['email'])) {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?');
        $stmt->execute([$data['email'], $id]);
        if ($stmt->fetchColumn()) {
            $errors['email'] = 'Email sudah dipakai.';
        }
    }

    // Jangan sampai sistem kehilangan admin aktif terakhir
    if ($isEdit && !$errors && $existing['role_code'] === ROLE_ADMIN && $existing['is_active']) {
        $stillAdmin = ($roleCodeById[$data['role_id']] ?? '') === ROLE_ADMIN && $data['is_active'];
        if (!$stillAdmin && users_count_other_active_admins($id) === 0) {
            $errors['role_id'] = 'Ini satu-satunya admin aktif. Buat admin lain dulu sebelum mengubah role/status akun ini.';
        }
    }

    // ---- Simpan ----
    if (!$errors) {
        if ($isEdit) {
            $sql = 'UPDATE users SET name = ?, username = ?, email = ?, role_id = ?, hospital_unit_id = ?, is_active = ?';
            $params = [$data['name'], $data['username'], $data['email'], $data['role_id'], $data['hospital_unit_id'], $data['is_active']];
            if ($password !== '') {
                $sql .= ', password_hash = ?';
                $params[] = password_hash($password, PASSWORD_DEFAULT);
            }
            $sql .= ' WHERE id = ?';
            $params[] = $id;
            $pdo->prepare($sql)->execute($params);

            $desc = 'Mengubah pengguna ' . $data['username'] . ($password !== '' ? ' (termasuk reset password)' : '');
            log_activity('update', 'users', $desc, 'users', $id);
            flash('success', 'Data pengguna ' . $data['name'] . ' berhasil diperbarui.');
        } else {
            $pdo->prepare(
                'INSERT INTO users (name, username, email, password_hash, role_id, hospital_unit_id, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $data['name'], $data['username'], $data['email'], password_hash($password, PASSWORD_DEFAULT),
                $data['role_id'], $data['hospital_unit_id'], $data['is_active'],
            ]);
            $newId = (int) $pdo->lastInsertId();
            log_activity('create', 'users', 'Menambah pengguna ' . $data['username'], 'users', $newId);
            flash('success', 'Pengguna ' . $data['name'] . ' berhasil ditambahkan.');
        }
        redirect('modules/users/index.php');
    }
}

/** Kelas & pesan error per field */
$invalid = static fn(string $f): string => isset($errors[$f]) ? ' is-invalid' : '';
$feedback = static fn(string $f): string => isset($errors[$f]) ? '<div class="invalid-feedback">' . e($errors[$f]) . '</div>' : '';

$kepalaUnitRoleId = (int) (array_search(ROLE_KEPALA_UNIT, $roleCodeById, true) ?: 0);

$pageTitle = $isEdit ? 'Edit Pengguna' : 'Tambah Pengguna';
require __DIR__ . '/../../layouts/header.php';
?>

<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb small mb-0">
        <li class="breadcrumb-item"><a href="<?= e(url('modules/users/index.php')) ?>">Manajemen Pengguna</a></li>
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
                <div class="col-md-6">
                    <label class="form-label" for="name">Nama lengkap <span class="text-danger">*</span></label>
                    <input type="text" id="name" name="name" maxlength="100" class="form-control<?= $invalid('name') ?>" value="<?= e($data['name']) ?>" required>
                    <?= $feedback('name') ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="username">Username <span class="text-danger">*</span></label>
                    <input type="text" id="username" name="username" maxlength="50" class="form-control<?= $invalid('username') ?>" value="<?= e($data['username']) ?>" required autocomplete="off">
                    <?= $feedback('username') ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="email">Email <span class="text-danger">*</span></label>
                    <input type="email" id="email" name="email" maxlength="100" class="form-control<?= $invalid('email') ?>" value="<?= e($data['email']) ?>" required>
                    <?= $feedback('email') ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="role_id">Role <span class="text-danger">*</span></label>
                    <select id="role_id" name="role_id" class="form-select<?= $invalid('role_id') ?>" <?= $isSelf ? 'disabled' : '' ?> required>
                        <option value="">Pilih role</option>
                        <?php foreach ($roles as $r): ?>
                            <option value="<?= (int) $r['id'] ?>" <?= $data['role_id'] === (int) $r['id'] ? 'selected' : '' ?>><?= e($r['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $feedback('role_id') ?>
                    <?php if ($isSelf): ?><div class="form-text">Role akun sendiri tidak bisa diubah.</div><?php endif; ?>
                </div>

                <div class="col-md-6" id="unitField">
                    <label class="form-label" for="hospital_unit_id">Unit yang dipimpin <span class="text-danger">*</span></label>
                    <?php if ($hospitalUnits): ?>
                        <select id="hospital_unit_id" name="hospital_unit_id" class="form-select<?= $invalid('hospital_unit_id') ?>">
                            <option value="">Pilih unit</option>
                            <?php foreach ($hospitalUnits as $hu): ?>
                                <option value="<?= (int) $hu['id'] ?>" <?= (int) $data['hospital_unit_id'] === (int) $hu['id'] ? 'selected' : '' ?>><?= e($hu['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?= $feedback('hospital_unit_id') ?>
                    <?php else: ?>
                        <input type="text" class="form-control" value="Data unit belum tersedia (modul Anggota 2)" disabled>
                    <?php endif; ?>
                </div>

                <div class="col-12"><hr class="my-1"></div>

                <div class="col-md-6">
                    <label class="form-label" for="password">
                        Password <?= $isEdit ? '' : '<span class="text-danger">*</span>' ?>
                    </label>
                    <div class="input-group has-validation">
                        <input type="password" id="password" name="password" class="form-control<?= $invalid('password') ?>" autocomplete="new-password">
                        <button class="btn btn-outline-secondary" type="button" data-toggle-password="#password"><i class="bi bi-eye"></i></button>
                        <?= $feedback('password') ?>
                    </div>
                    <div class="form-text">
                        <?= $isEdit ? 'Kosongkan jika tidak ingin mengubah password. ' : '' ?>Minimal 8 karakter, berisi huruf dan angka.
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="password_confirm">Ulangi password</label>
                    <input type="password" id="password_confirm" name="password_confirm" class="form-control<?= $invalid('password_confirm') ?>" autocomplete="new-password">
                    <?= $feedback('password_confirm') ?>
                </div>

                <div class="col-12">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1"
                            <?= $data['is_active'] ? 'checked' : '' ?> <?= $isSelf ? 'disabled' : '' ?>>
                        <label class="form-check-label" for="is_active">Akun aktif (bisa login)</label>
                    </div>
                </div>
            </div>

            <div class="d-flex gap-2 mt-4">
                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Simpan</button>
                <a href="<?= e(url('modules/users/index.php')) ?>" class="btn btn-outline-secondary">Batal</a>
            </div>
        </form>
    </div>
</div>

<?php
// Tampilkan pilihan unit hanya jika role = Kepala Unit
$pageScripts = '<script>
(function () {
    var role = document.getElementById("role_id");
    var field = document.getElementById("unitField");
    var kepalaUnitId = "' . $kepalaUnitRoleId . '";
    function sync() { field.style.display = role.value === kepalaUnitId ? "" : "none"; }
    role.addEventListener("change", sync);
    sync();
})();
</script>';
require __DIR__ . '/../../layouts/footer.php';
