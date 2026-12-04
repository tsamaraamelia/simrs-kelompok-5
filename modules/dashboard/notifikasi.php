<?php
/**
 * Daftar semua notifikasi milik user yang login.
 * PEMILIK: Anggota 1 (versi dasar: silakan tambah filter & pagination)
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_login();

$user = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'read_all') {
    verify_csrf();
    $pdo->prepare('UPDATE notifications SET is_read = 1, read_at = NOW() WHERE user_id = ? AND is_read = 0')
        ->execute([$user['id']]);
    flash('success', 'Semua notifikasi ditandai sudah dibaca.');
    redirect('modules/dashboard/notifikasi.php');
}

$stmt = $pdo->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 100');
$stmt->execute([$user['id']]);
$notifications = $stmt->fetchAll();

$pageTitle = 'Notifikasi';
require __DIR__ . '/../../layouts/header.php';
?>

<div class="card">
    <div class="card-header d-flex align-items-center">
        <span>Notifikasi</span>
        <form method="post" class="ms-auto">
            <?= csrf_field() ?>
            <button class="btn btn-sm btn-outline-primary" name="action" value="read_all">Tandai semua dibaca</button>
        </form>
    </div>
    <div class="list-group list-group-flush">
        <?php if (!$notifications): ?>
            <div class="list-group-item text-muted text-center py-4">Belum ada notifikasi.</div>
        <?php endif; ?>
        <?php foreach ($notifications as $n): ?>
            <a href="<?= e(url('modules/dashboard/notifikasi-baca.php?id=' . $n['id'])) ?>"
               class="list-group-item list-group-item-action <?= $n['is_read'] ? '' : 'bg-primary-subtle' ?>">
                <div class="d-flex justify-content-between">
                    <strong class="small"><?= e($n['title']) ?></strong>
                    <span class="small text-muted"><?= e(format_tanggal($n['created_at'], true)) ?></span>
                </div>
                <div class="small text-muted"><?= e($n['message']) ?></div>
            </a>
        <?php endforeach; ?>
    </div>
</div>

<?php require __DIR__ . '/../../layouts/footer.php'; ?>
