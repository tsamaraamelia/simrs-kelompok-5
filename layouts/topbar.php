<?php
/**
 * TOPBAR BERSAMA (milik Anggota 1)
 */
$pdo = $GLOBALS['pdo']; // aman walau di-include dari dalam fungsi (mis. require_role)
$stmt = $pdo->prepare('SELECT id, type, title, message, created_at FROM notifications WHERE user_id = ? AND is_read = 0 ORDER BY created_at DESC LIMIT 5');
$stmt->execute([$user['id']]);
$unreadList = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
$stmt->execute([$user['id']]);
$unreadCount = (int) $stmt->fetchColumn();

$notifIcons = [
    'stok_minimum' => 'bi-box-seam text-warning',
    'permintaan'   => 'bi-clipboard-check text-primary',
    'kalibrasi'    => 'bi-speedometer2 text-danger',
    'pengadaan'    => 'bi-cart text-success',
    'pemeliharaan' => 'bi-tools text-secondary',
];
?>
<header class="app-topbar">
    <button class="btn btn-link text-secondary d-lg-none me-2 p-0" type="button" data-sidebar-toggle aria-label="Buka menu">
        <i class="bi bi-list fs-3"></i>
    </button>
    <h1 class="topbar-title"><?= e($pageTitle) ?></h1>

    <div class="ms-auto d-flex align-items-center gap-3">
        <div class="dropdown">
            <button class="btn btn-link text-secondary position-relative p-1" data-bs-toggle="dropdown" aria-label="Notifikasi">
                <i class="bi bi-bell fs-5"></i>
                <?php if ($unreadCount > 0): ?>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                        <?= $unreadCount > 99 ? '99+' : $unreadCount ?>
                    </span>
                <?php endif; ?>
            </button>
            <div class="dropdown-menu dropdown-menu-end shadow-sm notif-menu">
                <h6 class="dropdown-header">Notifikasi</h6>
                <?php if (!$unreadList): ?>
                    <span class="dropdown-item-text text-muted small">Tidak ada notifikasi baru.</span>
                <?php endif; ?>
                <?php foreach ($unreadList as $n): ?>
                    <a class="dropdown-item d-flex gap-2 py-2" href="<?= e(url('modules/dashboard/notifikasi-baca.php?id=' . $n['id'])) ?>">
                        <i class="bi <?= e($notifIcons[$n['type']] ?? 'bi-info-circle text-info') ?>"></i>
                        <div class="text-wrap">
                            <div class="fw-semibold small"><?= e($n['title']) ?></div>
                            <div class="small text-muted"><?= e($n['message']) ?></div>
                            <div class="small text-muted"><?= e(format_tanggal($n['created_at'], true)) ?></div>
                        </div>
                    </a>
                <?php endforeach; ?>
                <div class="dropdown-divider"></div>
                <a class="dropdown-item text-center small" href="<?= e(url('modules/dashboard/notifikasi.php')) ?>">Lihat semua</a>
            </div>
        </div>

        <div class="dropdown">
            <button class="btn btn-link text-decoration-none text-dark d-flex align-items-center gap-2 p-0" data-bs-toggle="dropdown">
                <span class="avatar"><?= e(strtoupper(substr($user['name'], 0, 1))) ?></span>
                <span class="d-none d-md-block text-start lh-sm">
                    <span class="d-block small fw-semibold"><?= e($user['name']) ?></span>
                    <span class="d-block small text-muted"><?= e($user['role_name']) ?></span>
                </span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                <li>
                    <a class="dropdown-item" href="<?= e(url('modules/users/profil.php')) ?>">
                        <i class="bi bi-person-circle me-2"></i>Profil Saya
                    </a>
                </li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <a class="dropdown-item text-danger" href="<?= e(url('auth/logout.php?csrf_token=' . csrf_token())) ?>">
                        <i class="bi bi-box-arrow-right me-2"></i>Logout
                    </a>
                </li>
            </ul>
        </div>
    </div>
</header>