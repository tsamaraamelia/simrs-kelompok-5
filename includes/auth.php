<?php
/**
 * AUTENTIKASI & HAK AKSES (milik Anggota 1)
 * ------------------------------------------------------------------
 * Di setiap halaman modul:
 *   require_login();                                         // wajib login
 *   require_role([ROLE_PETUGAS_GUDANG, ROLE_KEPALA_UNIT]);   // + batasi role
 * Admin selalu lolos pengecekan role.
 *
 * Di dalam halaman (misal menyembunyikan tombol):
 *   <?php if (has_role(ROLE_KEPALA_UNIT)): ?> ...tombol setujui... <?php endif; ?>
 */

/** Data user yang sedang login (null jika belum login). Diambil ulang dari DB sekali per request. */
function current_user(): ?array
{
    global $pdo;
    static $user = false;

    if ($user !== false) {
        return $user;
    }
    if (empty($_SESSION['user_id'])) {
        return $user = null;
    }

    $stmt = $pdo->prepare(
        'SELECT u.id, u.name, u.username, u.email, u.hospital_unit_id, u.is_active,
                r.code AS role_code, r.name AS role_name
         FROM users u JOIN roles r ON r.id = u.role_id
         WHERE u.id = ?'
    );
    $stmt->execute([$_SESSION['user_id']]);
    $row = $stmt->fetch();

    // Akun dihapus atau dinonaktifkan admin saat sedang login -> paksa keluar
    if (!$row || (int) $row['is_active'] !== 1) {
        logout_user();
        return $user = null;
    }
    return $user = $row;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function require_login(): void
{
    if (!is_logged_in()) {
        flash('warning', 'Silakan login terlebih dahulu.');
        redirect('auth/login.php');
    }
}

/** @param string|string[] $roles */
function has_role($roles): bool
{
    $user = current_user();
    if (!$user) {
        return false;
    }
    if ($user['role_code'] === ROLE_ADMIN) {
        return true;
    }
    return in_array($user['role_code'], (array) $roles, true);
}

/** @param string|string[] $roles */
function require_role($roles): void
{
    require_login();
    if (!has_role($roles)) {
        http_response_code(403);
        $pageTitle = 'Akses Ditolak';
        require __DIR__ . '/../layouts/header.php';
        echo '<div class="text-center py-5">'
            . '<i class="bi bi-shield-lock display-1 text-secondary"></i>'
            . '<h3 class="mt-3">Akses ditolak</h3>'
            . '<p class="text-muted">Role Anda tidak memiliki izin untuk membuka halaman ini.</p>'
            . '<a href="' . e(url('modules/dashboard/index.php')) . '" class="btn btn-primary">Kembali ke Dashboard</a>'
            . '</div>';
        require __DIR__ . '/../layouts/footer.php';
        exit;
    }
}

/** Dipakai halaman login. Mengembalikan pesan error, atau null jika berhasil. */
function attempt_login(string $username, string $password): ?string
{
    global $pdo;

    $stmt = $pdo->prepare('SELECT id, password_hash, is_active FROM users WHERE username = ? OR email = ?');
    $stmt->execute([$username, $username]);
    $row = $stmt->fetch();

    // Pesan sengaja dibuat sama, supaya orang tidak bisa menebak username yang terdaftar
    if (!$row || !password_verify($password, $row['password_hash'])) {
        log_activity('login_failed', 'auth', 'Login gagal untuk username: ' . $username);
        return 'Username atau password salah.';
    }
    if ((int) $row['is_active'] !== 1) {
        return 'Akun Anda nonaktif. Hubungi administrator.';
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $row['id'];
    $_SESSION['last_activity'] = time();

    // Perbarui hash jika algoritma default PHP berubah
    if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $row['id']]);
    }
    $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$row['id']]);
    log_activity('login', 'auth', 'Login berhasil', 'users', $row['id']);
    return null;
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();

    // Mulai sesi baru yang bersih (dengan ID baru) supaya pesan flash setelah logout tetap tampil
    session_start();
    session_regenerate_id(true);
}
