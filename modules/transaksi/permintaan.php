<?php
/** Daftar & riwayat permintaan barang (Anggota 3) */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_GUDANG, ROLE_KEPALA_UNIT]);
require_once __DIR__ . '/_helpers.php';

$status = (string) ($_GET['status'] ?? '');
$from = 'FROM requests rq JOIN hospital_units hu ON hu.id = rq.hospital_unit_id JOIN users u ON u.id = rq.created_by WHERE 1=1';
$params = [];
if (current_user()['role_code'] === ROLE_KEPALA_UNIT) { // hanya melihat unitnya sendiri
    $from .= ' AND rq.hospital_unit_id = ?';
    $params[] = (int) current_user()['hospital_unit_id'];
}
$statuses = ['menunggu', 'disetujui', 'ditolak', 'diproses', 'selesai'];
if (in_array($status, $statuses, true)) {
    $from .= ' AND rq.status = ?';
    $params[] = $status;
}
[$page, $pages, $total, $limit] = trx_paginate($from, $params);
$rows = trx_all("SELECT rq.*, hu.unit_name, u.name AS requester {$from} ORDER BY rq.id DESC {$limit}", $params);

$pageTitle = 'Permintaan Barang';
require __DIR__ . '/../../layouts/header.php';
?>
<div class="card">
    <div class="card-header d-flex flex-wrap align-items-center gap-2">
        <span>Permintaan Barang <span class="badge text-bg-light ms-1"><?= $total ?></span></span>
        <?php if (has_role(ROLE_KEPALA_UNIT)): ?>
            <a href="<?= e(url('modules/transaksi/permintaan-form.php')) ?>" class="btn btn-primary btn-sm ms-auto"><i class="bi bi-plus-lg me-1"></i>Ajukan Permintaan</a>
        <?php endif; ?>
    </div>
    <div class="card-body border-bottom">
        <form method="get" class="d-flex gap-2">
            <select name="status" class="form-select"><option value="">Semua status</option>
                <?php foreach ($statuses as $s): ?><option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option><?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-outline-primary">Tampilkan</button>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>No.</th><th>Tanggal</th><th>Unit</th><th>Tujuan penggunaan</th><th>Pengaju</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php if (!$rows): ?><tr><td colspan="7" class="text-center text-muted py-4">Belum ada permintaan.</td></tr><?php endif; ?>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td class="text-nowrap"><code><?= e($r['request_no']) ?></code></td>
                    <td class="text-nowrap"><?= e(format_tanggal($r['request_date'])) ?></td>
                    <td><?= e($r['unit_name']) ?></td><td><?= e($r['purpose']) ?></td><td><?= e($r['requester']) ?></td>
                    <td><?= trx_badge($r['status']) ?></td>
                    <td><a class="btn btn-sm btn-outline-primary" href="<?= e(url('modules/transaksi/permintaan-detail.php?id=' . (int) $r['id'])) ?>"><i class="bi bi-eye"></i></a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php md_render_pagination($page, $pages, $total, trx_page_url('permintaan.php')); ?>
</div>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
