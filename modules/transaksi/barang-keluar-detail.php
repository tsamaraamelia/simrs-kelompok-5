<?php
/** Bukti pengeluaran & pembatalan (Anggota 3) */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_GUDANG]);
require_once __DIR__ . '/_helpers.php';

$id   = (int) ($_GET['id'] ?? 0);
$self = 'modules/transaksi/barang-keluar-detail.php?id=' . $id;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    trx_run(function () use ($id) {
        $reason = trx_text('reason', 150, true, 'Alasan pembatalan');
        trx_row('SELECT id FROM stock_transactions WHERE id = ? AND ref_type IS NULL', [$id], 'Pengeluaran dari permintaan dibatalkan lewat halaman permintaannya.');
        $res = stok_batalkan_keluar($id, $reason);
        log_activity('cancel', 'transaksi', "Membatalkan {$res['original']['transaction_no']} ({$res['no']}): {$reason}", 'stock_transactions', $id);
        flash('success', 'Transaksi dibatalkan dan stok dikembalikan.');
    });
    redirect($self);
}

$stmt = $pdo->prepare(
    "SELECT t.*, i.item_code, i.name AS item_name, um.name AS uom, w.name AS warehouse_name, hu.unit_name, hu.room_name,
            usr.name AS actor_name, r.transaction_no AS reversal_no, rq.request_no
     FROM stock_transactions t
     JOIN items i ON i.id = t.item_id
     JOIN units_of_measure um ON um.id = i.unit_id
     JOIN warehouses w ON w.id = t.warehouse_id
     JOIN hospital_units hu ON hu.id = t.hospital_unit_id
     JOIN users usr ON usr.id = t.created_by
     LEFT JOIN stock_transactions r ON r.reversal_of = t.id
     LEFT JOIN requests rq ON t.ref_type = 'request' AND rq.id = t.ref_id
     WHERE t.id = ? AND t.transaction_type = 'barang_keluar'"
);
$stmt->execute([$id]);
$t = $stmt->fetch();
if (!$t) {
    flash('warning', 'Transaksi tidak ditemukan.');
    redirect('modules/transaksi/barang-keluar.php');
}
$fields = [
    'No. transaksi'  => $t['transaction_no'],
    'Tanggal'        => format_tanggal($t['transaction_date'], true),
    'No. permintaan' => $t['request_no'] ?: '-',
    'Gudang asal'    => $t['warehouse_name'],
    'Unit penerima'  => $t['unit_name'] . ' (' . $t['room_name'] . ')',
    'Barang'         => $t['item_code'] . ' - ' . $t['item_name'],
    'Jumlah'         => $t['quantity'] . ' ' . $t['uom'],
    'Keterangan'     => $t['notes'] ?: '-',
    'Petugas'        => $t['actor_name'],
];
$pageTitle = 'Bukti Pengeluaran';
require __DIR__ . '/../../layouts/header.php';
trx_print_style();
?>
<div class="d-flex gap-2 mb-3">
    <a href="<?= e(url('modules/transaksi/barang-keluar.php')) ?>" class="btn btn-outline-secondary btn-sm">Kembali</a>
    <button type="button" class="btn btn-outline-primary btn-sm ms-auto" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak</button>
</div>
<div class="card mb-3" id="bukti"><div class="card-body">
    <div class="text-center mb-3"><h5 class="mb-0"><?= e(HOSPITAL_NAME) ?></h5><div>Bukti Pengeluaran Barang</div>
        <?php if ($t['reversal_no']): ?><span class="badge text-bg-danger">DIBATALKAN (<?= e($t['reversal_no']) ?>)</span><?php endif; ?></div>
    <table class="table table-sm mb-4"><?php foreach ($fields as $label => $value): ?><tr><th style="width:35%"><?= e($label) ?></th><td><?= e($value) ?></td></tr><?php endforeach; ?></table>
    <div class="row text-center"><div class="col-6">Yang menyerahkan<br><br><br>( <?= e($t['actor_name']) ?> )</div><div class="col-6">Penerima<br><br><br>(..............................)</div></div>
</div></div>
<?php if (!$t['reversal_no'] && $t['ref_type'] === null): ?>
<div class="card"><div class="card-body">
    <form method="post" class="row g-2" data-confirm="Stok akan dikembalikan ke gudang." data-confirm-title="Batalkan transaksi?" data-confirm-ok="Batalkan transaksi" data-confirm-variant="warning">
        <?= csrf_field() ?>
        <div class="col-md-9"><input type="text" name="reason" class="form-control" maxlength="150" placeholder="Alasan pembatalan" required></div>
        <div class="col-md-3 d-grid"><button type="submit" class="btn btn-outline-danger">Batalkan</button></div>
    </form>
</div></div>
<?php endif; ?>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
