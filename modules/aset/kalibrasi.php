<?php
/**
 * MODUL  : Kalibrasi Alat Kesehatan – Jadwal, sertifikat, hasil & notifikasi jatuh tempo
 * PEMILIK: Anggota 5
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_IPSRS, ROLE_MANAJEMEN]);
require_once __DIR__ . '/_helpers.php';

// Deteksi kolom nama unit pada tabel hospital_units (milik Anggota 2)
$unitCols    = $pdo->query('SHOW COLUMNS FROM hospital_units')->fetchAll(PDO::FETCH_COLUMN);
$unitNameCol = null;
foreach (['name', 'unit_name', 'nama_unit', 'title', 'label'] as $cand) {
    if (in_array($cand, $unitCols, true)) {
        $unitNameCol = $cand;
        break;
    }
}
$unitSelectExpr = $unitNameCol ? "u.`{$unitNameCol}` AS unit_name" : "CONCAT('Unit #', a.unit_id) AS unit_name";

// Ambil daftar aset (prioritas yang wajib kalibrasi, tapi semua aset tetap bisa dipilih)
$assetList = $pdo->query(
    "SELECT a.id, a.asset_code, a.name, a.brand, a.model_type, a.serial_number,
            a.requires_calibration, c.name AS category_name, {$unitSelectExpr}
     FROM assets a
     LEFT JOIN asset_categories c ON c.id = a.category_id
     LEFT JOIN hospital_units u ON u.id = a.unit_id
     WHERE a.usage_status <> 'Dihapuskan'
     ORDER BY a.requires_calibration DESC, a.asset_code ASC"
)->fetchAll();

$assetMap = [];
foreach ($assetList as $al) {
    $assetMap[(int) $al['id']] = $al;
}

$resultOptions = ['Laik Pakai', 'Laik dengan Catatan', 'Tidak Laik Pakai'];
$statusOptions = ['Aktif', 'Akan Jatuh Tempo', 'Kedaluwarsa'];

/**
 * Menentukan status otomatis berdasarkan tanggal kalibrasi berikutnya jika user tidak memaksa status lain.
 */
$computeCalibrationStatus = static function (string $nextDate, string $chosenStatus, array $allowed): string {
    if (in_array($chosenStatus, $allowed, true) && $chosenStatus !== 'Aktif') {
        return $chosenStatus;
    }
    $today = date('Y-m-d');
    $soon  = date('Y-m-d', strtotime('+30 days'));
    if ($nextDate < $today) {
        return 'Kedaluwarsa';
    }
    if ($nextDate <= $soon) {
        return 'Akan Jatuh Tempo';
    }
    return 'Aktif';
};

// Status jatuh tempo dihitung dari catatan kalibrasi terbaru setiap aset aktif,
// bukan dari record lama atau nilai status yang tersimpan sebelumnya.
$latestCalibrationStmt = $pdo->query(
    "SELECT k.id, k.asset_id, k.next_calibration_date
     FROM calibration_records k
     JOIN assets a ON a.id = k.asset_id
     WHERE a.usage_status = 'Aktif'
       AND k.id = (
           SELECT k2.id
           FROM calibration_records k2
           WHERE k2.asset_id = k.asset_id
           ORDER BY k2.last_calibration_date DESC, k2.id DESC
           LIMIT 1
       )
     ORDER BY k.asset_id ASC"
);
$latestCalibrations = $latestCalibrationStmt->fetchAll();
foreach ($latestCalibrations as $latestCalibration) {
    $finalStatus = $computeCalibrationStatus(
        (string) $latestCalibration['next_calibration_date'],
        'Aktif',
        $statusOptions
    );
    $pdo->prepare('UPDATE calibration_records SET status = ? WHERE id = ?')
        ->execute([$finalStatus, (int) $latestCalibration['id']]);
}

$editId  = (int) ($_GET['edit'] ?? 0);
$editing = null;
if ($editId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM calibration_records WHERE id = ?');
    $stmt->execute([$editId]);
    $editing = $stmt->fetch();
    if (!$editing) {
        flash('danger', 'Data kalibrasi alat kesehatan tidak ditemukan.');
        redirect('modules/aset/kalibrasi.php');
    }
}

$defaultAssetId = 0;
foreach ($assetList as $al) {
    if ((int) $al['requires_calibration'] === 1) {
        $defaultAssetId = (int) $al['id'];
        break;
    }
}
if ($defaultAssetId === 0 && !empty($assetList)) {
    $defaultAssetId = (int) $assetList[0]['id'];
}

$form = [
    'id'                   => (int) ($editing['id'] ?? 0),
    'calibration_no'       => $editing['calibration_no'] ?? '(Otomatis KLB-XXXXX)',
    'asset_id'             => (int) ($editing['asset_id'] ?? $defaultAssetId),
    'last_calibration_date'=> $editing['last_calibration_date'] ?? date('Y-m-d'),
    'next_calibration_date'=> $editing['next_calibration_date'] ?? date('Y-m-d', strtotime('+1 year')),
    'provider_name'        => $editing['provider_name'] ?? '',
    'certificate_no'       => $editing['certificate_no'] ?? '',
    'calibration_result'   => $editing['calibration_result'] ?? 'Laik Pakai',
    'status'               => $editing['status'] ?? 'Aktif',
    'notes'                => $editing['notes'] ?? '',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? 'save');

    if ($action === 'delete') {
        $delId = (int) ($_POST['id'] ?? 0);
        $stmt  = $pdo->prepare('SELECT id, calibration_no FROM calibration_records WHERE id = ?');
        $stmt->execute([$delId]);
        $row = $stmt->fetch();
        if (!$row) {
            flash('danger', 'Data kalibrasi tidak ditemukan.');
            redirect('modules/aset/kalibrasi.php');
        }

        $pdo->prepare('DELETE FROM calibration_records WHERE id = ?')->execute([$delId]);
        log_activity('delete', 'aset', 'Menghapus catatan kalibrasi ' . $row['calibration_no'], 'calibration_records', $delId);
        flash('success', 'Catatan kalibrasi ' . $row['calibration_no'] . ' berhasil dihapus.');
        redirect('modules/aset/kalibrasi.php');
    }

    $form['id']                    = (int) ($_POST['id'] ?? 0);
    $form['asset_id']              = (int) ($_POST['asset_id'] ?? 0);
    $form['last_calibration_date'] = trim((string) ($_POST['last_calibration_date'] ?? ''));
    $form['next_calibration_date'] = trim((string) ($_POST['next_calibration_date'] ?? ''));
    $form['provider_name']         = trim((string) ($_POST['provider_name'] ?? ''));
    $form['certificate_no']        = trim((string) ($_POST['certificate_no'] ?? ''));
    $form['calibration_result']    = (string) ($_POST['calibration_result'] ?? 'Laik Pakai');
    $form['status']                = (string) ($_POST['status'] ?? 'Aktif');
    $form['notes']                 = trim((string) ($_POST['notes'] ?? ''));

    if ($form['asset_id'] <= 0 || !isset($assetMap[$form['asset_id']])) {
        $errors['asset_id'] = 'Alat kesehatan wajib dipilih.';
    }
    if ($form['last_calibration_date'] === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $form['last_calibration_date'])) {
        $errors['last_calibration_date'] = 'Tanggal kalibrasi terakhir wajib diisi.';
    }
    if ($form['next_calibration_date'] === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $form['next_calibration_date'])) {
        $errors['next_calibration_date'] = 'Jadwal kalibrasi berikutnya wajib diisi.';
    } elseif ($form['last_calibration_date'] !== '' && $form['next_calibration_date'] < $form['last_calibration_date']) {
        $errors['next_calibration_date'] = 'Jadwal kalibrasi berikutnya tidak boleh lebih awal dari tanggal kalibrasi terakhir.';
    }
    if ($form['provider_name'] === '' || mb_strlen($form['provider_name']) > 150) {
        $errors['provider_name'] = 'Nama penyedia / lembaga kalibrasi wajib diisi (maksimal 150 karakter).';
    }
    if (!in_array($form['calibration_result'], $resultOptions, true)) {
        $errors['calibration_result'] = 'Hasil kalibrasi tidak valid.';
    }
    if (!in_array($form['status'], $statusOptions, true)) {
        $errors['status'] = 'Status kalibrasi tidak valid.';
    }

    if (!$errors) {
        $certVal    = $form['certificate_no'] !== '' ? $form['certificate_no'] : null;
        $notesVal   = $form['notes'] !== '' ? $form['notes'] : null;
        $finalStat  = $computeCalibrationStatus($form['next_calibration_date'], $form['status'], $statusOptions);
        $userId     = current_user()['id'] ?? null;

        $pdo->beginTransaction();
        try {
            if ($form['id'] > 0) {
                $stmt = $pdo->prepare('SELECT calibration_no FROM calibration_records WHERE id = ?');
                $stmt->execute([$form['id']]);
                $calNo = (string) $stmt->fetchColumn();
                if ($calNo === '') {
                    $pdo->rollBack();
                    flash('danger', 'Data kalibrasi tidak ditemukan.');
                    redirect('modules/aset/kalibrasi.php');
                }

                $pdo->prepare(
                    'UPDATE calibration_records SET
                        asset_id = ?, last_calibration_date = ?, next_calibration_date = ?,
                        provider_name = ?, certificate_no = ?, calibration_result = ?,
                        status = ?, notes = ?
                     WHERE id = ?'
                )->execute([
                    $form['asset_id'], $form['last_calibration_date'], $form['next_calibration_date'],
                    $form['provider_name'], $certVal, $form['calibration_result'],
                    $finalStat, $notesVal, $form['id']
                ]);

                $recordId  = $form['id'];
                $logAction = 'update';
                $flashMsg  = 'Catatan kalibrasi ' . $calNo . ' berhasil diperbarui.';
            } else {
                $calNo = generate_number('KLB', 'calibration_records', 'calibration_no', false);
                $pdo->prepare(
                    'INSERT INTO calibration_records (
                        calibration_no, asset_id, last_calibration_date, next_calibration_date,
                        provider_name, certificate_no, calibration_result, status, notes, created_by
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([
                    $calNo, $form['asset_id'], $form['last_calibration_date'], $form['next_calibration_date'],
                    $form['provider_name'], $certVal, $form['calibration_result'], $finalStat, $notesVal, $userId
                ]);

                $recordId  = (int) $pdo->lastInsertId();
                $logAction = 'create';
                $flashMsg  = 'Catatan kalibrasi ' . $calNo . ' berhasil disimpan.';
            }

            // Pastikan aset tercatat wajib kalibrasi & perbarui status jika Tidak Laik Pakai
            if ($form['calibration_result'] === 'Tidak Laik Pakai') {
                $pdo->prepare("UPDATE assets SET requires_calibration = 1, usage_status = 'Tidak Dipakai', condition_status = 'Rusak Ringan' WHERE id = ?")
                    ->execute([$form['asset_id']]);
            } else {
                $pdo->prepare('UPDATE assets SET requires_calibration = 1 WHERE id = ?')
                    ->execute([$form['asset_id']]);
            }

            $pdo->commit();
            log_activity($logAction, 'aset', $flashMsg, 'calibration_records', $recordId);
            flash('success', $flashMsg);
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        redirect('modules/aset/kalibrasi.php');
    } elseif ($form['id'] > 0) {
        $stmt = $pdo->prepare('SELECT calibration_no FROM calibration_records WHERE id = ?');
        $stmt->execute([$form['id']]);
        $form['calibration_no'] = (string) ($stmt->fetchColumn() ?: $form['calibration_no']);
    }
}

// ---- Notifikasi Jadwal Kalibrasi (Kedaluwarsa & Akan Jatuh Tempo <= 30 hari) ----
$todayStr = date('Y-m-d');
$soonStr  = date('Y-m-d', strtotime('+30 days'));

$notifStmt = $pdo->prepare(
    "SELECT k.id, k.calibration_no, k.next_calibration_date, k.status, k.calibration_result,
            a.asset_code, a.name AS asset_name, {$unitSelectExpr}
     FROM calibration_records k
     JOIN assets a ON a.id = k.asset_id
     LEFT JOIN hospital_units u ON u.id = a.unit_id
     WHERE a.usage_status = 'Aktif'
       AND k.id = (
           SELECT k2.id
           FROM calibration_records k2
           WHERE k2.asset_id = k.asset_id
           ORDER BY k2.last_calibration_date DESC, k2.id DESC
           LIMIT 1
       )
       AND (k.next_calibration_date <= ? OR k.status IN ('Kedaluwarsa', 'Akan Jatuh Tempo'))
     ORDER BY k.next_calibration_date ASC
     LIMIT 8"
);
$notifStmt->execute([$soonStr]);
$dueNotifications = $notifStmt->fetchAll();

$expiredCount = 0;
$soonCount    = 0;
foreach ($dueNotifications as $n) {
    if ($n['next_calibration_date'] < $todayStr || $n['status'] === 'Kedaluwarsa') {
        $expiredCount++;
    } else {
        $soonCount++;
    }
}

// ---- Filter, Pencarian & Pagination Riwayat Kalibrasi ----
$q         = trim((string) ($_GET['q'] ?? ''));
$resultFlt = trim((string) ($_GET['result'] ?? ''));
$statusFlt = trim((string) ($_GET['status'] ?? ''));
$page      = max(1, (int) ($_GET['page'] ?? 1));
$perPage   = 10;

$whereParts = [];
$params     = [];

if ($q !== '') {
    $whereParts[] = '(k.calibration_no LIKE ? OR a.asset_code LIKE ? OR a.name LIKE ? OR k.provider_name LIKE ? OR k.certificate_no LIKE ?)';
    $like         = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
if ($resultFlt !== '' && in_array($resultFlt, $resultOptions, true)) {
    $whereParts[] = 'k.calibration_result = ?';
    $params[]     = $resultFlt;
}
if ($statusFlt !== '' && in_array($statusFlt, $statusOptions, true)) {
    $whereParts[] = 'k.status = ?';
    $params[]     = $statusFlt;
}

$whereSql = $whereParts ? ('WHERE ' . implode(' AND ', $whereParts)) : '';

$countStmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM calibration_records k
     JOIN assets a ON a.id = k.asset_id
     {$whereSql}"
);
$countStmt->execute($params);
$total      = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT k.*, a.asset_code, a.name AS asset_name, a.serial_number, {$unitSelectExpr}
     FROM calibration_records k
     JOIN assets a ON a.id = k.asset_id
     LEFT JOIN hospital_units u ON u.id = a.unit_id
     {$whereSql}
     ORDER BY k.next_calibration_date ASC, k.id DESC
     LIMIT {$perPage} OFFSET {$offset}"
);
$stmt->execute($params);
$records = $stmt->fetchAll();

$pageUrl = static function (int $p) use ($q, $resultFlt, $statusFlt): string {
    return url('modules/aset/kalibrasi.php?' . http_build_query(array_filter([
        'q'      => $q !== '' ? $q : null,
        'result' => $resultFlt !== '' ? $resultFlt : null,
        'status' => $statusFlt !== '' ? $statusFlt : null,
        'page'   => $p,
    ])));
};

$invalid  = static fn(string $f): string => isset($errors[$f]) ? ' is-invalid' : '';
$feedback = static fn(string $f): string => isset($errors[$f]) ? '<div class="invalid-feedback">' . e($errors[$f]) . '</div>' : '';

$resultBadge = static function (string $res): string {
    return match ($res) {
        'Laik Pakai'           => 'text-bg-success',
        'Laik dengan Catatan' => 'text-bg-warning text-dark',
        'Tidak Laik Pakai'     => 'text-bg-danger',
        default                => 'text-bg-secondary',
    };
};

$statusBadge = static function (string $st): string {
    return match ($st) {
        'Aktif'            => 'text-bg-primary',
        'Akan Jatuh Tempo' => 'text-bg-warning text-dark',
        'Kedaluwarsa'      => 'text-bg-danger',
        default            => 'text-bg-secondary',
    };
};

$pageTitle = 'Kalibrasi Alat Kesehatan';
require __DIR__ . '/../../layouts/header.php';
?>

<!-- Notifikasi Jadwal Kalibrasi -->
<?php if ($dueNotifications): ?>
    <div class="alert alert-warning border-warning d-flex flex-column gap-2 mb-3" role="alert">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <i class="bi bi-exclamation-triangle-fill me-1"></i>
                <strong>Notifikasi Jadwal Kalibrasi Alat Kesehatan:</strong>
                Terdapat <strong><?= $expiredCount ?></strong> kedaluwarsa dan <strong><?= $soonCount ?></strong> akan jatuh tempo (dalam 30 hari).
            </div>
        </div>
        <div class="row g-2">
            <?php foreach ($dueNotifications as $n): ?>
                <?php $isExp = ($n['next_calibration_date'] < $todayStr || $n['status'] === 'Kedaluwarsa'); ?>
                <div class="col-md-6 col-xl-3">
                    <div class="p-2 rounded bg-white border small h-100">
                        <div class="d-flex justify-content-between align-items-center">
                            <code><?= e($n['asset_code']) ?></code>
                            <span class="badge <?= $isExp ? 'text-bg-danger' : 'text-bg-warning text-dark' ?>">
                                <?= $isExp ? 'Kedaluwarsa' : 'Jatuh Tempo' ?>
                            </span>
                        </div>
                        <div class="fw-semibold text-dark mt-1"><?= e($n['asset_name']) ?></div>
                        <div class="text-muted">Jadwal: <strong><?= e(aset_tgl($n['next_calibration_date'])) ?></strong></div>
                        <div class="text-muted">Unit: <?= e($n['unit_name'] ?: '-') ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<div class="row g-3">
    <!-- Form Tambah / Edit Kalibrasi -->
    <div class="col-xl-4">
        <div class="card">
            <div class="card-header d-flex align-items-center justify-content-between">
                <span><?= $form['id'] > 0 ? 'Edit Data Kalibrasi' : 'Catat Kalibrasi Alat' ?></span>
                <?php if ($form['id'] > 0): ?>
                    <a href="<?= e(url('modules/aset/kalibrasi.php')) ?>" class="btn btn-sm btn-outline-secondary">Batal</a>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <form method="post" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">

                    <div class="mb-3">
                        <label class="form-label">Nomor Kalibrasi</label>
                        <input type="text" class="form-control bg-light" value="<?= e($form['calibration_no']) ?>" readonly disabled>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="asset_id">Alat Kesehatan / Aset <span class="text-danger">*</span></label>
                        <select id="asset_id" name="asset_id" class="form-select<?= $invalid('asset_id') ?>" required>
                            <option value="">-- Pilih Alat --</option>
                            <?php foreach ($assetList as $al): ?>
                                <?php $tag = (int) $al['requires_calibration'] === 1 ? ' [Wajib Kalibrasi]' : ''; ?>
                                <option value="<?= (int) $al['id'] ?>" <?= (int) $form['asset_id'] === (int) $al['id'] ? 'selected' : '' ?>>
                                    <?= e($al['asset_code'] . ' - ' . $al['name'] . $tag) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?= $feedback('asset_id') ?>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <label class="form-label" for="last_calibration_date">Kalibrasi Terakhir <span class="text-danger">*</span></label>
                            <input type="date" id="last_calibration_date" name="last_calibration_date" class="form-control<?= $invalid('last_calibration_date') ?>" value="<?= e((string) $form['last_calibration_date']) ?>" required>
                            <?= $feedback('last_calibration_date') ?>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="next_calibration_date">Jadwal Berikutnya <span class="text-danger">*</span></label>
                            <input type="date" id="next_calibration_date" name="next_calibration_date" class="form-control<?= $invalid('next_calibration_date') ?>" value="<?= e((string) $form['next_calibration_date']) ?>" required>
                            <?= $feedback('next_calibration_date') ?>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="provider_name">Nama Penyedia Kalibrasi <span class="text-danger">*</span></label>
                        <input type="text" id="provider_name" name="provider_name" maxlength="150" class="form-control<?= $invalid('provider_name') ?>" value="<?= e($form['provider_name']) ?>" placeholder="Mis. BPFK / Balai Pengujian Fasilitas Kesehatan" required>
                        <?= $feedback('provider_name') ?>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="certificate_no">Nomor Sertifikat Kalibrasi</label>
                        <input type="text" id="certificate_no" name="certificate_no" maxlength="100" class="form-control" value="<?= e($form['certificate_no']) ?>" placeholder="Mis. CERT-KAL-2026-001">
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <label class="form-label" for="calibration_result">Hasil Kalibrasi</label>
                            <select id="calibration_result" name="calibration_result" class="form-select<?= $invalid('calibration_result') ?>">
                                <?php foreach ($resultOptions as $res): ?>
                                    <option value="<?= e($res) ?>" <?= $form['calibration_result'] === $res ? 'selected' : '' ?>><?= e($res) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?= $feedback('calibration_result') ?>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="status">Status Kalibrasi</label>
                            <select id="status" name="status" class="form-select<?= $invalid('status') ?>">
                                <?php foreach ($statusOptions as $st): ?>
                                    <option value="<?= e($st) ?>" <?= $form['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?= $feedback('status') ?>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="notes">Catatan Kalibrasi</label>
                        <textarea id="notes" name="notes" rows="2" class="form-control" placeholder="Keterangan penyimpangan / rekomendasi kalibrasi..."><?= e($form['notes']) ?></textarea>
                    </div>

                    <button type="submit" class="btn btn-primary btn-sm" <?= !$assetList ? 'disabled' : '' ?>>
                        <i class="bi bi-save me-1"></i><?= $form['id'] > 0 ? 'Perbarui Kalibrasi' : 'Simpan Kalibrasi' ?>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Riwayat & Jadwal Kalibrasi -->
    <div class="col-xl-8">
        <div class="card">
            <div class="card-header d-flex align-items-center justify-content-between">
                <span>Jadwal &amp; Riwayat Kalibrasi Alat Kesehatan <span class="badge text-bg-light ms-1"><?= number_format($total, 0, ',', '.') ?></span></span>
            </div>

            <div class="card-body border-bottom">
                <form method="get" class="row g-2">
                    <div class="col-md-5">
                        <input type="search" name="q" value="<?= e($q) ?>" class="form-control" placeholder="Cari no. kalibrasi, alat, penyedia, sertifikat...">
                    </div>
                    <div class="col-md-3">
                        <select name="result" class="form-select">
                            <option value="">Semua Hasil</option>
                            <?php foreach ($resultOptions as $res): ?>
                                <option value="<?= e($res) ?>" <?= $resultFlt === $res ? 'selected' : '' ?>><?= e($res) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="status" class="form-select">
                            <option value="">Semua Status</option>
                            <?php foreach ($statusOptions as $st): ?>
                                <option value="<?= e($st) ?>" <?= $statusFlt === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex gap-1">
                        <button type="submit" class="btn btn-outline-primary w-100"><i class="bi bi-search"></i></button>
                        <?php if ($q !== '' || $resultFlt !== '' || $statusFlt !== ''): ?>
                            <a href="<?= e(url('modules/aset/kalibrasi.php')) ?>" class="btn btn-outline-secondary" title="Reset"><i class="bi bi-x-lg"></i></a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                    <tr>
                        <th>No. &amp; Jadwal</th>
                        <th>Alat Kesehatan</th>
                        <th>Penyedia &amp; Sertifikat</th>
                        <th>Hasil &amp; Status</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (!$records): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">Belum ada data kalibrasi alat kesehatan tercatat.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($records as $r): ?>
                        <tr>
                            <td class="text-nowrap small">
                                <div class="fw-semibold"><code><?= e($r['calibration_no']) ?></code></div>
                                <div class="text-muted">Terakhir: <?= e(aset_tgl($r['last_calibration_date'])) ?></div>
                                <div class="fw-semibold text-primary">Berikutnya: <?= e(aset_tgl($r['next_calibration_date'])) ?></div>
                            </td>
                            <td class="small">
                                <div class="fw-semibold"><?= e($r['asset_name']) ?></div>
                                <div class="text-muted"><code><?= e($r['asset_code']) ?></code> &bull; <?= e($r['unit_name'] ?: '-') ?></div>
                                <?php if (!empty($r['serial_number'])): ?>
                                    <div class="text-muted">SN: <code><?= e($r['serial_number']) ?></code></div>
                                <?php endif; ?>
                            </td>
                            <td class="small">
                                <div class="fw-semibold"><?= e($r['provider_name']) ?></div>
                                <div class="text-muted">Sertifikat: <?= e($r['certificate_no'] ?: '-') ?></div>
                            </td>
                            <td class="text-nowrap">
                                <span class="badge <?= $resultBadge((string) $r['calibration_result']) ?>"><?= e($r['calibration_result']) ?></span>
                                <div class="mt-1">
                                    <span class="badge <?= $statusBadge((string) $r['status']) ?>"><?= e($r['status']) ?></span>
                                </div>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="<?= e(url('modules/aset/kalibrasi.php?edit=' . (int) $r['id'])) ?>" class="btn btn-sm btn-outline-primary" title="Edit">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <form method="post" class="d-inline"
                                      data-confirm-title="Hapus catatan kalibrasi?"
                                      data-confirm="Catatan kalibrasi <?= e($r['calibration_no']) ?> akan dihapus permanen."
                                      data-confirm-ok="Hapus"
                                      data-confirm-variant="danger">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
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

<?php require __DIR__ . '/../../layouts/footer.php'; ?>