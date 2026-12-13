<?php
/** Form Barang Keluar langsung (tanpa permintaan). Pengeluaran dari permintaan ada di permintaan-detail.php */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_GUDANG]);
require_once __DIR__ . '/_helpers.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $newId = 0;
    $ok = trx_run(function () use ($pdo, &$newId) {
        $date = trx_date((string) ($_POST['transaction_date'] ?? ''));
        $qty  = trx_qty($_POST['quantity'] ?? '');
        $item = trx_row('SELECT id, name, unit_price FROM items WHERE id = ? AND is_active = 1', [(int) ($_POST['item_id'] ?? 0)], 'Pilih barang.');
        $wh   = trx_row('SELECT id, name FROM warehouses WHERE id = ? AND is_active = 1', [(int) ($_POST['warehouse_id'] ?? 0)], 'Pilih gudang asal.');
        $unit = trx_row('SELECT id, unit_name FROM hospital_units WHERE id = ? AND is_active = 1', [(int) ($_POST['hospital_unit_id'] ?? 0)], 'Pilih unit penerima.');
        $notes = trx_text('notes', 255, false, 'Keterangan');

        $trx = stok_catat('barang_keluar', 'BK', (int) $item['id'], (int) $wh['id'], $qty, [
            'transaction_date' => $date . ' ' . date('H:i:s'),
            'hospital_unit_id' => $unit['id'],
            'unit_price'       => $item['unit_price'],
            'notes'            => $notes ?: null,
            'form_token'       => trx_token(),
        ]);
        $newId = $trx['id'];
        log_activity('create', 'transaksi', "Barang keluar {$trx['no']}: {$item['name']} {$qty} ke {$unit['unit_name']}", 'stock_transactions', $newId);
        flash('success', "Barang keluar {$trx['no']} tersimpan. Sisa stok {$trx['balance']}.");
    });
    if ($ok) {
        notify_low_stock((int) $_POST['item_id'], (int) $_POST['warehouse_id']);
        redirect('modules/transaksi/barang-keluar-detail.php?id=' . $newId);
    }
    redirect('modules/transaksi/barang-keluar-form.php');
}

$pageTitle = 'Catat Barang Keluar';
require __DIR__ . '/../../layouts/header.php';
?>
<div class="card">
    <div class="card-header">Data Pengeluaran Barang</div>
    <div class="card-body">
        <form method="post" class="row g-3" data-confirm="Stok akan langsung berkurang." data-confirm-title="Simpan barang keluar?" data-confirm-ok="Simpan" data-confirm-variant="primary">
            <?= csrf_field() ?>
            <input type="hidden" name="form_token" value="<?= bin2hex(random_bytes(16)) ?>">
            <div class="col-md-4"><label class="form-label">Tanggal *</label><input type="date" name="transaction_date" class="form-control" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required></div>
            <div class="col-md-4"><label class="form-label">Gudang asal *</label>
                <select name="warehouse_id" class="form-select" required><option value="">Pilih gudang</option>
                    <?php foreach (md_get_warehouses(true) as $w): ?><option value="<?= (int) $w['id'] ?>"><?= e($w['name']) ?></option><?php endforeach; ?>
                </select></div>
            <div class="col-md-4"><label class="form-label">Unit penerima *</label>
                <select name="hospital_unit_id" class="form-select" required><option value="">Pilih unit</option>
                    <?php foreach (trx_all('SELECT id, unit_name FROM hospital_units WHERE is_active = 1 ORDER BY unit_name') as $u): ?><option value="<?= (int) $u['id'] ?>"><?= e($u['unit_name']) ?></option><?php endforeach; ?>
                </select></div>
            <div class="col-md-8"><label class="form-label">Barang *</label>
                <select name="item_id" class="form-select" required><option value="">Pilih barang</option>
                    <?php foreach (md_get_items(true) as $it): ?><option value="<?= (int) $it['id'] ?>"><?= e($it['item_code'] . ' - ' . $it['name'] . ' (' . $it['unit_name'] . ')') ?></option><?php endforeach; ?>
                </select></div>
            <div class="col-md-4"><label class="form-label">Jumlah *</label><input type="number" name="quantity" class="form-control" min="1" max="1000000" required></div>
            <div class="col-12"><label class="form-label">Keterangan</label><input type="text" name="notes" class="form-control" maxlength="255"></div>
            <div class="col-12 d-flex gap-2"><button type="submit" class="btn btn-primary">Simpan</button><a class="btn btn-light" href="<?= e(url('modules/transaksi/barang-keluar.php')) ?>">Batal</a></div>
        </form>
    </div>
</div>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
