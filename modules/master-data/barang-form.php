<?php
/**
 * MODUL : Master Barang – tambah & edit barang
 * PEMILIK: Anggota 2
 * barang-form.php      -> tambah barang baru (kode BRG-XXXXX otomatis)
 * barang-form.php?id=5 -> edit barang id 5
 *
 * Catatan integrasi: jumlah stok TIDAK pernah diubah lewat halaman ini.
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_GUDANG]);
require_once __DIR__ . '/_helpers.php';

$id     = (int) ($_GET['id'] ?? 0);
$isEdit = $id > 0;

$existing = null;
if ($isEdit) {
    $stmt = $pdo->prepare('SELECT * FROM items WHERE id = ?');
    $stmt->execute([$id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        flash('danger', 'Data barang tidak ditemukan.');
        redirect('modules/master-data/barang.php');
    }
}

$categories  = md_get_categories();
$units       = md_get_units();
$itemTypes   = md_item_types();
$categoryIds = array_map('intval', array_column($categories, 'id'));
$unitIds     = array_map('intval', array_column($units, 'id'));

$data = [
    'item_code'     => $existing['item_code'] ?? '(Otomatis saat disimpan)',
    'name'          => $existing['name'] ?? '',
    'category_id'   => (int) ($existing['category_id'] ?? 0),
    'item_type'     => $existing['item_type'] ?? '',
    'unit_id'       => (int) ($existing['unit_id'] ?? 0),
    'brand'         => $existing['brand'] ?? '',
    'specification' => $existing['specification'] ?? '',
    'unit_price'    => isset($existing['unit_price']) ? (string) ((float) $existing['unit_price']) : '0',
    'min_stock'     => (int) ($existing['min_stock'] ?? 0),
    'max_stock'     => (int) ($existing['max_stock'] ?? 0),
    'has_expiry'    => (int) ($existing['has_expiry'] ?? 0),
    'expiry_date'   => $existing['expiry_date'] ?? '',
    'is_active'     => (int) ($existing['is_active'] ?? 1),
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $data['name']          = trim((string) ($_POST['name'] ?? ''));
    $data['category_id']   = (int) ($_POST['category_id'] ?? 0);
    $data['item_type']     = trim((string) ($_POST['item_type'] ?? ''));
    $data['unit_id']       = (int) ($_POST['unit_id'] ?? 0);
    $data['brand']         = trim((string) ($_POST['brand'] ?? ''));
    $data['specification'] = trim((string) ($_POST['specification'] ?? ''));
    $rawPrice              = str_replace([',', ' '], ['.', ''], trim((string) ($_POST['unit_price'] ?? '0')));
    $data['unit_price']    = $rawPrice;
    $rawMin                = trim((string) ($_POST['min_stock'] ?? '0'));
    $rawMax                = trim((string) ($_POST['max_stock'] ?? '0'));
    $data['min_stock']     = is_numeric($rawMin) ? (int) $rawMin : -1;
    $data['max_stock']     = is_numeric($rawMax) ? (int) $rawMax : -1;
    $data['has_expiry']    = isset($_POST['has_expiry']) ? 1 : 0;
    $data['expiry_date']   = trim((string) ($_POST['expiry_date'] ?? ''));
    $data['is_active']     = isset($_POST['is_active']) ? 1 : 0;

    // ---- Validasi ----
    if ($data['name'] === '' || mb_strlen($data['name']) > 150) {
        $errors['name'] = 'Nama barang wajib diisi (maksimal 150 karakter).';
    }
    if (!in_array($data['category_id'], $categoryIds, true)) {
        $errors['category_id'] = 'Pilih kategori barang yang valid.';
    }
    if (!array_key_exists($data['item_type'], $itemTypes)) {
        $errors['item_type'] = 'Pilih jenis barang yang valid.';
    }
    if (!in_array($data['unit_id'], $unitIds, true)) {
        $errors['unit_id'] = 'Pilih satuan barang yang valid.';
    }
    if (mb_strlen($data['brand']) > 100) {
        $errors['brand'] = 'Merek maksimal 100 karakter.';
    }
    if (!is_numeric($rawPrice) || (float) $rawPrice < 0) {
        $errors['unit_price'] = 'Harga satuan harus berupa angka >= 0.';
    }
    if ($rawMin === '' || !ctype_digit($rawMin)) {
        $errors['min_stock'] = 'Stok minimum harus berupa bilangan bulat >= 0.';
    }
    if ($rawMax === '' || !ctype_digit($rawMax)) {
        $errors['max_stock'] = 'Stok maksimum harus berupa bilangan bulat >= 0.';
    } elseif (!isset($errors['min_stock']) && $data['max_stock'] > 0 && $data['max_stock'] < $data['min_stock']) {
        $errors['max_stock'] = 'Stok maksimum tidak boleh lebih kecil dari stok minimum (atau isi 0 jika tanpa batas).';
    }

    if ($data['has_expiry'] === 1) {
        if ($data['expiry_date'] === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['expiry_date'])) {
            $errors['expiry_date'] = 'Masukkan tanggal kedaluwarsa yang valid.';
        } else {
            [$y, $m, $d] = array_map('intval', explode('-', $data['expiry_date']));
            if (!checkdate($m, $d, $y)) {
                $errors['expiry_date'] = 'Tanggal kedaluwarsa tidak valid.';
            }
        }
    } else {
        $data['expiry_date'] = null;
    }

    if (!$errors) {
        $priceVal = round((float) $rawPrice, 2);
        $brandVal = $data['brand'] !== '' ? $data['brand'] : null;
        $specVal  = $data['specification'] !== '' ? $data['specification'] : null;
        $expVal   = $data['has_expiry'] === 1 ? $data['expiry_date'] : null;

        if ($isEdit) {
            $pdo->prepare(
                'UPDATE items
                 SET name = ?, category_id = ?, item_type = ?, unit_id = ?, brand = ?,
                     specification = ?, unit_price = ?, min_stock = ?, max_stock = ?,
                     has_expiry = ?, expiry_date = ?, is_active = ?
                 WHERE id = ?'
            )->execute([
                $data['name'], $data['category_id'], $data['item_type'], $data['unit_id'], $brandVal,
                $specVal, $priceVal, $data['min_stock'], $data['max_stock'],
                $data['has_expiry'], $expVal, $data['is_active'], $id,
            ]);

            log_activity('update', 'master-data', 'Mengubah barang ' . $existing['item_code'] . ' - ' . $data['name'], 'items', $id);
            flash('success', 'Data barang ' . $existing['item_code'] . ' berhasil diperbarui.');
        } else {
            $pdo->beginTransaction();
            try {
                $code = generate_number('BRG', 'items', 'item_code', false);
                $pdo->prepare(
                    'INSERT INTO items
                        (item_code, name, category_id, item_type, unit_id, brand, specification,
                         unit_price, min_stock, max_stock, has_expiry, expiry_date, is_active, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([
                    $code, $data['name'], $data['category_id'], $data['item_type'], $data['unit_id'], $brandVal, $specVal,
                    $priceVal, $data['min_stock'], $data['max_stock'], $data['has_expiry'], $expVal, $data['is_active'],
                    current_user()['id'],
                ]);
                $newId = (int) $pdo->lastInsertId();
                $pdo->commit();

                log_activity('create', 'master-data', 'Menambah barang ' . $code . ' - ' . $data['name'], 'items', $newId);
                flash('success', 'Barang ' . $code . ' (' . $data['name'] . ') berhasil ditambahkan.');
            } catch (Throwable $e) {
                $pdo->rollBack();
                throw $e;
            }
        }
        redirect('modules/master-data/barang.php');
    }
}

$invalid  = static fn(string $f): string => isset($errors[$f]) ? ' is-invalid' : '';
$feedback = static fn(string $f): string => isset($errors[$f]) ? '<div class="invalid-feedback">' . e($errors[$f]) . '</div>' : '';

$pageTitle = $isEdit ? 'Edit Barang' : 'Tambah Barang';
require __DIR__ . '/../../layouts/header.php';
?>

<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb small mb-0">
        <li class="breadcrumb-item"><a href="<?= e(url('modules/master-data/barang.php')) ?>">Master Barang</a></li>
        <li class="breadcrumb-item active"><?= e($pageTitle) ?></li>
    </ol>
</nav>

<div class="card" style="max-width: 860px">
    <div class="card-header"><?= e($pageTitle) ?></div>
    <div class="card-body">
        <?php if ($errors): ?>
            <div class="alert alert-danger py-2 small">Periksa kembali isian yang ditandai merah.</div>
        <?php endif; ?>

        <div class="alert alert-info py-2 small mb-3">
            <i class="bi bi-info-circle me-1"></i>
            Jumlah stok tidak diatur di halaman Master Barang; perubahan stok hanya dilakukan melalui modul Transaksi Logistik.
        </div>

        <form method="post" novalidate>
            <?= csrf_field() ?>

            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label" for="item_code">Kode Barang</label>
                    <input type="text" id="item_code" class="form-control bg-light" value="<?= e($data['item_code']) ?>" readonly disabled>
                    <div class="form-text">Dibuat otomatis dengan format <code>BRG-00001</code>.</div>
                </div>
                <div class="col-md-8">
                    <label class="form-label" for="name">Nama Barang <span class="text-danger">*</span></label>
                    <input type="text" id="name" name="name" maxlength="150" class="form-control<?= $invalid('name') ?>" value="<?= e($data['name']) ?>" required>
                    <?= $feedback('name') ?>
                </div>

                <div class="col-md-4">
                    <label class="form-label" for="category_id">Kategori <span class="text-danger">*</span></label>
                    <select id="category_id" name="category_id" class="form-select<?= $invalid('category_id') ?>" required>
                        <option value="">Pilih kategori</option>
                        <?php foreach ($categories as $c): ?>
                            <option value="<?= (int) $c['id'] ?>" <?= $data['category_id'] === (int) $c['id'] ? 'selected' : '' ?>>
                                <?= e($c['category_code'] . ' - ' . $c['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?= $feedback('category_id') ?>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="item_type">Jenis Barang <span class="text-danger">*</span></label>
                    <select id="item_type" name="item_type" class="form-select<?= $invalid('item_type') ?>" required>
                        <option value="">Pilih jenis</option>
                        <?php foreach ($itemTypes as $k => $label): ?>
                            <option value="<?= e($k) ?>" <?= $data['item_type'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $feedback('item_type') ?>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="unit_id">Satuan <span class="text-danger">*</span></label>
                    <select id="unit_id" name="unit_id" class="form-select<?= $invalid('unit_id') ?>" required>
                        <option value="">Pilih satuan</option>
                        <?php foreach ($units as $u): ?>
                            <option value="<?= (int) $u['id'] ?>" <?= $data['unit_id'] === (int) $u['id'] ? 'selected' : '' ?>>
                                <?= e($u['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?= $feedback('unit_id') ?>
                </div>

                <div class="col-md-6">
                    <label class="form-label" for="brand">Merek</label>
                    <input type="text" id="brand" name="brand" maxlength="100" class="form-control<?= $invalid('brand') ?>" value="<?= e($data['brand']) ?>" placeholder="Mis. Sensi, Omron, Terumo">
                    <?= $feedback('brand') ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="unit_price">Harga Satuan (Rp) <span class="text-danger">*</span></label>
                    <input type="number" id="unit_price" name="unit_price" min="0" step="0.01" class="form-control<?= $invalid('unit_price') ?>" value="<?= e($data['unit_price']) ?>" required>
                    <?= $feedback('unit_price') ?>
                </div>

                <div class="col-md-4">
                    <label class="form-label" for="min_stock">Stok Minimum <span class="text-danger">*</span></label>
                    <input type="number" id="min_stock" name="min_stock" min="0" step="1" class="form-control<?= $invalid('min_stock') ?>" value="<?= e($data['min_stock']) ?>" required>
                    <?= $feedback('min_stock') ?>
                    <div class="form-text">Batas pemicu indikator stok menipis.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="max_stock">Stok Maksimum <span class="text-danger">*</span></label>
                    <input type="number" id="max_stock" name="max_stock" min="0" step="1" class="form-control<?= $invalid('max_stock') ?>" value="<?= e($data['max_stock']) ?>" required>
                    <?= $feedback('max_stock') ?>
                    <div class="form-text">Isi 0 jika tidak ada batas maksimum.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label d-block">Kedaluwarsa</label>
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" role="switch" id="has_expiry" name="has_expiry" value="1"
                            <?= $data['has_expiry'] ? 'checked' : '' ?>>
                        <label class="form-check-label" for="has_expiry">Memiliki tanggal kedaluwarsa</label>
                    </div>
                    <div id="expiryDateWrapper">
                        <input type="date" id="expiry_date" name="expiry_date" class="form-control<?= $invalid('expiry_date') ?>" value="<?= e($data['expiry_date'] ?? '') ?>">
                        <?= $feedback('expiry_date') ?>
                    </div>
                </div>

                <div class="col-12">
                    <label class="form-label" for="specification">Spesifikasi</label>
                    <textarea id="specification" name="specification" rows="3" class="form-control" placeholder="Ukuran, bahan, isi kemasan, atau catatan teknis lainnya"><?= e($data['specification']) ?></textarea>
                </div>

                <div class="col-12">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1"
                            <?= $data['is_active'] ? 'checked' : '' ?>>
                        <label class="form-check-label" for="is_active">Barang aktif (tersedia untuk transaksi &amp; pengadaan)</label>
                    </div>
                </div>
            </div>

            <div class="d-flex gap-2 mt-4">
                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Simpan</button>
                <a href="<?= e(url('modules/master-data/barang.php')) ?>" class="btn btn-outline-secondary">Batal</a>
            </div>
        </form>
    </div>
</div>

<?php
$pageScripts = '<script>
(function () {
    var toggle = document.getElementById("has_expiry");
    var wrap   = document.getElementById("expiryDateWrapper");
    var input  = document.getElementById("expiry_date");
    function sync() {
        wrap.style.display = toggle.checked ? "" : "none";
        input.disabled = !toggle.checked;
    }
    toggle.addEventListener("change", sync);
    sync();
})();
</script>';
require __DIR__ . '/../../layouts/footer.php';
