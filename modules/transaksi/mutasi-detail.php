<?php
/** Persetujuan (Admin) dan penerimaan mutasi (Anggota 3) */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_GUDANG]);
require_once __DIR__ . '/_helpers.php';

$id      = (int) ($_GET['id'] ?? 0);
$self    = 'modules/transaksi/mutasi-detail.php?id=' . $id;
$isAdmin = current_user()['role_code'] === ROLE_ADMIN;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $lowCheck = [];
    $ok = trx_run(function () use ($pdo, $id, $action, $isAdmin, &$lowCheck) {
        $me = current_user()['id'];
        $set = static function (string $sql, array $params) use ($pdo, $id) {
            $pdo->prepare("UPDATE stock_transfers SET {$sql} WHERE id = ?")->execute(array_merge($params, [$id]));
        };
        $details = trx_all('SELECT item_id, quantity FROM stock_transfer_details WHERE transfer_id = ? ORDER BY item_id', [$id]);
        $move = static function (string $type, int $whId, array $m, array $extra = []) use ($id, $details) {
            foreach ($details as $d) {
                stok_catat($type, $type === 'masuk' ? 'BTL' : 'MTX', (int) $d['item_id'], $whId, (int) $d['quantity'],
                    ['notes' => 'Mutasi ' . $m['transfer_no'], 'ref_type' => 'transfer', 'ref_id' => $id] + $extra);
            }
        };

        if ($action === 'approve' && $isAdmin) {
            $m = trx_lock('stock_transfers', $id, 'menunggu');
            $move('mutasi_keluar', (int) $m['from_warehouse_id'], $m);
            foreach ($details as $d) { $lowCheck[] = [(int) $d['item_id'], (int) $m['from_warehouse_id']]; }
            $set("status = 'dikirim', approved_by = ?, approved_at = NOW()", [$me]);
            log_activity('approve', 'transaksi', "Menyetujui mutasi {$m['transfer_no']}", 'stock_transfers', $id);
        } elseif ($action === 'reject' && $isAdmin) {
            $m = trx_lock('stock_transfers', $id, 'menunggu');
            $reason = trx_text('reason', 150, true, 'Alasan penolakan');
            $set("status = 'ditolak', reject_reason = ?", [$reason]);
            log_activity('reject', 'transaksi', "Menolak mutasi {$m['transfer_no']}: {$reason}", 'stock_transfers', $id);
        } elseif ($action === 'receive') {
            $m = trx_lock('stock_transfers', $id, 'dikirim');
            $move('mutasi_masuk', (int) $m['to_warehouse_id'], $m);
            $set("status = 'diterima', received_by = ?, received_at = NOW()", [$me]);
            log_activity('update', 'transaksi', "Menerima mutasi {$m['transfer_no']}", 'stock_transfers', $id);
        } elseif ($action === 'cancel' && $isAdmin) {
            $m = trx_lock('stock_transfers', $id, 'dikirim'); // belum diterima: stok kembali ke gudang asal
            $reason = trx_text('reason', 150, true, 'Alasan pembatalan');
            $move('masuk', (int) $m['from_warehouse_id'], $m);
            $set("status = 'dibatalkan', reject_reason = ?", [$reason]);
            log_activity('cancel', 'transaksi', "Membatalkan mutasi {$m['transfer_no']}: {$reason}", 'stock_transfers', $id);
        } else {
            throw new RuntimeException('Aksi tidak diizinkan.');
        }
        flash('success', 'Mutasi diperbarui.');
    });
    if ($ok) {
        foreach ($lowCheck as [$itemId, $whId]) { notify_low_stock($itemId, $whId); }
    }
    redirect($self);
}

$rows = trx_all('SELECT m.*, a.name AS from_name, b.name AS to_name, c.name AS creator, p.name AS approver, r.name AS receiver
    FROM stock_transfers m JOIN warehouses a ON a.id = m.from_warehouse_id JOIN warehouses b ON b.id = m.to_warehouse_id
    JOIN users c ON c.id = m.created_by LEFT JOIN users p ON p.id = m.approved_by LEFT JOIN users r ON r.id = m.received_by WHERE m.id = ?', [$id]);
if (!$rows) {
    flash('warning', 'Mutasi tidak ditemukan.');
    redirect('modules/transaksi/mutasi.php');
}
$m = $rows[0];
$details = trx_all('SELECT d.quantity, i.item_code, i.name, um.name AS uom FROM stock_transfer_details d
    JOIN items i ON i.id = d.item_id JOIN units_of_measure um ON um.id = i.unit_id WHERE d.transfer_id = ?', [$id]);

$pageTitle = 'Detail Mutasi';
require __DIR__ . '/../../layouts/header.php';
trx_print_style();
?>
<div class="d-flex gap-2 mb-3">
    <a href="<?= e(url('modules/transaksi/mutasi.php')) ?>" class="btn btn-outline-secondary btn-sm">Kembali</a>
    <button type="button" class="btn btn-outline-primary btn-sm ms-auto" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak</button>
</div>
<div class="card mb-3" id="bukti">
    <div class="card-header d-flex gap-2 align-items-center"><code><?= e($m['transfer_no']) ?></code> <?= trx_badge($m['status']) ?></div>
    <div class="card-body">
        <p class="mb-1"><strong><?= e($m['from_name']) ?></strong> <i class="bi bi-arrow-right mx-1"></i> <strong><?= e($m['to_name']) ?></strong></p>
        <p class="mb-1">Tanggal: <?= e(format_tanggal($m['transfer_date'])) ?> &middot; Dibuat: <?= e($m['creator']) ?></p>
        <p class="mb-1">Disetujui: <?= e($m['approver'] ?: '-') ?> &middot; Diterima: <?= e($m['receiver'] ?: '-') ?></p>
        <p class="mb-0">Keterangan: <?= e($m['notes'] ?: '-') ?></p>
        <?php if ($m['reject_reason']): ?><div class="alert alert-danger mt-3 mb-0"><?= e($m['reject_reason']) ?></div><?php endif; ?>
    </div>
    <div class="table-responsive"><table class="table mb-0"><thead><tr><th>Barang</th><th class="text-end">Jumlah</th></tr></thead>
        <tbody><?php foreach ($details as $d): ?><tr><td><?= e($d['item_code'] . ' - ' . $d['name']) ?></td><td class="text-end"><?= (int) $d['quantity'] ?> <?= e($d['uom']) ?></td></tr><?php endforeach; ?></tbody></table></div>
</div>
<?php if ($m['status'] === 'menunggu' && $isAdmin): ?>
    <form method="post" class="mb-3" data-confirm="Stok gudang asal akan berkurang." data-confirm-title="Setujui mutasi?" data-confirm-ok="Setujui" data-confirm-variant="success">
        <?= csrf_field() ?><button type="submit" name="action" value="approve" class="btn btn-success">Setujui &amp; Kirim</button></form>
    <form method="post" class="row g-2" data-confirm="Mutasi akan ditolak." data-confirm-title="Tolak mutasi?" data-confirm-ok="Tolak">
        <?= csrf_field() ?><div class="col-md-9"><input type="text" name="reason" class="form-control" maxlength="150" placeholder="Alasan penolakan" required></div>
        <div class="col-md-3 d-grid"><button type="submit" name="action" value="reject" class="btn btn-outline-danger">Tolak</button></div></form>
<?php elseif ($m['status'] === 'menunggu'): ?>
    <div class="alert alert-info">Menunggu persetujuan Admin.</div>
<?php elseif ($m['status'] === 'dikirim'): ?>
    <form method="post" class="mb-3" data-confirm="Stok gudang tujuan akan bertambah." data-confirm-title="Terima barang?" data-confirm-ok="Terima" data-confirm-variant="success">
        <?= csrf_field() ?><button type="submit" name="action" value="receive" class="btn btn-success">Konfirmasi Diterima di Gudang Tujuan</button></form>
    <?php if ($isAdmin): ?>
    <form method="post" class="row g-2" data-confirm="Stok dikembalikan ke gudang asal." data-confirm-title="Batalkan mutasi?" data-confirm-ok="Batalkan mutasi" data-confirm-variant="warning">
        <?= csrf_field() ?><div class="col-md-9"><input type="text" name="reason" class="form-control" maxlength="150" placeholder="Alasan pembatalan" required></div>
        <div class="col-md-3 d-grid"><button type="submit" name="action" value="cancel" class="btn btn-outline-danger">Batalkan</button></div></form>
    <?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
