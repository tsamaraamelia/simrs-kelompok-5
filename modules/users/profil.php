<?php
/**
 * MODUL : Profil Saya – lihat akun, ubah nama/email, ganti password
 * PEMILIK: Anggota 1
 * Bisa dibuka SEMUA role (bukan hanya admin). Dibuka dari menu avatar di topbar.
 * Username, role, dan status hanya bisa diubah admin lewat Manajemen Pengguna.
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_login();
require_once __DIR__ . '/_helpers.php';

$me      = current_user();
$account = users_find((int) $me['id']);

$profile = ['name' => $account['name'], 'email' => $account['email']];
$profileErrors  = [];
$passwordErrors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    // ---- Ubah nama & email ----
    if ($action === 'profile') {
        $profile['name']  = trim((string) ($_POST['name'] ?? ''));
        $profile['email'] = strtolower(trim((string) ($_POST['email'] ?? '')));

        if ($profile['name'] === '' || mb_strlen($profile['name']) > 100) {
            $profileErrors['name'] = 'Nama wajib diisi (maksimal 100 karakter).';
        }
        if (!filter_var($profile['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($profile['email']) > 100) {
            $profileErrors['email'] = 'Format email tidak valid.';
        } else {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?');
            $stmt->execute([$profile['email'], $me['id']]);
            if ($stmt->fetchColumn()) {
                $profileErrors['email'] = 'Email sudah dipakai akun lain.';
            }
        }

        if (!$profileErrors) {
            $pdo->prepare('UPDATE users SET name = ?, email = ? WHERE id = ?')
                ->execute([$profile['name'], $profile['email'], $me['id']]);
            log_activity('update', 'users', 'Mengubah profil sendiri', 'users', $me['id']);
            flash('success', 'Profil berhasil diperbarui.');
            redirect('modules/users/profil.php');
        }
    }

    // ---- Ganti password ----
    if ($action === 'password') {
        $current = (string) ($_POST['current_password'] ?? '');
        $new     = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['new_password_confirm'] ?? '');

        if (!password_verify($current, $account['password_hash'])) {
            $passwordErrors['current_password'] = 'Password saat ini salah.';
        }
        if (strlen($new) < 8) {
            $passwordErrors['new_password'] = 'Password baru minimal 8 karakter.';
        } elseif (!preg_match('/[A-Za-z]/', $new) || !preg_match('/\d/', $new)) {
            $passwordErrors['new_password'] = 'Password baru harus mengandung huruf dan angka.';
        } elseif ($new === $current) {
            $passwordErrors['new_password'] = 'Password baru tidak boleh sama dengan password saat ini.';
        } elseif ($new !== $confirm) {
            $passwordErrors['new_password_confirm'] = 'Konfirmasi password tidak sama.';
        }

        if (!$passwordErrors) {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), $me['id']]);
            session_regenerate_id(true);
            log_activity('update', 'users', 'Mengganti password sendiri', 'users', $me['id']);
            flash('success', 'Password berhasil diganti. Gunakan password baru saat login berikutnya.');
            redirect('modules/users/profil.php');
        }
    }
}

// Nama unit untuk Kepala Unit (jika tabel unit Anggota 2 sudah ada)
$unitLabel = null;
if ($account['hospital_unit_id']) {
    foreach (users_get_hospital_units() as $hu) {
        if ((int) $hu['id'] === (int) $account['hospital_unit_id']) {
            $unitLabel = $hu['label'];
        }
    }
}

$invalid  = static fn(array $errs, string $f): string => isset($errs[$f]) ? ' is-invalid' : '';
$feedback = static fn(array $errs, string $f): string => isset($errs[$f]) ? '<div class="invalid-feedback">' . e($errs[$f]) . '</div>' : '';

$pageTitle = 'Profil Saya';
require __DIR__ . '/../../layouts/header.php';
?>

<div class="row g-3">
    <!-- Ringkasan akun -->
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-body text-center">
                <span class="avatar mx-auto mb-3" style="width:72px;height:72px;font-size:1.8rem">
                    <?= e(strtoupper(substr($account['name'], 0, 1))) ?>
                </span>
                <h2 class="h5 mb-1"><?= e($account['name']) ?></h2>
                <p class="text-muted mb-3"><?= e($account['role_name']) ?></p>
            </div>
            <ul class="list-group list-group-flush small">
                <li class="list-group-item d-flex justify-content-between">
                    <span class="text-muted">Username</span><span><?= e($account['username']) ?></span>
                </li>
                <li class="list-group-item d-flex justify-content-between">
                    <span class="text-muted">Email</span><span class="text-break text-end ms-3"><?= e($account['email']) ?></span>
                </li>
                <?php if ($unitLabel): ?>
                    <li class="list-group-item d-flex justify-content-between">
                        <span class="text-muted">Unit</span><span><?= e($unitLabel) ?></span>
                    </li>
                <?php endif; ?>
                <li class="list-group-item d-flex justify-content-between">
                    <span class="text-muted">Login terakhir</span><span><?= e(format_tanggal($account['last_login_at'], true)) ?></span>
                </li>
                <li class="list-group-item d-flex justify-content-between">
                    <span class="text-muted">Terdaftar sejak</span><span><?= e(format_tanggal($account['created_at'])) ?></span>
                </li>
            </ul>
            <div class="card-body small text-muted">
                Username dan role hanya bisa diubah oleh Admin.
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <!-- Ubah profil -->
        <div class="card mb-3">
            <div class="card-header">Ubah Profil</div>
            <div class="card-body">
                <form method="post" novalidate>
                    <?= csrf_field() ?>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="name">Nama lengkap</label>
                            <input type="text" id="name" name="name" maxlength="100" class="form-control<?= $invalid($profileErrors, 'name') ?>" value="<?= e($profile['name']) ?>">
                            <?= $feedback($profileErrors, 'name') ?>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="email">Email</label>
                            <input type="email" id="email" name="email" maxlength="100" class="form-control<?= $invalid($profileErrors, 'email') ?>" value="<?= e($profile['email']) ?>">
                            <?= $feedback($profileErrors, 'email') ?>
                        </div>
                    </div>
                    <button type="submit" name="action" value="profile" class="btn btn-primary mt-3">
                        <i class="bi bi-save me-1"></i>Simpan Profil
                    </button>
                </form>
            </div>
        </div>

        <!-- Ganti password -->
        <div class="card">
            <div class="card-header">Ganti Password</div>
            <div class="card-body">
                <form method="post" novalidate>
                    <?= csrf_field() ?>
                    <div class="row g-3">
                        <div class="col-md-12">
                            <label class="form-label" for="current_password">Password saat ini</label>
                            <div class="input-group has-validation" style="max-width: 420px">
                                <input type="password" id="current_password" name="current_password" class="form-control<?= $invalid($passwordErrors, 'current_password') ?>" autocomplete="current-password">
                                <button class="btn btn-outline-secondary" type="button" data-toggle-password="#current_password"><i class="bi bi-eye"></i></button>
                                <?= $feedback($passwordErrors, 'current_password') ?>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="new_password">Password baru</label>
                            <div class="input-group has-validation">
                                <input type="password" id="new_password" name="new_password" class="form-control<?= $invalid($passwordErrors, 'new_password') ?>" autocomplete="new-password">
                                <button class="btn btn-outline-secondary" type="button" data-toggle-password="#new_password"><i class="bi bi-eye"></i></button>
                                <?= $feedback($passwordErrors, 'new_password') ?>
                            </div>
                            <div class="form-text">Minimal 8 karakter, berisi huruf dan angka.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="new_password_confirm">Ulangi password baru</label>
                            <input type="password" id="new_password_confirm" name="new_password_confirm" class="form-control<?= $invalid($passwordErrors, 'new_password_confirm') ?>" autocomplete="new-password">
                            <?= $feedback($passwordErrors, 'new_password_confirm') ?>
                        </div>
                    </div>
                    <button type="submit" name="action" value="password" class="btn btn-primary mt-3">
                        <i class="bi bi-key me-1"></i>Ganti Password
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../../layouts/footer.php'; ?>
