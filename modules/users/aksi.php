<?php
/**
 * MODUL : Manajemen Pengguna – aksi aktifkan/nonaktifkan & hapus
 * PEMILIK: Anggota 1
 * Hanya menerima POST dari tombol di halaman daftar pengguna.
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_ADMIN]);
require_once __DIR__ . '/_helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('modules/users/index.php');
}
verify_csrf();

$id     = (int) ($_POST['id'] ?? 0);
$action = (string) ($_POST['action'] ?? '');
$user   = users_find($id);
$me     = current_user();

if (!$user) {
    flash('danger', 'Pengguna tidak ditemukan.');
    redirect('modules/users/index.php');
}
if ($id === (int) $me['id']) {
    flash('warning', 'Anda tidak bisa menonaktifkan atau menghapus akun sendiri.');
    redirect('modules/users/index.php');
}

$isLastAdmin = $user['role_code'] === ROLE_ADMIN && $user['is_active'] && users_count_other_active_admins($id) === 0;

if ($action === 'toggle') {
    if ($user['is_active'] && $isLastAdmin) {
        flash('warning', 'Tidak bisa menonaktifkan satu-satunya admin aktif.');
        redirect('modules/users/index.php');
    }
    $newStatus = $user['is_active'] ? 0 : 1;
    $pdo->prepare('UPDATE users SET is_active = ? WHERE id = ?')->execute([$newStatus, $id]);
    log_activity('update', 'users', ($newStatus ? 'Mengaktifkan' : 'Menonaktifkan') . ' pengguna ' . $user['username'], 'users', $id);
    flash('success', 'Akun ' . $user['name'] . ' sekarang ' . ($newStatus ? 'aktif.' : 'nonaktif dan tidak bisa login.'));
    redirect('modules/users/index.php');
}

if ($action === 'delete') {
    if ($isLastAdmin) {
        flash('warning', 'Tidak bisa menghapus satu-satunya admin aktif.');
        redirect('modules/users/index.php');
    }
    try {
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
    } catch (PDOException $e) {
        // 1451 = baris dipakai oleh tabel lain (foreign key), mis. sudah punya transaksi
        if (($e->errorInfo[1] ?? null) === 1451) {
            flash('warning', 'Akun ' . $user['name'] . ' sudah tercatat di transaksi, jadi tidak bisa dihapus. Nonaktifkan akun ini saja.');
            redirect('modules/users/index.php');
        }
        throw $e;
    }
    log_activity('delete', 'users', 'Menghapus pengguna ' . $user['username'] . ' (' . $user['name'] . ')', 'users', $id);
    flash('success', 'Akun ' . $user['name'] . ' berhasil dihapus.');
    redirect('modules/users/index.php');
}

redirect('modules/users/index.php');
