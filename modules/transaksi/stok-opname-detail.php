<?php
/** Detail & persetujuan penyesuaian stok (Anggota 3) */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_GUDANG]);
require_once __DIR__ . '/_helpers.php';

$id      = (int) ($_GET['id'] ?? 0);
$self    = 'modules/transaksi/stok-opname-detail.php?id=' . $id;
$isAdmin = current_user()['role_code'] === ROLE_ADMIN;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $lowCheck = [];
    $ok = trx_run(function () use ($pdo, $id, $action, $isAdmin, &$lowCheck) {
        if (!$isAdmin) {
            throw new RuntimeException('Hanya Admin yang bisa menyetujui penyesuaian.');
        }
        $o = trx_lock('stock_opname', $id, 'menunggu');
        if ($action === 'approve') {
            foreach (trx_all('SELECT d.*, i.name FROM stock_opname_details d JOIN items i ON i.id = d.item_id WHERE d.opname_id = ? AND d.difference <> 0 ORDER BY d.item_id', [$id]) as $d) {
                $now = trx_row('SELECT quantity FROM stock WHERE item_id = ? AND warehouse_id = ? FOR UPDATE', [$d['item_id'], $o['warehouse_id']], 'Stok tidak ditemukan.');
                if ((int) $now['quantity'] !== (int) $d['system_qty']) {
                    throw new RuntimeException("Stok {$d['name']} sudah berubah sejak dihitung. Tolak opname ini lalu hitung ulang.");
                }
                $diff = (int) $d['difference'];
                stok_catat($diff > 0 ? 'masuk' : 'keluar', 'ADJ', (int) $d['item_id'], (int) $o['warehouse_id'], abs($diff), [
                    'notes' => mb_substr("Opname {$o['opname_no']}: {$d['notes']}", 0, 255), 'ref_type' => 'opname', 'ref_id' => $id,
                ]);
                if ($diff < 0) { $lowCheck[] = [(int) $d['item_id'], (int) $o['warehouse_id']]; }
            }
            $pdo->prepare("UPDATE stock_opname SET status = 'disetujui', approved_by = ?, approved_at = NOW() WHERE id = ?")->execute([current_user()['id'], $id]);
            log_activity('approve', 'transaksi', "Menyetujui penyesuaian {$o['opname_no']}", 'stock_opname', $id);
        } elseif ($action === 'reject') {
            $reason = trx_text('reason', 150, true, 'Alasan penolakan');
            $pdo->prepare("UPDATE stock_opname SET status = 'ditolak', reject_reason = ? WHERE id = ?")->execute([$reason, $id]);
            log_activity('reject', 'transaksi', "Menolak {$o['opname_no']}: {$reason}", 'stock_opname', $id);
        } else {
            throw new RuntimeException('Aksi tidak diizinkan.');
        }
        flash('success', 'Stok opname diperbarui.');
    });
    if ($ok) {
        foreach ($lowCheck as [$itemId, $whId]) { notify_low_stock($itemId, $whId); }
    }
    redirect($self);
}

$rows = trx_all('SELECT o.*, w.name AS warehouse_name, c.name AS creator, a.name AS approver FROM stock_opname o JOIN warehouses w ON w.id = o.warehouse_id
    JOIN users c ON c.id = o.created_by LEFT JOIN users a ON a.id = o.approved_by WHERE o.id = ?', [$id]);
if (!$rows) {
    flash('warning', 'Data opname tidak ditemukan.');
    redirect('modules/transaksi/stok-opname.php');
}
$o = $rows[0];
$details = trx_all('SELECT d.*, i.item_code, i.name FROM stock_opname_details d JOIN items i ON i.id = d.item_id WHERE d.opname_id = ? ORDER BY i.name', [$id]);

$pageTitle = 'Detail Stok Opname';
require __DIR__ . '/../../layouts/header.php';
trx_print_style();
?>
<div class="d-flex gap-2 mb-3">
    <a href="<?= e(url('modules/transaksi/stok-opname.php')) ?>" class="btn btn-outline-secondary btn-sm">Kembali</a>
    <button type="button" class="btn btn-outline-primary btn-sm ms-auto" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak</button>
</div>
<div class="card mb-3" id="bukti">
    <div class="card-header d-flex gap-2 align-items-center"><code><?= e($o['opname_no']) ?></code> <?= trx_badge($o['status']) ?></div>
    <div class="card-body">
        <p class="mb-1"><strong><?= e($o['warehouse_name']) ?></strong> &middot; <?= e(format_tanggal($o['opname_date'])) ?></p>
        <p class="mb-0">Petugas: <?= e($o['creator']) ?> &middot; Disetujui: <?= e($o['approver'] ?: '-') ?> &middot; Catatan: <?= e($o['notes'] ?: '-') ?></p>
        <?php if ($o['reject_reason']): ?><div class="alert alert-danger mt-3 mb-0">Ditolak: <?= e($o['reject_reason']) ?></div><?php endif; ?>
    </div>
    <div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>Barang</th><th class="text-end">Sistem</th><th class="text-end">Fisik</th><th class="text-end">Selisih</th><th>Keterangan</th></tr></thead>
        <tbody><?php foreach ($details as $d): $diff = (int) $d['difference']; ?>
            <tr><td><?= e($d['item_code'] . ' - ' . $d['name']) ?></td><td class="text-end"><?= (int) $d['system_qty'] ?></td><td class="text-end"><?= (int) $d['physical_qty'] ?></td>
                <td class="text-end fw-bold <?= $diff < 0 ? 'text-danger' : ($diff > 0 ? 'text-success' : '') ?>"><?= $diff > 0 ? '+' . $diff : $diff ?></td><td><?= e($d['notes'] ?: '-') ?></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
</div>
<?php if ($o['status'] === 'menunggu' && $isAdmin): ?>
    <form method="post" class="mb-3" data-confirm="Stok sistem disesuaikan dengan stok fisik." data-confirm-title="Setujui penyesuaian?" data-confirm-ok="Setujui" data-confirm-variant="success">
        <?= csrf_field() ?><button type="submit" name="action" value="approve" class="btn btn-success">Setujui Penyesuaian</button></form>
    <form method="post" class="row g-2" data-confirm="Hasil opname akan ditolak." data-confirm-title="Tolak opname?" data-confirm-ok="Tolak">
        <?= csrf_field() ?><div class="col-md-9"><input type="text" name="reason" class="form-control" maxlength="150" placeholder="Alasan penolakan" required></div>
        <div class="col-md-3 d-grid"><button type="submit" name="action" value="reject" class="btn btn-outline-danger">Tolak</button></div></form>
<?php elseif ($o['status'] === 'menunggu'): ?>
    <div class="alert alert-info">Menunggu persetujuan Admin.</div>
<?php endif; ?>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
