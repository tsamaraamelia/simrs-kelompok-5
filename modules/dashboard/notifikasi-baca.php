<?php
/**
 * Menandai satu notifikasi sudah dibaca, lalu membuka link tujuannya.
 * PEMILIK: Anggota 1
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_login();

$id = (int) ($_GET['id'] ?? 0);
$user = current_user();

$stmt = $pdo->prepare('SELECT link FROM notifications WHERE id = ? AND user_id = ?');
$stmt->execute([$id, $user['id']]);
$notif = $stmt->fetch();

if (!$notif) {
    redirect('modules/dashboard/notifikasi.php');
}

$pdo->prepare('UPDATE notifications SET is_read = 1, read_at = NOW() WHERE id = ?')->execute([$id]);

// Hanya izinkan link internal (cegah redirect ke situs luar)
$link = (string) $notif['link'];
if ($link === '' || preg_match('#^([a-z][a-z0-9+.-]*:|//|\\\\)#i', $link)) {
    redirect('modules/dashboard/notifikasi.php');
}
redirect($link);
