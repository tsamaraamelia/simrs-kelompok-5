<?php
/** Pencatatan stok fisik (Anggota 3). Stok baru berubah setelah disetujui Admin. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_GUDANG]);
require_once __DIR__ . '/_helpers.php';

$warehouseId = (int) ($_GET['warehouse_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $newId = 0;
    $ok = trx_run(function () use ($pdo, $warehouseId, &$newId) {
        $date = trx_date((string) ($_POST['opname_date'] ?? ''));
        $wh   = trx_row('SELECT id, name FROM warehouses WHERE id = ? AND is_active = 1', [$warehouseId], 'Gudang tidak valid.');
        $lines = [];
        foreach ((array) ($_POST['physical'] ?? []) as $itemId => $value) {
            if (trim((string) $value) === '') { continue; } // barang yang tidak dihitung dilewati
            $physical = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000000]]);
            if ($physical === false) {
                throw new RuntimeException('Stok fisik harus bilangan bulat 0 atau lebih.');
            }
            $s = trx_row('SELECT s.quantity, i.name FROM stock s JOIN items i ON i.id = s.item_id WHERE s.item_id = ? AND s.warehouse_id = ?', [(int) $itemId, $wh['id']], 'Barang tidak ada di gudang ini.');
            // Stok sistem saat formulir dibuka harus masih sama
            if ((int) ($_POST['system'][$itemId] ?? -1) !== (int) $s['quantity']) {
                throw new RuntimeException("Stok {$s['name']} berubah saat diisi. Silakan hitung ulang.");
            }
            $diff = $physical - (int) $s['quantity'];
            $note = trim((string) ($_POST['note'][$itemId] ?? ''));
            if (($diff !== 0 && $note === '') || mb_strlen($note) > 255) {
                throw new RuntimeException("Isi keterangan selisih untuk {$s['name']}.");
            }
            $lines[] = [(int) $itemId, (int) $s['quantity'], $physical, $diff, $note ?: null];
        }
        if (!$lines) {
            throw new RuntimeException('Isi stok fisik minimal satu barang.');
        }
        $no = generate_number('SO', 'stock_opname', 'opname_no');
        $pdo->prepare('INSERT INTO stock_opname (opname_no, opname_date, warehouse_id, notes, form_token, created_by) VALUES (?,?,?,?,?,?)')
            ->execute([$no, $date, $wh['id'], trx_text('notes', 255) ?: null, trx_token(), current_user()['id']]);
        $newId = (int) $pdo->lastInsertId();
        $ins = $pdo->prepare('INSERT INTO stock_opname_details (opname_id, item_id, system_qty, physical_qty, difference, notes) VALUES (?,?,?,?,?,?)');
        foreach ($lines as $line) {
            $ins->execute(array_merge([$newId], $line));
        }
        log_activity('create', 'transaksi', "Stok opname {$no} di {$wh['name']}", 'stock_opname', $newId);
        notify_role(ROLE_ADMIN, 'sistem', 'Stok opname menunggu persetujuan', "{$no} - {$wh['name']}", 'modules/transaksi/stok-opname-detail.php?id=' . $newId);
        flash('success', "Stok opname {$no} tersimpan, menunggu persetujuan Admin.");
    });
    redirect($ok ? 'modules/transaksi/stok-opname-detail.php?id=' . $newId : 'modules/transaksi/stok-opname-form.php?warehouse_id=' . $warehouseId);
}

$rows = $warehouseId ? trx_all('SELECT s.item_id, s.quantity, i.item_code, i.name, um.name AS uom FROM stock s JOIN items i ON i.id = s.item_id
    JOIN units_of_measure um ON um.id = i.unit_id WHERE s.warehouse_id = ? ORDER BY i.name', [$warehouseId]) : [];
$pageTitle = 'Stok Opname Baru';
require __DIR__ . '/../../layouts/header.php';
?>
<div class="card mb-3"><div class="card-body">
    <form method="get" class="d-flex gap-2">
        <select name="warehouse_id" class="form-select" required><option value="">Pilih gudang yang dihitung</option>
            <?php foreach (md_get_warehouses(true) as $w): ?><option value="<?= (int) $w['id'] ?>" <?= $warehouseId === (int) $w['id'] ? 'selected' : '' ?>><?= e($w['name']) ?></option><?php endforeach; ?></select>
        <button type="submit" class="btn btn-outline-primary">Tampilkan</button>
    </form>
</div></div>
<?php if ($rows): ?>
<div class="card"><div class="card-body">
    <form method="post" class="row g-3">
        <?= csrf_field() ?>
        <input type="hidden" name="form_token" value="<?= bin2hex(random_bytes(16)) ?>">
        <div class="col-md-4"><label class="form-label">Tanggal opname *</label><input type="date" name="opname_date" class="form-control" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required></div>
        <div class="col-md-8"><label class="form-label">Catatan</label><input type="text" name="notes" class="form-control" maxlength="255"></div>
        <div class="col-12 table-responsive"><table class="table align-middle">
            <thead><tr><th>Barang</th><th class="text-end">Stok sistem</th><th style="width:140px">Stok fisik</th><th class="text-end">Selisih</th><th>Keterangan selisih</th></tr></thead>
            <tbody><?php foreach ($rows as $r): $iid = (int) $r['item_id']; ?>
                <tr>
                    <td><?= e($r['item_code'] . ' - ' . $r['name']) ?></td>
                    <td class="text-end"><?= (int) $r['quantity'] ?> <?= e($r['uom']) ?><input type="hidden" name="system[<?= $iid ?>]" value="<?= (int) $r['quantity'] ?>"></td>
                    <td><input type="number" name="physical[<?= $iid ?>]" class="form-control physical" data-system="<?= (int) $r['quantity'] ?>" min="0" max="1000000"></td>
                    <td class="text-end fw-bold diff">-</td>
                    <td><input type="text" name="note[<?= $iid ?>]" class="form-control" maxlength="255"></td>
                </tr>
            <?php endforeach; ?></tbody>
        </table></div>
        <div class="col-12"><button type="submit" class="btn btn-primary">Simpan hasil opname</button></div>
    </form>
</div></div>
<?php elseif ($warehouseId): ?>
    <div class="alert alert-info">Belum ada barang di gudang ini.</div>
<?php endif; ?>
<?php
$pageScripts = <<<'JS'
<script>
document.querySelectorAll('.physical').forEach(function (input) {
    input.addEventListener('input', function () {
        var d = input.value === '' ? null : Number(input.value) - Number(input.dataset.system);
        input.closest('tr').querySelector('.diff').textContent = d === null ? '-' : (d > 0 ? '+' + d : d);
    });
});
</script>
JS;
require __DIR__ . '/../../layouts/footer.php';
