<?php
/** MODUL: Transaksi Logistik - bukti penerimaan & pembatalan (Anggota 3) */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_GUDANG]);
require_once __DIR__ . '/stok_functions.php';

$id = (int) ($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $reason = trim((string) ($_POST['reason'] ?? ''));
    if ($reason === '' || mb_strlen($reason) > 150) {
        flash('danger', 'Alasan pembatalan wajib diisi (maks. 150 karakter).');
    } else {
        try {
            $pdo->beginTransaction();
            $result = stok_batalkan_masuk($id, $reason);
            $no = $result['original']['transaction_no'];
            log_activity('cancel', 'transaksi', "Membatalkan {$no} ({$result['no']}): {$reason}", 'stock_transactions', $id);
            $pdo->commit();
            notify_low_stock((int) $result['original']['item_id'], (int) $result['original']['warehouse_id']);
            flash('success', "Transaksi {$no} dibatalkan. Stok sudah dikurangi kembali.");
        } catch (Exception $ex) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            error_log($ex->getMessage());
            flash('danger', $ex instanceof PDOException ? 'Pembatalan gagal. Silakan coba lagi.' : $ex->getMessage());
        }
    }
    redirect('modules/transaksi/barang-masuk-detail.php?id=' . $id);
}

$stmt = $pdo->prepare(
    "SELECT t.*, i.item_code, i.name AS item_name, u.name AS unit_name, w.name AS warehouse_name,
            usr.name AS actor_name, r.transaction_no AS reversal_no, r.notes AS reversal_notes
     FROM stock_transactions t
     JOIN items i ON i.id = t.item_id
     JOIN units_of_measure u ON u.id = i.unit_id
     JOIN warehouses w ON w.id = t.warehouse_id
     JOIN users usr ON usr.id = t.created_by
     LEFT JOIN stock_transactions r ON r.reversal_of = t.id
     WHERE t.id = ? AND t.transaction_type = 'barang_masuk'"
);
$stmt->execute([$id]);
$trx = $stmt->fetch();
if (!$trx) {
    flash('warning', 'Transaksi tidak ditemukan.');
    redirect('modules/transaksi/barang-masuk.php');
}

$fields = [
    'No. transaksi'       => $trx['transaction_no'],
    'Tanggal'             => format_tanggal($trx['transaction_date'], true),
    'Asal barang'         => $trx['source'],
    'No. faktur'          => $trx['invoice_no'] ?: '-',
    'Gudang penerima'     => $trx['warehouse_name'],
    'Barang'              => $trx['item_code'] . ' - ' . $trx['item_name'],
    'Jumlah'              => number_format((int) $trx['quantity'], 0, ',', '.') . ' ' . $trx['unit_name'],
    'Harga satuan'        => format_rupiah($trx['unit_price']),
    'Total nilai'         => format_rupiah($trx['unit_price'] * $trx['quantity']),
    'No. batch'           => $trx['batch_no'] ?: '-',
    'Tanggal kedaluwarsa' => format_tanggal($trx['expiry_date']),
    'Saldo setelah masuk' => number_format((int) $trx['balance_after'], 0, ',', '.') . ' ' . $trx['unit_name'],
    'Keterangan'          => $trx['notes'] ?: '-',
    'Petugas'             => $trx['actor_name'],
];

$pageTitle = 'Bukti Penerimaan';
require __DIR__ . '/../../layouts/header.php';
?>
<style>
@media print {
    body * { visibility: hidden; }
    #bukti, #bukti * { visibility: visible; }
    #bukti { position: absolute; left: 0; top: 0; width: 100%; border: 0; box-shadow: none; }
}
</style>

<div class="d-flex flex-wrap gap-2 mb-3">
    <a href="<?= e(url('modules/transaksi/barang-masuk.php')) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Kembali</a>
    <button type="button" class="btn btn-outline-primary btn-sm ms-auto" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak</button>
    <?php if ($trx['proof_file']): ?>
        <a href="<?= e(url($trx['proof_file'])) ?>" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm"><i class="bi bi-paperclip me-1"></i>Lihat lampiran</a>
    <?php endif; ?>
</div>

<div class="card mb-3" id="bukti">
    <div class="card-body">
        <div class="text-center mb-3">
            <h5 class="mb-0"><?= e(HOSPITAL_NAME) ?></h5>
            <div>Bukti Penerimaan Barang</div>
            <?php if ($trx['reversal_no']): ?>
                <span class="badge text-bg-danger">DIBATALKAN (<?= e($trx['reversal_no']) ?>)</span>
                <div class="small text-muted"><?= e($trx['reversal_notes']) ?></div>
            <?php endif; ?>
        </div>
        <table class="table table-sm mb-4">
            <?php foreach ($fields as $label => $value): ?>
                <tr><th style="width: 35%"><?= e($label) ?></th><td><?= e($value) ?></td></tr>
            <?php endforeach; ?>
        </table>
        <div class="row text-center">
            <div class="col-6">Pengirim<br><br><br>(..............................)</div>
            <div class="col-6">Penerima<br><br><br>( <?= e($trx['actor_name']) ?> )</div>
        </div>
    </div>
</div>

<?php if (!$trx['reversal_no'] && $trx['ref_type'] === null): ?>
<div class="card">
    <div class="card-header">Batalkan transaksi</div>
    <div class="card-body">
        <form method="post" class="row g-2"
              data-confirm="<?= e($trx['transaction_no']) ?> akan dibatalkan dan stok dikurangi kembali."
              data-confirm-title="Batalkan transaksi?" data-confirm-ok="Batalkan transaksi" data-confirm-variant="warning">
            <?= csrf_field() ?>
            <div class="col-md-9"><input type="text" name="reason" class="form-control" maxlength="150" placeholder="Alasan pembatalan" required></div>
            <div class="col-md-3 d-grid"><button type="submit" class="btn btn-outline-danger">Batalkan</button></div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
