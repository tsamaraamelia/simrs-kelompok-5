<?php
/** MODUL: Transaksi Logistik - form Barang Masuk (Anggota 3) */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_GUDANG]);
require_once __DIR__ . '/../master-data/_helpers.php';
require_once __DIR__ . '/stok_functions.php';

$errors = [];
$in = [
    'transaction_date' => date('Y-m-d'), 'warehouse_id' => '', 'item_id' => '', 'quantity' => '',
    'unit_price' => '', 'source' => '', 'invoice_no' => '', 'batch_no' => '', 'expiry_date' => '',
    'notes' => '', 'form_token' => bin2hex(random_bytes(16)),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach ($in as $key => $default) {
        $in[$key] = is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
    }

    $isDate = static function (string $d): bool {
        $parsed = DateTime::createFromFormat('!Y-m-d', $d);
        return $parsed && $parsed->format('Y-m-d') === $d;
    };

    $stmt = $pdo->prepare('SELECT id, name, has_expiry FROM items WHERE id = ? AND is_active = 1');
    $stmt->execute([(int) $in['item_id']]);
    $item = $stmt->fetch();
    $stmt = $pdo->prepare('SELECT id, name FROM warehouses WHERE id = ? AND is_active = 1');
    $stmt->execute([(int) $in['warehouse_id']]);
    $warehouse = $stmt->fetch();

    $qty = filter_var($in['quantity'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]]);

    if (!$isDate($in['transaction_date']) || $in['transaction_date'] > date('Y-m-d')) {
        $errors[] = 'Tanggal penerimaan tidak valid atau melewati hari ini.';
    }
    if (!$warehouse) { $errors[] = 'Pilih gudang penerima.'; }
    if (!$item) { $errors[] = 'Pilih barang.'; }
    if ($qty === false) { $errors[] = 'Jumlah harus bilangan bulat 1 sampai 1.000.000.'; }
    if (!is_numeric($in['unit_price']) || $in['unit_price'] < 0 || $in['unit_price'] > 9999999999) {
        $errors[] = 'Harga satuan tidak valid.';
    }
    if ($in['source'] === '' || mb_strlen($in['source']) > 150) { $errors[] = 'Asal barang wajib diisi (maks. 150 karakter).'; }
    if (mb_strlen($in['invoice_no']) > 50 || mb_strlen($in['batch_no']) > 50) { $errors[] = 'Nomor faktur/batch maks. 50 karakter.'; }
    if (mb_strlen($in['notes']) > 255) { $errors[] = 'Keterangan maks. 255 karakter.'; }
    if ($item && $item['has_expiry'] && ($in['batch_no'] === '' || $in['expiry_date'] === '')) {
        $errors[] = 'Barang ini wajib diisi nomor batch dan tanggal kedaluwarsa.';
    }
    if ($in['expiry_date'] !== '' && (!$isDate($in['expiry_date']) || $in['expiry_date'] <= date('Y-m-d'))) {
        $errors[] = 'Tanggal kedaluwarsa harus setelah hari ini.';
    }

    // Bukti penerimaan (opsional): PDF/JPG/PNG maks. 2 MB, jenis file dicek dari isinya
    $upload = $_FILES['proof'] ?? null;
    $ext = null;
    if ($upload && $upload['error'] !== UPLOAD_ERR_NO_FILE) {
        $types = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
        if ($upload['error'] !== UPLOAD_ERR_OK || $upload['size'] > 2 * 1024 * 1024) {
            $errors[] = 'Upload bukti gagal. Ukuran maksimal 2 MB.';
        } else {
            $ext = $types[(new finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name'])] ?? null;
            if (!$ext) { $errors[] = 'Bukti harus berupa PDF, JPG, atau PNG.'; }
        }
    }

    if (!$errors) {
        $proofPath = null;
        try {
            if ($ext) {
                $dir = __DIR__ . '/../../uploads/transaksi';
                if (!is_dir($dir)) { mkdir($dir, 0775, true); }
                $proofPath = 'uploads/transaksi/' . bin2hex(random_bytes(12)) . '.' . $ext;
                if (!move_uploaded_file($upload['tmp_name'], __DIR__ . '/../../' . $proofPath)) {
                    throw new RuntimeException('File bukti tidak bisa disimpan.');
                }
            }

            $pdo->beginTransaction();
            $trx = stok_catat('barang_masuk', 'BM', (int) $item['id'], (int) $warehouse['id'], $qty, [
                'transaction_date' => $in['transaction_date'] . ' ' . date('H:i:s'),
                'unit_price'       => $in['unit_price'],
                'source'           => $in['source'],
                'invoice_no'       => $in['invoice_no'] ?: null,
                'batch_no'         => $in['batch_no'] ?: null,
                'expiry_date'      => $in['expiry_date'] ?: null,
                'notes'            => $in['notes'] ?: null,
                'proof_file'       => $proofPath,
                'form_token'       => preg_match('/^[a-f0-9]{32}$/', $in['form_token']) ? $in['form_token'] : null,
            ]);
            log_activity('create', 'transaksi', "Barang masuk {$trx['no']}: {$item['name']} {$qty} ke {$warehouse['name']}", 'stock_transactions', $trx['id']);
            $pdo->commit();

            flash('success', "Barang masuk {$trx['no']} tersimpan. Saldo sekarang {$trx['balance']}.");
            redirect('modules/transaksi/barang-masuk-detail.php?id=' . $trx['id']);
        } catch (Exception $ex) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            if ($proofPath) { @unlink(__DIR__ . '/../../' . $proofPath); }

            if ($ex instanceof PDOException && md_is_duplicate_error($ex) && str_contains($ex->getMessage(), 'uq_st_token')) {
                flash('warning', 'Transaksi ini sudah tersimpan sebelumnya.');
                redirect('modules/transaksi/barang-masuk.php');
            }
            error_log($ex->getMessage());
            $errors[] = $ex instanceof PDOException ? 'Gagal menyimpan. Silakan coba lagi.' : $ex->getMessage();
        }
    }
}

$pageTitle = 'Catat Barang Masuk';
require __DIR__ . '/../../layouts/header.php';
?>
<?php if ($errors): ?>
    <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<div class="card">
    <div class="card-header">Data Penerimaan Barang</div>
    <div class="card-body">
        <form method="post" enctype="multipart/form-data" class="row g-3"
              data-confirm="Stok akan langsung bertambah. Pastikan data sudah benar."
              data-confirm-title="Simpan barang masuk?" data-confirm-ok="Simpan" data-confirm-variant="primary">
            <?= csrf_field() ?>
            <input type="hidden" name="form_token" value="<?= e($in['form_token']) ?>">

            <div class="col-md-4">
                <label class="form-label" for="transaction_date">Tanggal penerimaan *</label>
                <input type="date" class="form-control" id="transaction_date" name="transaction_date" max="<?= date('Y-m-d') ?>" value="<?= e($in['transaction_date']) ?>" required>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="warehouse_id">Gudang penerima *</label>
                <select class="form-select" id="warehouse_id" name="warehouse_id" required>
                    <option value="">Pilih gudang</option>
                    <?php foreach (md_get_warehouses(true) as $w): ?>
                        <option value="<?= (int) $w['id'] ?>" <?= (int) $in['warehouse_id'] === (int) $w['id'] ? 'selected' : '' ?>><?= e($w['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">Petugas</label>
                <input type="text" class="form-control" value="<?= e(current_user()['name']) ?>" disabled>
            </div>

            <div class="col-md-6">
                <label class="form-label" for="item_id">Nama barang *</label>
                <select class="form-select" id="item_id" name="item_id" required>
                    <option value="">Pilih barang</option>
                    <?php foreach ($pdo->query('SELECT i.id, i.item_code, i.name, i.has_expiry, i.unit_price, u.name AS unit_name
                                                FROM items i JOIN units_of_measure u ON u.id = i.unit_id
                                                WHERE i.is_active = 1 ORDER BY i.name') as $it): ?>
                        <option value="<?= (int) $it['id'] ?>" data-expiry="<?= (int) $it['has_expiry'] ?>" data-price="<?= e($it['unit_price']) ?>"
                            <?= (int) $in['item_id'] === (int) $it['id'] ? 'selected' : '' ?>>
                            <?= e($it['item_code'] . ' - ' . $it['name'] . ' (' . $it['unit_name'] . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="quantity">Jumlah *</label>
                <input type="number" class="form-control" id="quantity" name="quantity" min="1" max="1000000" step="1" value="<?= e($in['quantity']) ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="unit_price">Harga satuan (Rp) *</label>
                <input type="number" class="form-control" id="unit_price" name="unit_price" min="0" step="0.01" value="<?= e($in['unit_price']) ?>" required>
            </div>

            <div class="col-md-6">
                <label class="form-label" for="source">Asal barang *</label>
                <input type="text" class="form-control" id="source" name="source" maxlength="150" list="supplier-list" placeholder="Pemasok, hibah, pengembalian unit, dll." value="<?= e($in['source']) ?>" required>
                <datalist id="supplier-list">
                    <?php foreach ($pdo->query('SELECT company_name FROM suppliers WHERE is_active = 1 ORDER BY company_name') as $s): ?>
                        <option value="<?= e($s['company_name']) ?>"></option>
                    <?php endforeach; ?>
                </datalist>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="invoice_no">Nomor faktur</label>
                <input type="text" class="form-control" id="invoice_no" name="invoice_no" maxlength="50" value="<?= e($in['invoice_no']) ?>">
            </div>

            <div class="col-md-6">
                <label class="form-label" for="batch_no">Nomor batch <span class="expiry-mark d-none">*</span></label>
                <input type="text" class="form-control" id="batch_no" name="batch_no" maxlength="50" value="<?= e($in['batch_no']) ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="expiry_date">Tanggal kedaluwarsa <span class="expiry-mark d-none">*</span></label>
                <input type="date" class="form-control" id="expiry_date" name="expiry_date" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" value="<?= e($in['expiry_date']) ?>">
            </div>

            <div class="col-md-6">
                <label class="form-label" for="proof">Bukti penerimaan (PDF/JPG/PNG, maks. 2 MB)</label>
                <input type="file" class="form-control" id="proof" name="proof" accept=".pdf,.jpg,.jpeg,.png">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="notes">Keterangan</label>
                <input type="text" class="form-control" id="notes" name="notes" maxlength="255" value="<?= e($in['notes']) ?>">
            </div>

            <div class="col-12 d-flex gap-2">
                <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Simpan</button>
                <a href="<?= e(url('modules/transaksi/barang-masuk.php')) ?>" class="btn btn-light">Batal</a>
            </div>
        </form>
    </div>
</div>
<?php
// Barang berkedaluwarsa -> batch & tanggal jadi wajib; harga terisi dari master barang
$pageScripts = <<<'JS'
<script>
(function () {
    var item = document.getElementById('item_id');
    function sync(fillPrice) {
        var opt = item.options[item.selectedIndex];
        var needs = opt.dataset.expiry === '1';
        document.getElementById('batch_no').required = needs;
        document.getElementById('expiry_date').required = needs;
        document.querySelectorAll('.expiry-mark').forEach(function (m) { m.classList.toggle('d-none', !needs); });
        if (fillPrice && opt.dataset.price) document.getElementById('unit_price').value = opt.dataset.price;
    }
    item.addEventListener('change', function () { sync(true); });
    sync(false);
})();
</script>
JS;
require __DIR__ . '/../../layouts/footer.php';
