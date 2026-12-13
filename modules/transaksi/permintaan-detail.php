<?php
/** Detail permintaan: persetujuan, proses, pengeluaran barang (Anggota 3) */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_GUDANG, ROLE_KEPALA_UNIT]);
require_once __DIR__ . '/_helpers.php';

$id   = (int) ($_GET['id'] ?? 0);
$self = 'modules/transaksi/permintaan-detail.php?id=' . $id;
$me   = current_user();

$load = $pdo->prepare('SELECT rq.*, hu.unit_name, c.name AS requester, a.name AS approver, p.name AS processor
    FROM requests rq JOIN hospital_units hu ON hu.id = rq.hospital_unit_id JOIN users c ON c.id = rq.created_by
    LEFT JOIN users a ON a.id = rq.approved_by LEFT JOIN users p ON p.id = rq.processed_by WHERE rq.id = ?');
$load->execute([$id]);
$rq = $load->fetch();
// Kepala Unit tidak boleh melihat/menyetujui permintaan unit lain
if (!$rq || ($me['role_code'] === ROLE_KEPALA_UNIT && (int) $rq['hospital_unit_id'] !== (int) $me['hospital_unit_id'])) {
    flash('warning', 'Permintaan tidak ditemukan.');
    redirect('modules/transaksi/permintaan.php');
}
$canApprove = has_role(ROLE_KEPALA_UNIT);
$canProcess = has_role(ROLE_PETUGAS_GUDANG);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $lowCheck = [];
    $ok = trx_run(function () use ($pdo, $id, $rq, $action, $me, $canApprove, $canProcess, &$lowCheck) {
        $set = static function (string $sql, array $params) use ($pdo, $id) {
            $pdo->prepare("UPDATE requests SET {$sql} WHERE id = ?")->execute(array_merge($params, [$id]));
        };
        $no = $rq['request_no'];
        $link = 'modules/transaksi/permintaan-detail.php?id=' . $id;

        if ($action === 'approve' && $canApprove) {
            trx_lock('requests', $id, 'menunggu');
            $set("status = 'disetujui', approved_by = ?, approved_at = NOW()", [$me['id']]);
            log_activity('approve', 'transaksi', "Menyetujui permintaan {$no}", 'requests', $id);
            notify_role(ROLE_PETUGAS_GUDANG, 'permintaan', 'Permintaan disetujui', "{$no} dari {$rq['unit_name']} siap diproses", $link);
        } elseif ($action === 'process' && $canProcess) {
            trx_lock('requests', $id, 'disetujui');
            $set("status = 'diproses', processed_by = ?, processed_at = NOW()", [$me['id']]);
            log_activity('approve', 'transaksi', "Gudang memproses permintaan {$no}", 'requests', $id);
        } elseif ($action === 'reject') {
            $row = $pdo->prepare('SELECT status FROM requests WHERE id = ? FOR UPDATE');
            $row->execute([$id]);
            $status = $row->fetchColumn();
            if (!(($status === 'menunggu' && $canApprove) || (in_array($status, ['disetujui', 'diproses'], true) && $canProcess))) {
                throw new RuntimeException('Anda tidak bisa menolak permintaan pada status ini.');
            }
            $reason = trx_text('reason', 150, true, 'Alasan penolakan');
            $set("status = 'ditolak', reject_reason = ?", [$reason]);
            log_activity('reject', 'transaksi', "Menolak permintaan {$no}: {$reason}", 'requests', $id);
            notify_user((int) $rq['created_by'], 'permintaan', 'Permintaan ditolak', "{$no}: {$reason}", $link);
        } elseif ($action === 'issue' && $canProcess) {
            trx_lock('requests', $id, 'diproses');
            $wh = trx_row('SELECT id, name FROM warehouses WHERE id = ? AND is_active = 1', [(int) ($_POST['warehouse_id'] ?? 0)], 'Pilih gudang asal.');
            foreach (trx_all('SELECT d.item_id, d.quantity, i.unit_price, i.name FROM request_details d JOIN items i ON i.id = d.item_id WHERE d.request_id = ? ORDER BY d.item_id', [$id]) as $d) {
                try {
                    stok_catat('barang_keluar', 'BK', (int) $d['item_id'], (int) $wh['id'], (int) $d['quantity'], [
                        'hospital_unit_id' => $rq['hospital_unit_id'], 'unit_price' => $d['unit_price'],
                        'notes' => 'Permintaan ' . $no, 'ref_type' => 'request', 'ref_id' => $id,
                    ]);
                } catch (RuntimeException $ex) {
                    throw new RuntimeException($d['name'] . ': ' . $ex->getMessage());
                }
                $lowCheck[] = [(int) $d['item_id'], (int) $wh['id']];
            }
            $set("status = 'selesai', completed_at = NOW()", []);
            log_activity('create', 'transaksi', "Mengeluarkan barang untuk {$no} dari {$wh['name']}", 'requests', $id);
            notify_user((int) $rq['created_by'], 'permintaan', 'Permintaan selesai', "Barang untuk {$no} sudah dikeluarkan", $link);
        } elseif ($action === 'cancel_issue' && $canProcess) {
            trx_lock('requests', $id, 'selesai');
            $reason = trx_text('reason', 150, true, 'Alasan pembatalan');
            $lines = trx_all("SELECT t.id FROM stock_transactions t LEFT JOIN stock_transactions r ON r.reversal_of = t.id
                              WHERE t.ref_type = 'request' AND t.ref_id = ? AND t.transaction_type = 'barang_keluar' AND r.id IS NULL", [$id]);
            foreach ($lines as $line) {
                stok_batalkan_keluar((int) $line['id'], $reason);
            }
            $set("status = 'diproses', completed_at = NULL", []);
            log_activity('cancel', 'transaksi', "Membatalkan pengeluaran {$no}: {$reason}", 'requests', $id);
        } else {
            throw new RuntimeException('Aksi tidak diizinkan.');
        }
        flash('success', 'Permintaan diperbarui.');
    });
    if ($ok) {
        foreach ($lowCheck as [$itemId, $whId]) {
            notify_low_stock($itemId, $whId);
        }
    }
    redirect($self);
}

$details = trx_all('SELECT d.quantity, i.item_code, i.name, um.name AS uom, COALESCE((SELECT SUM(quantity) FROM stock s WHERE s.item_id = i.id), 0) AS available
    FROM request_details d JOIN items i ON i.id = d.item_id JOIN units_of_measure um ON um.id = i.unit_id WHERE d.request_id = ?', [$id]);
$issued = trx_all("SELECT t.id, t.transaction_no, i.name, r.id AS reversed_id FROM stock_transactions t JOIN items i ON i.id = t.item_id
    LEFT JOIN stock_transactions r ON r.reversal_of = t.id WHERE t.ref_type = 'request' AND t.ref_id = ? AND t.transaction_type = 'barang_keluar' ORDER BY t.id", [$id]);

$status = $rq['status'];
$canReject = ($status === 'menunggu' && $canApprove) || (in_array($status, ['disetujui', 'diproses'], true) && $canProcess);
$pageTitle = 'Detail Permintaan';
require __DIR__ . '/../../layouts/header.php';
?>
<a href="<?= e(url('modules/transaksi/permintaan.php')) ?>" class="btn btn-outline-secondary btn-sm mb-3">Kembali</a>
<div class="card mb-3">
    <div class="card-header d-flex gap-2 align-items-center"><code><?= e($rq['request_no']) ?></code> <?= trx_badge($status) ?></div>
    <div class="card-body">
        <p class="mb-1"><strong>Unit:</strong> <?= e($rq['unit_name']) ?> &middot; <strong>Tanggal:</strong> <?= e(format_tanggal($rq['request_date'])) ?></p>
        <p class="mb-1"><strong>Tujuan:</strong> <?= e($rq['purpose']) ?></p>
        <p class="mb-1"><strong>Pengaju:</strong> <?= e($rq['requester']) ?></p>
        <p class="mb-1"><strong>Persetujuan kepala unit:</strong> <?= $rq['approver'] ? e($rq['approver'] . ', ' . format_tanggal($rq['approved_at'], true)) : '-' ?></p>
        <p class="mb-0"><strong>Persetujuan gudang:</strong> <?= $rq['processor'] ? e($rq['processor'] . ', ' . format_tanggal($rq['processed_at'], true)) : '-' ?></p>
        <?php if ($rq['reject_reason']): ?><div class="alert alert-danger mt-3 mb-0">Ditolak: <?= e($rq['reject_reason']) ?></div><?php endif; ?>
    </div>
    <div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>Barang</th><th class="text-end">Diminta</th><th class="text-end">Stok semua gudang</th></tr></thead>
        <tbody><?php foreach ($details as $d): ?><tr><td><?= e($d['item_code'] . ' - ' . $d['name']) ?></td><td class="text-end"><?= (int) $d['quantity'] ?> <?= e($d['uom']) ?></td><td class="text-end"><?= (int) $d['available'] ?></td></tr><?php endforeach; ?></tbody>
    </table></div>
</div>

<?php if ($issued): ?>
<div class="card mb-3"><div class="card-header">Transaksi barang keluar</div><ul class="list-group list-group-flush">
    <?php foreach ($issued as $t): ?><li class="list-group-item d-flex justify-content-between">
        <span><?php if ($canProcess): ?><a href="<?= e(url('modules/transaksi/barang-keluar-detail.php?id=' . (int) $t['id'])) ?>"><?= e($t['transaction_no']) ?></a><?php else: ?><?= e($t['transaction_no']) ?><?php endif; ?> &middot; <?= e($t['name']) ?></span>
        <?= trx_badge($t['reversed_id'] ? 'dibatalkan' : 'selesai') ?></li><?php endforeach; ?>
</ul></div>
<?php endif; ?>

<?php if ($status === 'menunggu' && $canApprove): ?>
    <form method="post" class="mb-3" data-confirm="Permintaan diteruskan ke gudang." data-confirm-title="Setujui permintaan?" data-confirm-ok="Setujui" data-confirm-variant="success">
        <?= csrf_field() ?><button type="submit" name="action" value="approve" class="btn btn-success">Setujui (Kepala Unit)</button></form>
<?php elseif ($status === 'disetujui' && $canProcess): ?>
    <form method="post" class="mb-3" data-confirm="Gudang menyetujui dan mulai menyiapkan barang." data-confirm-title="Proses permintaan?" data-confirm-ok="Proses" data-confirm-variant="primary">
        <?= csrf_field() ?><button type="submit" name="action" value="process" class="btn btn-primary">Setujui &amp; Proses (Gudang)</button></form>
<?php elseif ($status === 'diproses' && $canProcess): ?>
    <form method="post" class="row g-2 mb-3" data-confirm="Stok gudang akan berkurang." data-confirm-title="Keluarkan barang?" data-confirm-ok="Keluarkan" data-confirm-variant="primary">
        <?= csrf_field() ?>
        <div class="col-md-6"><select name="warehouse_id" class="form-select" required><option value="">Pilih gudang asal</option>
            <?php foreach (md_get_warehouses(true) as $w): ?><option value="<?= (int) $w['id'] ?>"><?= e($w['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-3 d-grid"><button type="submit" name="action" value="issue" class="btn btn-success">Keluarkan Barang</button></div>
    </form>
<?php elseif ($status === 'selesai' && $canProcess): ?>
    <form method="post" class="row g-2 mb-3" data-confirm="Stok dikembalikan dan permintaan kembali berstatus diproses." data-confirm-title="Batalkan pengeluaran?" data-confirm-ok="Batalkan pengeluaran" data-confirm-variant="warning">
        <?= csrf_field() ?>
        <div class="col-md-9"><input type="text" name="reason" class="form-control" maxlength="150" placeholder="Alasan pembatalan pengeluaran" required></div>
        <div class="col-md-3 d-grid"><button type="submit" name="action" value="cancel_issue" class="btn btn-outline-danger">Batalkan</button></div>
    </form>
<?php endif; ?>

<?php if ($canReject): ?>
    <form method="post" class="row g-2" data-confirm="Permintaan akan ditolak." data-confirm-title="Tolak permintaan?" data-confirm-ok="Tolak" data-confirm-variant="danger">
        <?= csrf_field() ?>
        <div class="col-md-9"><input type="text" name="reason" class="form-control" maxlength="150" placeholder="Alasan penolakan" required></div>
        <div class="col-md-3 d-grid"><button type="submit" name="action" value="reject" class="btn btn-outline-danger">Tolak</button></div>
    </form>
<?php endif; ?>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
