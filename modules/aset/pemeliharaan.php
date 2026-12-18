<?php
/**
 * MODUL  : Pemeliharaan & Perbaikan Aset Tetap – Jadwal, biaya, hasil & riwayat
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

$assetList = $pdo->query(
    "SELECT a.id, a.asset_code, a.name, a.condition_status, a.usage_status, {$unitSelectExpr}
     FROM assets a
     LEFT JOIN hospital_units u ON u.id = a.unit_id
     ORDER BY a.asset_code ASC"
)->fetchAll();

$assetMap = [];
foreach ($assetList as $al) {
    $assetMap[(int) $al['id']] = $al;
}

$typeOptions   = ['Preventif', 'Korektif', 'Darurat'];
$statusOptions = ['Terjadwal', 'Proses', 'Selesai', 'Batal'];

$editId  = (int) ($_GET['edit'] ?? 0);
$editing = null;
if ($editId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM maintenance_records WHERE id = ?');
    $stmt->execute([$editId]);
    $editing = $stmt->fetch();
    if (!$editing) {
        flash('danger', 'Data pemeliharaan aset tidak ditemukan.');
        redirect('modules/aset/pemeliharaan.php');
    }
}

$form = [
    'id'                => (int) ($editing['id'] ?? 0),
    'maintenance_no'    => $editing['maintenance_no'] ?? '(Otomatis PMH-XXXXX)',
    'asset_id'          => (int) ($editing['asset_id'] ?? ($assetList[0]['id'] ?? 0)),
    'maintenance_type'  => $editing['maintenance_type'] ?? 'Preventif',
    'scheduled_date'    => $editing['scheduled_date'] ?? date('Y-m-d'),
    'maintenance_date'  => $editing['maintenance_date'] ?? '',
    'technician_name'   => $editing['technician_name'] ?? '',
    'cost'              => isset($editing['cost']) ? (string) (float) $editing['cost'] : '0',
    'inspection_result' => $editing['inspection_result'] ?? '',
    'status'            => $editing['status'] ?? 'Terjadwal',
    'set_condition'     => '',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? 'save');

    if ($action === 'delete') {
        $delId = (int) ($_POST['id'] ?? 0);
        $stmt  = $pdo->prepare('SELECT id, maintenance_no FROM maintenance_records WHERE id = ?');
        $stmt->execute([$delId]);
        $row = $stmt->fetch();
        if (!$row) {
            flash('danger', 'Data pemeliharaan aset tidak ditemukan.');
            redirect('modules/aset/pemeliharaan.php');
        }

        $pdo->prepare('DELETE FROM maintenance_records WHERE id = ?')->execute([$delId]);
        log_activity('delete', 'aset', 'Menghapus catatan pemeliharaan ' . $row['maintenance_no'], 'maintenance_records', $delId);
        flash('success', 'Catatan pemeliharaan ' . $row['maintenance_no'] . ' berhasil dihapus.');
        redirect('modules/aset/pemeliharaan.php');
    }

    $form['id']                = (int) ($_POST['id'] ?? 0);
    $form['asset_id']          = (int) ($_POST['asset_id'] ?? 0);
    $form['maintenance_type']  = (string) ($_POST['maintenance_type'] ?? 'Preventif');
    $form['scheduled_date']    = trim((string) ($_POST['scheduled_date'] ?? ''));
    $form['maintenance_date']  = trim((string) ($_POST['maintenance_date'] ?? ''));
    $form['technician_name']   = trim((string) ($_POST['technician_name'] ?? ''));
    $form['cost']              = str_replace([' ', ','], ['', '.'], trim((string) ($_POST['cost'] ?? '0')));
    $form['inspection_result'] = trim((string) ($_POST['inspection_result'] ?? ''));
    $form['status']            = (string) ($_POST['status'] ?? 'Terjadwal');
    $form['set_condition']     = (string) ($_POST['set_condition'] ?? '');

    if ($form['asset_id'] <= 0 || !isset($assetMap[$form['asset_id']])) {
        $errors['asset_id'] = 'Aset yang dipelihara wajib dipilih.';
    }
    if (!in_array($form['maintenance_type'], $typeOptions, true)) {
        $errors['maintenance_type'] = 'Jenis pemeliharaan tidak valid.';
    }
    if ($form['scheduled_date'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $form['scheduled_date'])) {
        $errors['scheduled_date'] = 'Format tanggal jadwal tidak valid.';
    }
    if ($form['maintenance_date'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $form['maintenance_date'])) {
        $errors['maintenance_date'] = 'Format tanggal pemeliharaan tidak valid.';
    }
    if (!is_numeric($form['cost']) || (float) $form['cost'] < 0) {
        $errors['cost'] = 'Biaya pemeliharaan harus berupa angka >= 0.';
    }
    if (!in_array($form['status'], $statusOptions, true)) {
        $errors['status'] = 'Status pemeliharaan tidak valid.';
    }

    if (!$errors) {
        $schedVal = $form['scheduled_date'] !== '' ? $form['scheduled_date'] : null;
        $maintVal = $form['maintenance_date'] !== '' ? $form['maintenance_date'] : ($form['status'] === 'Selesai' ? date('Y-m-d') : null);
        $techVal  = $form['technician_name'] !== '' ? $form['technician_name'] : null;
        $costVal  = round((float) $form['cost'], 2);
        $resVal   = $form['inspection_result'] !== '' ? $form['inspection_result'] : null;
        $userId   = current_user()['id'] ?? null;

        $pdo->beginTransaction();
        try {
            if ($form['id'] > 0) {
                $stmt = $pdo->prepare('SELECT maintenance_no FROM maintenance_records WHERE id = ?');
                $stmt->execute([$form['id']]);
                $maintNo = (string) $stmt->fetchColumn();
                if ($maintNo === '') {
                    $pdo->rollBack();
                    flash('danger', 'Data pemeliharaan tidak ditemukan.');
                    redirect('modules/aset/pemeliharaan.php');
                }

                $pdo->prepare(
                    'UPDATE maintenance_records SET
                        asset_id = ?, maintenance_type = ?, scheduled_date = ?, maintenance_date = ?,
                        technician_name = ?, cost = ?, inspection_result = ?, status = ?
                     WHERE id = ?'
                )->execute([
                    $form['asset_id'], $form['maintenance_type'], $schedVal, $maintVal,
                    $techVal, $costVal, $resVal, $form['status'], $form['id']
                ]);

                $recordId  = $form['id'];
                $logAction = 'update';
                $flashMsg  = 'Catatan pemeliharaan ' . $maintNo . ' berhasil diperbarui.';
            } else {
                $maintNo = generate_number('PMH', 'maintenance_records', 'maintenance_no', false);
                $pdo->prepare(
                    'INSERT INTO maintenance_records (
                        maintenance_no, asset_id, maintenance_type, scheduled_date, maintenance_date,
                        technician_name, cost, inspection_result, status, created_by
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([
                    $maintNo, $form['asset_id'], $form['maintenance_type'], $schedVal, $maintVal,
                    $techVal, $costVal, $resVal, $form['status'], $userId
                ]);

                $recordId  = (int) $pdo->lastInsertId();
                $logAction = 'create';
                $flashMsg  = 'Catatan pemeliharaan ' . $maintNo . ' berhasil disimpan.';
            }

            if (in_array($form['set_condition'], ['Baik', 'Rusak Ringan', 'Rusak Berat'], true)) {
                $newUsage = ($form['set_condition'] === 'Baik' && $form['status'] === 'Selesai') ? 'Aktif' : 'Dalam Perbaikan';
                $pdo->prepare('UPDATE assets SET condition_status = ?, usage_status = ? WHERE id = ?')
                    ->execute([$form['set_condition'], $newUsage, $form['asset_id']]);
            } elseif ($form['status'] === 'Proses') {
                $pdo->prepare("UPDATE assets SET usage_status = 'Dalam Perbaikan' WHERE id = ? AND usage_status <> 'Dihapuskan'")
                    ->execute([$form['asset_id']]);
            } elseif ($form['status'] === 'Selesai') {
                $pdo->prepare("UPDATE assets SET usage_status = 'Aktif' WHERE id = ? AND usage_status = 'Dalam Perbaikan'")
                    ->execute([$form['asset_id']]);
            }

            $pdo->commit();
            log_activity($logAction, 'aset', $flashMsg, 'maintenance_records', $recordId);
            flash('success', $flashMsg);
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        redirect('modules/aset/pemeliharaan.php');
    } elseif ($form['id'] > 0) {
        $stmt = $pdo->prepare('SELECT maintenance_no FROM maintenance_records WHERE id = ?');
        $stmt->execute([$form['id']]);
        $form['maintenance_no'] = (string) ($stmt->fetchColumn() ?: $form['maintenance_no']);
    }
}

// ---- Filter, Pencarian & Pagination ----
$q         = trim((string) ($_GET['q'] ?? ''));
$typeFlt   = trim((string) ($_GET['type'] ?? ''));
$statusFlt = trim((string) ($_GET['status'] ?? ''));
$page      = max(1, (int) ($_GET['page'] ?? 1));
$perPage   = 10;

$whereParts = [];
$params     = [];

if ($q !== '') {
    $whereParts[] = '(m.maintenance_no LIKE ? OR a.asset_code LIKE ? OR a.name LIKE ? OR m.technician_name LIKE ? OR m.inspection_result LIKE ?)';
    $like         = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
if ($typeFlt !== '' && in_array($typeFlt, $typeOptions, true)) {
    $whereParts[] = 'm.maintenance_type = ?';
    $params[]     = $typeFlt;
}
if ($statusFlt !== '' && in_array($statusFlt, $statusOptions, true)) {
    $whereParts[] = 'm.status = ?';
    $params[]     = $statusFlt;
}

$whereSql = $whereParts ? ('WHERE ' . implode(' AND ', $whereParts)) : '';

$countStmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM maintenance_records m
     JOIN assets a ON a.id = m.asset_id
     {$whereSql}"
);
$countStmt->execute($params);
$total      = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT m.*, a.asset_code, a.name AS asset_name, {$unitSelectExpr}
     FROM maintenance_records m
     JOIN assets a ON a.id = m.asset_id
     LEFT JOIN hospital_units u ON u.id = a.unit_id
     {$whereSql}
     ORDER BY COALESCE(m.maintenance_date, m.scheduled_date, DATE(m.created_at)) DESC, m.id DESC
     LIMIT {$perPage} OFFSET {$offset}"
);
$stmt->execute($params);
$records = $stmt->fetchAll();

$totalBiaya = (float) $pdo->query('SELECT COALESCE(SUM(cost), 0) FROM maintenance_records')->fetchColumn();

$pageUrl = static function (int $p) use ($q, $typeFlt, $statusFlt): string {
    return url('modules/aset/pemeliharaan.php?' . http_build_query(array_filter([
        'q'      => $q !== '' ? $q : null,
        'type'   => $typeFlt !== '' ? $typeFlt : null,
        'status' => $statusFlt !== '' ? $statusFlt : null,
        'page'   => $p,
    ])));
};

$invalid  = static fn(string $f): string => isset($errors[$f]) ? ' is-invalid' : '';
$feedback = static fn(string $f): string => isset($errors[$f]) ? '<div class="invalid-feedback">' . e($errors[$f]) . '</div>' : '';

$statusBadge = static function (string $st): string {
    return match ($st) {
        'Selesai'   => 'text-bg-success',
        'Proses'    => 'text-bg-primary',
        'Terjadwal' => 'text-bg-info text-dark',
        'Batal'     => 'text-bg-secondary',
        default     => 'text-bg-secondary',
    };
};

$pageTitle = 'Pemeliharaan & Perbaikan Aset';
require __DIR__ . '/../../layouts/header.php';
?>

<div class="row g-3 mb-3">
    <div class="col-md-4">
        <div class="card">
            <div class="card-body">
                <div class="small text-muted">Total Catatan Pemeliharaan</div>
                <div class="fs-4 fw-bold"><?= number_format($total, 0, ',', '.') ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card">
            <div class="card-body">
                <div class="small text-muted">Total Biaya Pemeliharaan &amp; Perbaikan</div>
                <div class="fs-5 fw-bold text-primary"><?= e(aset_rupiah($totalBiaya)) ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card">
            <div class="card-body">
                <div class="small text-muted">Jenis Layanan</div>
                <div class="small fw-semibold mt-1">Preventif &bull; Korektif &bull; Darurat</div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <!-- Form Tambah / Edit Pemeliharaan -->
    <div class="col-xl-4">
        <div class="card">
            <div class="card-header d-flex align-items-center justify-content-between">
                <span><?= $form['id'] > 0 ? 'Edit Pemeliharaan' : 'Catat Pemeliharaan Aset' ?></span>
                <?php if ($form['id'] > 0): ?>
                    <a href="<?= e(url('modules/aset/pemeliharaan.php')) ?>" class="btn btn-sm btn-outline-secondary">Batal</a>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <form method="post" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">

                    <div class="mb-3">
                        <label class="form-label">Nomor Pemeliharaan</label>
                        <input type="text" class="form-control bg-light" value="<?= e($form['maintenance_no']) ?>" readonly disabled>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="asset_id">Pilih Aset <span class="text-danger">*</span></label>
                        <select id="asset_id" name="asset_id" class="form-select<?= $invalid('asset_id') ?>" required>
                            <option value="">-- Pilih Aset --</option>
                            <?php foreach ($assetList as $al): ?>
                                <option value="<?= (int) $al['id'] ?>" <?= (int) $form['asset_id'] === (int) $al['id'] ? 'selected' : '' ?>>
                                    <?= e($al['asset_code'] . ' - ' . $al['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?= $feedback('asset_id') ?>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <label class="form-label" for="maintenance_type">Jenis Pemeliharaan</label>
                            <select id="maintenance_type" name="maintenance_type" class="form-select<?= $invalid('maintenance_type') ?>">
                                <?php foreach ($typeOptions as $tp): ?>
                                    <option value="<?= e($tp) ?>" <?= $form['maintenance_type'] === $tp ? 'selected' : '' ?>><?= e($tp) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?= $feedback('maintenance_type') ?>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="status">Status</label>
                            <select id="status" name="status" class="form-select<?= $invalid('status') ?>">
                                <?php foreach ($statusOptions as $st): ?>
                                    <option value="<?= e($st) ?>" <?= $form['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?= $feedback('status') ?>
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <label class="form-label" for="scheduled_date">Jadwal Pemeliharaan</label>
                            <input type="date" id="scheduled_date" name="scheduled_date" class="form-control<?= $invalid('scheduled_date') ?>" value="<?= e((string) $form['scheduled_date']) ?>">
                            <?= $feedback('scheduled_date') ?>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="maintenance_date">Tanggal Pelaksanaan</label>
                            <input type="date" id="maintenance_date" name="maintenance_date" class="form-control<?= $invalid('maintenance_date') ?>" value="<?= e((string) $form['maintenance_date']) ?>">
                            <?= $feedback('maintenance_date') ?>
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <label class="form-label" for="technician_name">Teknisi / Vendor</label>
                            <input type="text" id="technician_name" name="technician_name" maxlength="100" class="form-control" value="<?= e($form['technician_name']) ?>" placeholder="Nama teknisi IPSRS">
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="cost">Biaya (Rp)</label>
                            <input type="number" step="0.01" min="0" id="cost" name="cost" class="form-control<?= $invalid('cost') ?>" value="<?= e((string) $form['cost']) ?>">
                            <?= $feedback('cost') ?>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="set_condition">Update Kondisi Aset (Opsional)</label>
                        <select id="set_condition" name="set_condition" class="form-select">
                            <option value="">-- Biarkan kondisi aset saat ini --</option>
                            <option value="Baik">Ubah Kondisi Aset menjadi: Baik</option>
                            <option value="Rusak Ringan">Ubah Kondisi Aset menjadi: Rusak Ringan</option>
                            <option value="Rusak Berat">Ubah Kondisi Aset menjadi: Rusak Berat</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="inspection_result">Hasil Pemeriksaan &amp; Catatan Perbaikan</label>
                        <textarea id="inspection_result" name="inspection_result" rows="3" class="form-control" placeholder="Temuan pemeriksaan, suku cadang diganti, dll."><?= e($form['inspection_result']) ?></textarea>
                    </div>

                    <button type="submit" class="btn btn-primary btn-sm" <?= !$assetList ? 'disabled' : '' ?>>
                        <i class="bi bi-save me-1"></i><?= $form['id'] > 0 ? 'Perbarui Catatan' : 'Simpan Pemeliharaan' ?>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Riwayat Pemeliharaan & Perbaikan -->
    <div class="col-xl-8">
        <div class="card">
            <div class="card-header d-flex align-items-center justify-content-between">
                <span>Riwayat Pemeliharaan &amp; Perbaikan <span class="badge text-bg-light ms-1"><?= number_format($total, 0, ',', '.') ?></span></span>
            </div>

            <div class="card-body border-bottom">
                <form method="get" class="row g-2">
                    <div class="col-md-5">
                        <input type="search" name="q" value="<?= e($q) ?>" class="form-control" placeholder="Cari no. pemeliharaan, aset, teknisi, hasil...">
                    </div>
                    <div class="col-md-3">
                        <select name="type" class="form-select">
                            <option value="">Semua Jenis</option>
                            <?php foreach ($typeOptions as $tp): ?>
                                <option value="<?= e($tp) ?>" <?= $typeFlt === $tp ? 'selected' : '' ?>><?= e($tp) ?></option>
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
                        <?php if ($q !== '' || $typeFlt !== '' || $statusFlt !== ''): ?>
                            <a href="<?= e(url('modules/aset/pemeliharaan.php')) ?>" class="btn btn-outline-secondary" title="Reset"><i class="bi bi-x-lg"></i></a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                    <tr>
                        <th>No. &amp; Jadwal</th>
                        <th>Aset &amp; Jenis</th>
                        <th>Teknisi &amp; Hasil</th>
                        <th>Biaya</th>
                        <th>Status</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (!$records): ?>
                        <tr><td colspan="6" class="text-center text-muted py-4">Belum ada catatan pemeliharaan aset.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($records as $r): ?>
                        <tr>
                            <td class="text-nowrap small">
                                <div class="fw-semibold"><code><?= e($r['maintenance_no']) ?></code></div>
                                <div class="text-muted">Jadwal: <?= e(aset_tgl($r['scheduled_date'])) ?></div>
                                <div class="text-muted">Pelaksanaan: <?= e(aset_tgl($r['maintenance_date'])) ?></div>
                            </td>
                            <td class="small">
                                <div class="fw-semibold"><?= e($r['asset_name']) ?></div>
                                <div class="text-muted"><code><?= e($r['asset_code']) ?></code> &bull; <?= e($r['unit_name'] ?: '-') ?></div>
                                <span class="badge text-bg-light border text-dark mt-1"><?= e($r['maintenance_type']) ?></span>
                            </td>
                            <td class="small">
                                <div class="fw-semibold">Teknisi: <?= e($r['technician_name'] ?: '-') ?></div>
                                <div class="text-muted mt-1"><?= e($r['inspection_result'] ?: '-') ?></div>
                            </td>
                            <td class="text-nowrap small fw-semibold"><?= e(aset_rupiah($r['cost'])) ?></td>
                            <td class="text-nowrap">
                                <span class="badge <?= $statusBadge((string) $r['status']) ?>"><?= e($r['status']) ?></span>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="<?= e(url('modules/aset/pemeliharaan.php?edit=' . (int) $r['id'])) ?>" class="btn btn-sm btn-outline-primary" title="Edit">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <form method="post" class="d-inline"
                                      data-confirm-title="Hapus catatan pemeliharaan?"
                                      data-confirm="Catatan <?= e($r['maintenance_no']) ?> akan dihapus permanen."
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