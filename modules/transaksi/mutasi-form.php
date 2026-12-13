<?php
/** Pengajuan mutasi (Anggota 3). Stok belum berubah sampai disetujui. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_GUDANG]);
require_once __DIR__ . '/_helpers.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $newId = 0;
    $ok = trx_run(function () use ($pdo, &$newId) {
        $date = trx_date((string) ($_POST['transfer_date'] ?? ''));
        $sql  = 'SELECT id, name FROM warehouses WHERE id = ? AND is_active = 1';
        $a    = trx_row($sql, [(int) ($_POST['from_warehouse_id'] ?? 0)], 'Pilih gudang asal.');
        $b    = trx_row($sql, [(int) ($_POST['to_warehouse_id'] ?? 0)], 'Pilih gudang tujuan.');
        if ($a['id'] === $b['id']) {
            throw new RuntimeException('Gudang asal dan tujuan tidak boleh sama.');
        }
        $items = trx_item_rows();
        foreach ($items as $itemId => $qty) {
            $s = $pdo->prepare('SELECT COALESCE(SUM(quantity), 0) FROM stock WHERE item_id = ? AND warehouse_id = ?');
            $s->execute([$itemId, $a['id']]);
            if ((int) $s->fetchColumn() < $qty) {
                throw new RuntimeException('Jumlah melebihi stok di gudang asal.');
            }
        }
        $no = generate_number('MTS', 'stock_transfers', 'transfer_no');
        $pdo->prepare('INSERT INTO stock_transfers (transfer_no, transfer_date, from_warehouse_id, to_warehouse_id, notes, form_token, created_by) VALUES (?,?,?,?,?,?,?)')
            ->execute([$no, $date, $a['id'], $b['id'], trx_text('notes', 255) ?: null, trx_token(), current_user()['id']]);
        $newId = (int) $pdo->lastInsertId();
        $ins = $pdo->prepare('INSERT INTO stock_transfer_details (transfer_id, item_id, quantity) VALUES (?,?,?)');
        foreach ($items as $itemId => $qty) {
            $ins->execute([$newId, $itemId, $qty]);
        }
        log_activity('create', 'transaksi', "Mutasi {$no}: {$a['name']} ke {$b['name']}", 'stock_transfers', $newId);
        notify_role(ROLE_ADMIN, 'sistem', 'Mutasi menunggu persetujuan', "{$no}: {$a['name']} ke {$b['name']}", 'modules/transaksi/mutasi-detail.php?id=' . $newId);
        flash('success', "Mutasi {$no} dibuat, menunggu persetujuan Admin.");
    });
    redirect($ok ? 'modules/transaksi/mutasi-detail.php?id=' . $newId : 'modules/transaksi/mutasi-form.php');
}

$warehouses = md_get_warehouses(true);
$pageTitle = 'Buat Mutasi';
require __DIR__ . '/../../layouts/header.php';
?>
<div class="card">
    <div class="card-header">Formulir Mutasi Antar Gudang</div>
    <div class="card-body">
        <form method="post" class="row g-3">
            <?= csrf_field() ?>
            <input type="hidden" name="form_token" value="<?= bin2hex(random_bytes(16)) ?>">
            <div class="col-md-4"><label class="form-label">Tanggal mutasi *</label><input type="date" name="transfer_date" class="form-control" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required></div>
            <?php foreach (['from_warehouse_id' => 'Gudang asal', 'to_warehouse_id' => 'Gudang tujuan'] as $field => $label): ?>
                <div class="col-md-4"><label class="form-label"><?= $label ?> *</label>
                    <select name="<?= $field ?>" class="form-select" required><option value="">Pilih gudang</option>
                        <?php foreach ($warehouses as $w): ?><option value="<?= (int) $w['id'] ?>"><?= e($w['name']) ?></option><?php endforeach; ?>
                    </select></div>
            <?php endforeach; ?>
            <?php $pageScripts = trx_item_inputs(); ?>
            <div class="col-12"><label class="form-label">Keterangan</label><input type="text" name="notes" class="form-control" maxlength="255"></div>
            <div class="col-12 d-flex gap-2"><button type="submit" class="btn btn-primary">Ajukan</button><a class="btn btn-light" href="<?= e(url('modules/transaksi/mutasi.php')) ?>">Batal</a></div>
        </form>
    </div>
</div>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
