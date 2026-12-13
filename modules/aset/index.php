<?php
/**
 * MODUL  : Master Data Aset Tetap – CRUD, upload foto, filter, pencarian, pagination
 * PEMILIK: Anggota 5
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_IPSRS, ROLE_MANAJEMEN]);
require_once __DIR__ . '/_helpers.php';

// Ambil daftar kategori aktif & unit/ruangan rumah sakit (milik Anggota 2)
$categories = $pdo->query(
    'SELECT id, code, name, requires_calibration FROM asset_categories WHERE is_active = 1 ORDER BY name ASC'
)->fetchAll();

// Deteksi kolom nama & kode pada tabel hospital_units agar aman di berbagai variasi skema Anggota 2
$unitCols    = $pdo->query('SHOW COLUMNS FROM hospital_units')->fetchAll(PDO::FETCH_COLUMN);
$unitNameCol = null;
foreach (['name', 'unit_name', 'nama_unit', 'title', 'label'] as $cand) {
    if (in_array($cand, $unitCols, true)) {
        $unitNameCol = $cand;
        break;
    }
}
$hasUnitCode = in_array('unit_code', $unitCols, true);
$hasUnitDesc = in_array('description', $unitCols, true);

$unitSelect = 'id'
    . ($hasUnitCode ? ', unit_code' : ", '' AS unit_code")
    . ($unitNameCol ? ", `{$unitNameCol}` AS name" : ', id AS name')
    . ($hasUnitDesc ? ', description' : ", '' AS description");

$units   = $pdo->query("SELECT {$unitSelect} FROM hospital_units ORDER BY " . ($unitNameCol ? "`{$unitNameCol}` ASC" : 'id ASC'))->fetchAll();
$unitMap = [];
foreach ($units as $u) {
    $unitMap[(int) $u['id']] = $u;
}

// Cek apakah sedang mode Edit
$editId  = (int) ($_GET['edit'] ?? 0);
$editing = null;
if ($editId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM assets WHERE id = ?');
    $stmt->execute([$editId]);
    $editing = $stmt->fetch();
    if (!$editing) {
        flash('danger', 'Data aset tidak ditemukan.');
        redirect('modules/aset/index.php');
    }
}

$conditionOptions = ['Baik', 'Rusak Ringan', 'Rusak Berat'];
$usageOptions     = ['Aktif', 'Dalam Perbaikan', 'Tidak Dipakai', 'Dihapuskan'];

$form = [
    'id'                   => (int) ($editing['id'] ?? 0),
    'asset_code'           => $editing['asset_code'] ?? '(Otomatis AST-XXXXX)',
    'name'                 => $editing['name'] ?? '',
    'category_id'          => (int) ($editing['category_id'] ?? ($categories[0]['id'] ?? 0)),
    'brand'                => $editing['brand'] ?? '',
    'model_type'           => $editing['model_type'] ?? '',
    'serial_number'        => $editing['serial_number'] ?? '',
    'purchase_year'        => $editing['purchase_year'] ?? date('Y'),
    'acquisition_date'     => $editing['acquisition_date'] ?? date('Y-m-d'),
    'acquisition_price'    => isset($editing['acquisition_price']) ? (string) (float) $editing['acquisition_price'] : '0',
    'funding_source'       => $editing['funding_source'] ?? 'APBD / BLUD RS',
    'unit_id'              => (int) ($editing['unit_id'] ?? ($units[0]['id'] ?? 0)),
    'person_in_charge'     => $editing['person_in_charge'] ?? '',
    'condition_status'     => $editing['condition_status'] ?? 'Baik',
    'usage_status'         => $editing['usage_status'] ?? 'Aktif',
    'requires_calibration' => isset($editing['requires_calibration']) ? (int) $editing['requires_calibration'] : 0,
    'photo_path'           => $editing['photo_path'] ?? '',
    'notes'                => $editing['notes'] ?? '',
];
$errors = [];

/**
 * Helper upload foto aset ke folder uploads/aset
 */
$handleAssetPhotoUpload = static function (array $file, ?string $oldPath, array &$errors): ?string {
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return $oldPath ?: null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errors['photo'] = 'Gagal mengunggah foto aset (kode error: ' . (int) $file['error'] . ').';
        return $oldPath ?: null;
    }
    if (($file['size'] ?? 0) > 2 * 1024 * 1024) {
        $errors['photo'] = 'Ukuran foto maksimal 2 MB.';
        return $oldPath ?: null;
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = $finfo ? finfo_file($finfo, $file['tmp_name']) : '';
    if ($finfo) {
        finfo_close($finfo);
    }

    $allowedMime = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($allowedMime[$mime])) {
        $errors['photo'] = 'Format foto harus JPG, PNG, atau WEBP.';
        return $oldPath ?: null;
    }

    $uploadDir = __DIR__ . '/../../uploads/aset';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
        $errors['photo'] = 'Folder penyimpanan foto (uploads/aset) tidak dapat dibuat.';
        return $oldPath ?: null;
    }

    $fileName = 'aset_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $allowedMime[$mime];
    $destPath = $uploadDir . '/' . $fileName;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        $errors['photo'] = 'Gagal memindahkan file foto ke folder uploads/aset.';
        return $oldPath ?: null;
    }

    // Hapus file foto lama jika diganti
    if ($oldPath && str_starts_with($oldPath, 'uploads/aset/')) {
        $oldFull = __DIR__ . '/../../' . $oldPath;
        if (is_file($oldFull)) {
            @unlink($oldFull);
        }
    }

    return 'uploads/aset/' . $fileName;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? 'save');

    if ($action === 'delete') {
        $delId = (int) ($_POST['id'] ?? 0);
        $stmt  = $pdo->prepare('SELECT id, asset_code, name, photo_path FROM assets WHERE id = ?');
        $stmt->execute([$delId]);
        $row = $stmt->fetch();
        if (!$row) {
            flash('danger', 'Data aset tidak ditemukan.');
            redirect('modules/aset/index.php');
        }
        try {
            $pdo->prepare('DELETE FROM assets WHERE id = ?')->execute([$delId]);
            if (!empty($row['photo_path']) && str_starts_with($row['photo_path'], 'uploads/aset/')) {
                $fullPhoto = __DIR__ . '/../../' . $row['photo_path'];
                if (is_file($fullPhoto)) {
                    @unlink($fullPhoto);
                }
            }
            log_activity('delete', 'aset', 'Menghapus aset ' . $row['asset_code'] . ' - ' . $row['name'], 'assets', $delId);
            flash('success', 'Aset ' . $row['asset_code'] . ' (' . $row['name'] . ') berhasil dihapus.');
        } catch (PDOException $e) {
            if (aset_is_fk_error($e)) {
                flash('warning', 'Aset ' . $row['name'] . ' tidak bisa dihapus karena masih memiliki riwayat transaksi/mutasi/pemeliharaan/kalibrasi.');
            } else {
                throw $e;
            }
        }
        redirect('modules/aset/index.php');
    }

    // Ambil & validasi input form
    $form['id']                   = (int) ($_POST['id'] ?? 0);
    $form['name']                 = trim((string) ($_POST['name'] ?? ''));
    $form['category_id']          = (int) ($_POST['category_id'] ?? 0);
    $form['brand']                = trim((string) ($_POST['brand'] ?? ''));
    $form['model_type']           = trim((string) ($_POST['model_type'] ?? ''));
    $form['serial_number']        = trim((string) ($_POST['serial_number'] ?? ''));
    $form['purchase_year']        = trim((string) ($_POST['purchase_year'] ?? ''));
    $form['acquisition_date']     = trim((string) ($_POST['acquisition_date'] ?? ''));
    $rawPrice                     = str_replace([' ', ','], ['', '.'], trim((string) ($_POST['acquisition_price'] ?? '0')));
    $form['acquisition_price']    = $rawPrice;
    $form['funding_source']       = trim((string) ($_POST['funding_source'] ?? ''));
    $form['unit_id']              = (int) ($_POST['unit_id'] ?? 0);
    $form['person_in_charge']     = trim((string) ($_POST['person_in_charge'] ?? ''));
    $form['condition_status']     = (string) ($_POST['condition_status'] ?? 'Baik');
    $form['usage_status']         = (string) ($_POST['usage_status'] ?? 'Aktif');
    $form['requires_calibration'] = !empty($_POST['requires_calibration']) ? 1 : 0;
    $form['notes']                = trim((string) ($_POST['notes'] ?? ''));

    if ($form['name'] === '' || mb_strlen($form['name']) > 150) {
        $errors['name'] = 'Nama aset wajib diisi (maksimal 150 karakter).';
    }

    $catCheck = $pdo->prepare('SELECT id FROM asset_categories WHERE id = ?');
    $catCheck->execute([$form['category_id']]);
    if ($form['category_id'] <= 0 || !$catCheck->fetchColumn()) {
        $errors['category_id'] = 'Kategori aset wajib dipilih.';
    }

    if ($form['unit_id'] <= 0 || !isset($unitMap[$form['unit_id']])) {
        $errors['unit_id'] = 'Lokasi / unit ruangan rumah sakit wajib dipilih.';
    }

    if ($form['purchase_year'] !== '' && !preg_match('/^(19|20)\d{2}$/', $form['purchase_year'])) {
        $errors['purchase_year'] = 'Tahun pembelian tidak valid (contoh: 2025).';
    }

    if ($form['acquisition_date'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $form['acquisition_date'])) {
        $errors['acquisition_date'] = 'Format tanggal perolehan tidak valid.';
    }

    if (!is_numeric($form['acquisition_price']) || (float) $form['acquisition_price'] < 0) {
        $errors['acquisition_price'] = 'Harga perolehan harus berupa angka >= 0.';
    }

    if (!in_array($form['condition_status'], $conditionOptions, true)) {
        $errors['condition_status'] = 'Kondisi aset tidak valid.';
    }

    if (!in_array($form['usage_status'], $usageOptions, true)) {
        $errors['usage_status'] = 'Status penggunaan tidak valid.';
    }

    $newPhotoPath = $handleAssetPhotoUpload($_FILES['photo'] ?? [], $form['photo_path'] ?: null, $errors);

    if (!$errors) {
        $brandVal    = $form['brand'] !== '' ? $form['brand'] : null;
        $typeVal     = $form['model_type'] !== '' ? $form['model_type'] : null;
        $serialVal   = $form['serial_number'] !== '' ? $form['serial_number'] : null;
        $yearVal     = $form['purchase_year'] !== '' ? (int) $form['purchase_year'] : null;
        $acqDateVal  = $form['acquisition_date'] !== '' ? $form['acquisition_date'] : null;
        $acqPriceVal = round((float) $form['acquisition_price'], 2);
        $fundingVal  = $form['funding_source'] !== '' ? $form['funding_source'] : null;
        $picVal      = $form['person_in_charge'] !== '' ? $form['person_in_charge'] : null;
        $notesVal    = $form['notes'] !== '' ? $form['notes'] : null;
        $userId      = current_user()['id'] ?? null;

        if ($form['id'] > 0) {
            $stmt = $pdo->prepare('SELECT asset_code FROM assets WHERE id = ?');
            $stmt->execute([$form['id']]);
            $code = (string) $stmt->fetchColumn();
            if ($code === '') {
                flash('danger', 'Data aset tidak ditemukan.');
                redirect('modules/aset/index.php');
            }

            $pdo->prepare(
                'UPDATE assets SET
                    name = ?, category_id = ?, brand = ?, model_type = ?, serial_number = ?,
                    purchase_year = ?, acquisition_date = ?, acquisition_price = ?, funding_source = ?,
                    unit_id = ?, person_in_charge = ?, condition_status = ?, usage_status = ?,
                    requires_calibration = ?, photo_path = ?, notes = ?
                 WHERE id = ?'
            )->execute([
                $form['name'], $form['category_id'], $brandVal, $typeVal, $serialVal,
                $yearVal, $acqDateVal, $acqPriceVal, $fundingVal,
                $form['unit_id'], $picVal, $form['condition_status'], $form['usage_status'],
                $form['requires_calibration'], $newPhotoPath, $notesVal, $form['id']
            ]);

            log_activity('update', 'aset', 'Mengubah data aset ' . $code . ' - ' . $form['name'], 'assets', $form['id']);
            flash('success', 'Data aset ' . $code . ' (' . $form['name'] . ') berhasil diperbarui.');
        } else {
            $pdo->beginTransaction();
            try {
                $code = generate_number('AST', 'assets', 'asset_code', false);
                $pdo->prepare(
                    'INSERT INTO assets (
                        asset_code, name, category_id, brand, model_type, serial_number,
                        purchase_year, acquisition_date, acquisition_price, funding_source,
                        unit_id, person_in_charge, condition_status, usage_status,
                        requires_calibration, photo_path, notes, created_by
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([
                    $code, $form['name'], $form['category_id'], $brandVal, $typeVal, $serialVal,
                    $yearVal, $acqDateVal, $acqPriceVal, $fundingVal,
                    $form['unit_id'], $picVal, $form['condition_status'], $form['usage_status'],
                    $form['requires_calibration'], $newPhotoPath, $notesVal, $userId
                ]);
                $newId = (int) $pdo->lastInsertId();
                $pdo->commit();

                log_activity('create', 'aset', 'Menambah aset tetap ' . $code . ' - ' . $form['name'], 'assets', $newId);
                flash('success', 'Aset tetap ' . $code . ' (' . $form['name'] . ') berhasil ditambahkan.');
            } catch (Throwable $e) {
                $pdo->rollBack();
                throw $e;
            }
        }
        redirect('modules/aset/index.php');
    } elseif ($form['id'] > 0) {
        $stmt = $pdo->prepare('SELECT asset_code FROM assets WHERE id = ?');
        $stmt->execute([$form['id']]);
        $form['asset_code'] = (string) ($stmt->fetchColumn() ?: $form['asset_code']);
    }
}

// ---- Filter, Pencarian & Pagination ----
$q          = trim((string) ($_GET['q'] ?? ''));
$catFilter  = (int) ($_GET['category_id'] ?? 0);
$condFilter = trim((string) ($_GET['condition'] ?? ''));
$page       = max(1, (int) ($_GET['page'] ?? 1));
$perPage    = 10;

$whereParts = [];
$params     = [];

if ($q !== '') {
    $whereParts[] = '(a.asset_code LIKE ? OR a.name LIKE ? OR a.brand LIKE ? OR a.model_type LIKE ? OR a.serial_number LIKE ? OR a.person_in_charge LIKE ?)';
    $like         = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like, $like);
}
if ($catFilter > 0) {
    $whereParts[] = 'a.category_id = ?';
    $params[]     = $catFilter;
}
if ($condFilter !== '' && in_array($condFilter, $conditionOptions, true)) {
    $whereParts[] = 'a.condition_status = ?';
    $params[]     = $condFilter;
}

$whereSql = $whereParts ? ('WHERE ' . implode(' AND ', $whereParts)) : '';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM assets a {$whereSql}");
$countStmt->execute($params);
$total      = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT a.*, c.name AS category_name, c.code AS category_code
     FROM assets a
     LEFT JOIN asset_categories c ON c.id = a.category_id
     {$whereSql}
     ORDER BY a.id DESC
     LIMIT {$perPage} OFFSET {$offset}"
);
$stmt->execute($params);
$assets = $stmt->fetchAll();

// Ringkasan cepat di bagian atas
$summary = $pdo->query(
    "SELECT
        COUNT(*) AS total_unit,
        COALESCE(SUM(acquisition_price), 0) AS total_nilai,
        SUM(CASE WHEN condition_status = 'Baik' THEN 1 ELSE 0 END) AS jml_baik,
        SUM(CASE WHEN condition_status <> 'Baik' THEN 1 ELSE 0 END) AS jml_rusak
     FROM assets"
)->fetch();

$pageUrl = static function (int $p) use ($q, $catFilter, $condFilter): string {
    return url('modules/aset/index.php?' . http_build_query(array_filter([
        'q'           => $q !== '' ? $q : null,
        'category_id' => $catFilter > 0 ? $catFilter : null,
        'condition'   => $condFilter !== '' ? $condFilter : null,
        'page'        => $p,
    ])));
};

$invalid  = static fn(string $f): string => isset($errors[$f]) ? ' is-invalid' : '';
$feedback = static fn(string $f): string => isset($errors[$f]) ? '<div class="invalid-feedback">' . e($errors[$f]) . '</div>' : '';

$conditionBadge = static function (string $cond): string {
    return match ($cond) {
        'Baik'         => 'text-bg-success',
        'Rusak Ringan' => 'text-bg-warning text-dark',
        'Rusak Berat'  => 'text-bg-danger',
        default        => 'text-bg-secondary',
    };
};

$pageTitle = 'Master Data Aset';
require __DIR__ . '/../../layouts/header.php';
?>

<!-- Kartu Ringkasan Aset -->
<div class="row g-3 mb-3">
    <div class="col-sm-6 col-xl-3">
        <div class="card">
            <div class="card-body">
                <div class="small text-muted">Total Aset Tetap</div>
                <div class="fs-4 fw-bold"><?= number_format((int) ($summary['total_unit'] ?? 0), 0, ',', '.') ?> <span class="fs-6 fw-normal text-muted">Unit</span></div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card">
            <div class="card-body">
                <div class="small text-muted">Total Nilai Perolehan</div>
                <div class="fs-5 fw-bold text-primary"><?= e(aset_rupiah($summary['total_nilai'] ?? 0)) ?></div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card">
            <div class="card-body">
                <div class="small text-muted">Kondisi Baik</div>
                <div class="fs-4 fw-bold text-success"><?= number_format((int) ($summary['jml_baik'] ?? 0), 0, ',', '.') ?></div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card">
            <div class="card-body">
                <div class="small text-muted">Perlu Perhatian (Rusak)</div>
                <div class="fs-4 fw-bold text-danger"><?= number_format((int) ($summary['jml_rusak'] ?? 0), 0, ',', '.') ?></div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <!-- Form Tambah / Edit Aset -->
    <div class="col-xl-4">
        <div class="card">
            <div class="card-header d-flex align-items-center justify-content-between">
                <span><?= $form['id'] > 0 ? 'Edit Data Aset' : 'Tambah Aset Tetap' ?></span>
                <?php if ($form['id'] > 0): ?>
                    <a href="<?= e(url('modules/aset/index.php')) ?>" class="btn btn-sm btn-outline-secondary">Batal Edit</a>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <form method="post" enctype="multipart/form-data" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">
                    <input type="hidden" name="photo_path" value="<?= e($form['photo_path']) ?>">

                    <div class="mb-3">
                        <label class="form-label" for="asset_code">Kode Aset</label>
                        <input type="text" id="asset_code" class="form-control bg-light" value="<?= e($form['asset_code']) ?>" readonly disabled>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="name">Nama Aset <span class="text-danger">*</span></label>
                        <input type="text" id="name" name="name" maxlength="150" class="form-control<?= $invalid('name') ?>" value="<?= e($form['name']) ?>" placeholder="Mis. Patient Monitor / USG / AC Split" required>
                        <?= $feedback('name') ?>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="category_id">Kategori Aset <span class="text-danger">*</span></label>
                        <select id="category_id" name="category_id" class="form-select<?= $invalid('category_id') ?>" required>
                            <option value="">-- Pilih Kategori --</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= (int) $cat['id'] ?>" data-cal="<?= (int) $cat['requires_calibration'] ?>" <?= (int) $form['category_id'] === (int) $cat['id'] ? 'selected' : '' ?>>
                                    <?= e($cat['name']) ?> (<?= e($cat['code']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?= $feedback('category_id') ?>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <label class="form-label" for="brand">Merek</label>
                            <input type="text" id="brand" name="brand" maxlength="100" class="form-control" value="<?= e($form['brand']) ?>" placeholder="Mis. Mindray / GE">
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="model_type">Tipe / Model</label>
                            <input type="text" id="model_type" name="model_type" maxlength="100" class="form-control" value="<?= e($form['model_type']) ?>" placeholder="Mis. iMEC12">
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-sm-7">
                            <label class="form-label" for="serial_number">Nomor Seri</label>
                            <input type="text" id="serial_number" name="serial_number" maxlength="100" class="form-control" value="<?= e($form['serial_number']) ?>" placeholder="SN / No. Pabrik">
                        </div>
                        <div class="col-sm-5">
                            <label class="form-label" for="purchase_year">Tahun Beli</label>
                            <input type="number" id="purchase_year" name="purchase_year" min="1990" max="2099" class="form-control<?= $invalid('purchase_year') ?>" value="<?= e((string) $form['purchase_year']) ?>" placeholder="2026">
                            <?= $feedback('purchase_year') ?>
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <label class="form-label" for="acquisition_date">Tanggal Perolehan</label>
                            <input type="date" id="acquisition_date" name="acquisition_date" class="form-control<?= $invalid('acquisition_date') ?>" value="<?= e((string) $form['acquisition_date']) ?>">
                            <?= $feedback('acquisition_date') ?>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="acquisition_price">Harga Perolehan (Rp)</label>
                            <input type="number" step="0.01" min="0" id="acquisition_price" name="acquisition_price" class="form-control<?= $invalid('acquisition_price') ?>" value="<?= e((string) $form['acquisition_price']) ?>">
                            <?= $feedback('acquisition_price') ?>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="funding_source">Sumber Dana</label>
                        <input type="text" id="funding_source" name="funding_source" maxlength="100" class="form-control" value="<?= e($form['funding_source']) ?>" placeholder="Mis. Dana RS / Hibah / APBD">
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="unit_id">Lokasi / Unit Ruangan <span class="text-danger">*</span></label>
                        <select id="unit_id" name="unit_id" class="form-select<?= $invalid('unit_id') ?>" required>
                            <option value="">-- Pilih Ruangan / Unit --</option>
                            <?php foreach ($units as $u): ?>
                                <?php
                                $labelUnit = ($u['name'] ?? ('Unit #' . $u['id']))
                                    . (!empty($u['unit_code']) ? ' (' . $u['unit_code'] . ')' : '');
                                ?>
                                <option value="<?= (int) $u['id'] ?>" <?= (int) $form['unit_id'] === (int) $u['id'] ? 'selected' : '' ?>>
                                    <?= e($labelUnit) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?= $feedback('unit_id') ?>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="person_in_charge">Penanggung Jawab</label>
                        <input type="text" id="person_in_charge" name="person_in_charge" maxlength="100" class="form-control" value="<?= e($form['person_in_charge']) ?>" placeholder="Nama petugas / kepala ruangan">
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <label class="form-label" for="condition_status">Kondisi Aset</label>
                            <select id="condition_status" name="condition_status" class="form-select<?= $invalid('condition_status') ?>">
                                <?php foreach ($conditionOptions as $cond): ?>
                                    <option value="<?= e($cond) ?>" <?= $form['condition_status'] === $cond ? 'selected' : '' ?>><?= e($cond) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?= $feedback('condition_status') ?>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="usage_status">Status Penggunaan</label>
                            <select id="usage_status" name="usage_status" class="form-select<?= $invalid('usage_status') ?>">
                                <?php foreach ($usageOptions as $st): ?>
                                    <option value="<?= e($st) ?>" <?= $form['usage_status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?= $feedback('usage_status') ?>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="photo">Foto Aset (Opsional, maks 2 MB)</label>
                        <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp" class="form-control<?= $invalid('photo') ?>">
                        <?= $feedback('photo') ?>
                        <?php if (!empty($form['photo_path'])): ?>
                            <div class="mt-2 d-flex align-items-center gap-2">
                                <img src="<?= e(url($form['photo_path'])) ?>" alt="Foto Aset" class="rounded border" style="width:56px;height:56px;object-fit:cover;">
                                <span class="small text-muted">Foto saat ini tersimpan</span>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="notes">Catatan Tambahan</label>
                        <textarea id="notes" name="notes" rows="2" class="form-control" placeholder="Keterangan spesifik aset..."><?= e($form['notes']) ?></textarea>
                    </div>

                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" role="switch" id="requires_calibration" name="requires_calibration" value="1" <?= $form['requires_calibration'] ? 'checked' : '' ?>>
                        <label class="form-check-label" for="requires_calibration">Alat Kesehatan Wajib Kalibrasi</label>
                    </div>

                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="bi bi-save me-1"></i><?= $form['id'] > 0 ? 'Perbarui Aset' : 'Simpan Aset' ?>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Daftar Data Aset -->
    <div class="col-xl-8">
        <div class="card">
            <div class="card-header d-flex align-items-center justify-content-between">
                <span>Daftar Aset Tetap <span class="badge text-bg-light ms-1"><?= number_format($total, 0, ',', '.') ?></span></span>
            </div>

            <div class="card-body border-bottom">
                <form method="get" class="row g-2">
                    <div class="col-md-5">
                        <input type="search" name="q" value="<?= e($q) ?>" class="form-control" placeholder="Cari kode, nama, merek, seri, PJ...">
                    </div>
                    <div class="col-md-3">
                        <select name="category_id" class="form-select">
                            <option value="0">Semua Kategori</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= (int) $cat['id'] ?>" <?= $catFilter === (int) $cat['id'] ? 'selected' : '' ?>>
                                    <?= e($cat['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="condition" class="form-select">
                            <option value="">Semua Kondisi</option>
                            <?php foreach ($conditionOptions as $cond): ?>
                                <option value="<?= e($cond) ?>" <?= $condFilter === $cond ? 'selected' : '' ?>><?= e($cond) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex gap-1">
                        <button type="submit" class="btn btn-outline-primary w-100"><i class="bi bi-search"></i></button>
                        <?php if ($q !== '' || $catFilter > 0 || $condFilter !== ''): ?>
                            <a href="<?= e(url('modules/aset/index.php')) ?>" class="btn btn-outline-secondary" title="Reset"><i class="bi bi-x-lg"></i></a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                    <tr>
                        <th>Kode & Foto</th>
                        <th>Nama & Spesifikasi</th>
                        <th>Lokasi & PJ</th>
                        <th>Perolehan</th>
                        <th>Kondisi & Status</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (!$assets): ?>
                        <tr><td colspan="6" class="text-center text-muted py-4">Belum ada data aset tetap yang tersimpan.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($assets as $a): ?>
                        <?php $uInfo = $unitMap[(int) $a['unit_id']] ?? null; ?>
                        <tr>
                            <td class="text-nowrap">
                                <div class="d-flex align-items-center gap-2">
                                    <?php if (!empty($a['photo_path'])): ?>
                                        <img src="<?= e(url($a['photo_path'])) ?>" alt="<?= e($a['name']) ?>" class="rounded border" style="width:42px;height:42px;object-fit:cover;">
                                    <?php else: ?>
                                        <div class="rounded border bg-light d-flex align-items-center justify-content-center text-muted" style="width:42px;height:42px;">
                                            <i class="bi bi-box-seam"></i>
                                        </div>
                                    <?php endif; ?>
                                    <div>
                                        <div class="fw-semibold"><code><?= e($a['asset_code']) ?></code></div>
                                        <?php if ((int) $a['requires_calibration'] === 1): ?>
                                            <span class="badge text-bg-info" style="font-size:0.7rem;">Wajib Kalibrasi</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="fw-semibold"><?= e($a['name']) ?></div>
                                <div class="small text-muted">
                                    <?= e($a['category_name'] ?? '-') ?>
                                    <?php if (!empty($a['brand']) || !empty($a['model_type'])): ?>
                                        • <?= e(trim(($a['brand'] ?? '') . ' ' . ($a['model_type'] ?? ''))) ?>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($a['serial_number'])): ?>
                                    <div class="small text-muted">SN: <code><?= e($a['serial_number']) ?></code></div>
                                <?php endif; ?>
                            </td>
                            <td class="small">
                                <div class="fw-semibold"><?= e($uInfo['name'] ?? ('Unit #' . $a['unit_id'])) ?></div>
                                <div class="text-muted">PJ: <?= e($a['person_in_charge'] ?: '-') ?></div>
                            </td>
                            <td class="small text-nowrap">
                                <div class="fw-semibold"><?= e(aset_rupiah($a['acquisition_price'])) ?></div>
                                <div class="text-muted"><?= e($a['purchase_year'] ?: '-') ?><?= !empty($a['funding_source']) ? ' • ' . e($a['funding_source']) : '' ?></div>
                            </td>
                            <td class="text-nowrap">
                                <span class="badge <?= $conditionBadge((string) $a['condition_status']) ?>"><?= e($a['condition_status']) ?></span>
                                <div class="small text-muted mt-1"><?= e($a['usage_status']) ?></div>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="<?= e(url('modules/aset/index.php?edit=' . (int) $a['id'])) ?>" class="btn btn-sm btn-outline-primary" title="Edit">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <form method="post" class="d-inline"
                                      data-confirm-title="Hapus aset tetap?"
                                      data-confirm="Aset <?= e($a['asset_code'] . ' - ' . $a['name']) ?> akan dihapus permanen."
                                      data-confirm-ok="Hapus"
                                      data-confirm-variant="danger">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                                    <button type="submit" name="action" value="delete" class="btn btn-sm btn-outline-danger" title="Hapus">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php aset_render_pagination($page, $totalPages, $total, $pageUrl); ?>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const catSelect = document.getElementById('category_id');
    const calSwitch = document.getElementById('requires_calibration');
    const isEditing = <?= $form['id'] > 0 ? 'true' : 'false' ?>;

    if (catSelect && calSwitch && !isEditing) {
        catSelect.addEventListener('change', function () {
            const opt = this.options[this.selectedIndex];
            if (!opt) return;
            calSwitch.checked = opt.getAttribute('data-cal') === '1';
        });
    }
});
</script>

<?php require __DIR__ . '/../../layouts/footer.php'; ?>