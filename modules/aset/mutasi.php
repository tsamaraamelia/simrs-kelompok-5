<?php
/**
 * MODUL  : Lokasi & Mutasi Aset Tetap – Pemindahan lokasi & PJ, riwayat mutasi
 * PEMILIK: Anggota 5
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_IPSRS, ROLE_MANAJEMEN]);
require_once __DIR__ . '/_helpers.php';

// Deteksi kolom nama & kode unit pada tabel hospital_units (milik Anggota 2)
$unitCols    = $pdo->query('SHOW COLUMNS FROM hospital_units')->fetchAll(PDO::FETCH_COLUMN);
$unitNameCol = null;
foreach (['name', 'unit_name', 'nama_unit', 'title', 'label'] as $cand) {
    if (in_array($cand, $unitCols, true)) {
        $unitNameCol = $cand;
        break;
    }
}
$hasUnitCode = in_array('unit_code', $unitCols, true);

$unitSelect = 'id'
    . ($hasUnitCode ? ', unit_code' : ", '' AS unit_code")
    . ($unitNameCol ? ", `{$unitNameCol}` AS name" : ', id AS name');

$units   = $pdo->query("SELECT {$unitSelect} FROM hospital_units ORDER BY " . ($unitNameCol ? "`{$unitNameCol}` ASC" : 'id ASC'))->fetchAll();
$unitMap = [];
foreach ($units as $u) {
    $unitMap[(int) $u['id']] = $u;
}

// Ambil daftar aset yang belum dihapuskan
$assetList = $pdo->query(
    "SELECT a.id, a.asset_code, a.name, a.unit_id, a.person_in_charge, a.usage_status, c.name AS category_name
     FROM assets a
     LEFT JOIN asset_categories c ON c.id = a.category_id
     WHERE a.usage_status <> 'Dihapuskan'
     ORDER BY a.asset_code ASC"
)->fetchAll();

$assetMap = [];
foreach ($assetList as $al) {
    $assetMap[(int) $al['id']] = $al;
}

$form = [
    'transfer_no'   => '(Otomatis MTS-XXXXX)',
    'asset_id'      => (int) ($_GET['asset_id'] ?? ($assetList[0]['id'] ?? 0)),
    'to_unit_id'    => 0,
    'transfer_date' => date('Y-m-d'),
    'new_pic'       => '',
    'reason'        => '',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? 'save');

    if ($action === 'delete') {
        $delId = (int) ($_POST['id'] ?? 0);
        $stmt  = $pdo->prepare('SELECT * FROM asset_transfers WHERE id = ?');
        $stmt->execute([$delId]);
        $row = $stmt->fetch();

        if (!$row) {
            flash('danger', 'Data mutasi aset tidak ditemukan.');
            redirect('modules/aset/mutasi.php');
        }

        $pdo->beginTransaction();
        try {
            $latestStmt = $pdo->prepare('SELECT id FROM asset_transfers WHERE asset_id = ? ORDER BY id DESC LIMIT 1');
            $latestStmt->execute([(int) $row['asset_id']]);
            $latestId = (int) $latestStmt->fetchColumn();

            $pdo->prepare('DELETE FROM asset_transfers WHERE id = ?')->execute([$delId]);

            if ($latestId === $delId) {
                $pdo->prepare('UPDATE assets SET unit_id = ?, person_in_charge = ? WHERE id = ?')
                    ->execute([(int) $row['from_unit_id'], $row['previous_pic'], (int) $row['asset_id']]);
            }

            $pdo->commit();
            log_activity('delete', 'aset', 'Menghapus riwayat mutasi ' . $row['transfer_no'], 'asset_transfers', $delId);
            flash('success', 'Riwayat mutasi ' . $row['transfer_no'] . ' berhasil dihapus.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        redirect('modules/aset/mutasi.php');
    }

    $form['asset_id']      = (int) ($_POST['asset_id'] ?? 0);
    $form['to_unit_id']    = (int) ($_POST['to_unit_id'] ?? 0);
    $form['transfer_date'] = trim((string) ($_POST['transfer_date'] ?? ''));
    $form['new_pic']       = trim((string) ($_POST['new_pic'] ?? ''));
    $form['reason']        = trim((string) ($_POST['reason'] ?? ''));

    $selectedAsset = $assetMap[$form['asset_id']] ?? null;
    if (!$selectedAsset) {
        $errors['asset_id'] = 'Aset yang dimutasi wajib dipilih.';
    }

    $fromUnitId = (int) ($selectedAsset['unit_id'] ?? 0);
    $prevPic    = (string) ($selectedAsset['person_in_charge'] ?? '');

    if ($form['to_unit_id'] <= 0 || !isset($unitMap[$form['to_unit_id']])) {
        $errors['to_unit_id'] = 'Lokasi / unit tujuan wajib dipilih.';
    } elseif ($selectedAsset && $form['to_unit_id'] === $fromUnitId && $form['new_pic'] === $prevPic) {
        $errors['to_unit_id'] = 'Lokasi tujuan sama dengan lokasi saat ini (ubah unit tujuan atau penanggung jawab baru).';
    }

    if ($form['transfer_date'] === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $form['transfer_date'])) {
        $errors['transfer_date'] = 'Tanggal pemindahan wajib diisi dengan format valid.';
    }

    if (!$errors) {
        $pdo->beginTransaction();
        try {
            $transferNo = generate_number('MTS', 'asset_transfers', 'transfer_no', false);
            $prevPicVal = $prevPic !== '' ? $prevPic : null;
            // Kosongkan hanya pada tampilan form; pada aset/Jadwal baru, PJ lama harus dipertahankan.
            $newPicVal  = $form['new_pic'] !== '' ? $form['new_pic'] : $prevPicVal;
            $reasonVal  = $form['reason'] !== '' ? $form['reason'] : null;
            $userId     = current_user()['id'] ?? null;

            $pdo->prepare(
                'INSERT INTO asset_transfers (
                    transfer_no, asset_id, from_unit_id, to_unit_id, transfer_date,
                    previous_pic, new_pic, reason, created_by
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $transferNo,
                $form['asset_id'],
                $fromUnitId,
                $form['to_unit_id'],
                $form['transfer_date'],
                $prevPicVal,
                $newPicVal,
                $reasonVal,
                $userId,
            ]);

            $newId = (int) $pdo->lastInsertId();

            $pdo->prepare('UPDATE assets SET unit_id = ?, person_in_charge = ? WHERE id = ?')
                ->execute([$form['to_unit_id'], $newPicVal, $form['asset_id']]);

            $pdo->commit();
            log_activity('create', 'aset', 'Mutasi aset ' . $transferNo . ' (' . $selectedAsset['asset_code'] . ')', 'asset_transfers', $newId);
            flash('success', 'Mutasi aset ' . $transferNo . ' berhasil dicatat dan lokasi aset telah diperbarui.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        redirect('modules/aset/mutasi.php');
    }
}

$q       = trim((string) ($_GET['q'] ?? ''));
$unitFlt = (int) ($_GET['unit_id'] ?? 0);
$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;

$whereParts = [];
$params     = [];

if ($q !== '') {
    $whereParts[] = '(t.transfer_no LIKE ? OR a.asset_code LIKE ? OR a.name LIKE ? OR t.previous_pic LIKE ? OR t.new_pic LIKE ? OR t.reason LIKE ?)';
    $like         = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like, $like);
}
if ($unitFlt > 0) {
    $whereParts[] = '(t.from_unit_id = ? OR t.to_unit_id = ?)';
    $params[]     = $unitFlt;
    $params[]     = $unitFlt;
}

$whereSql = $whereParts ? ('WHERE ' . implode(' AND ', $whereParts)) : '';

$countStmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM asset_transfers t
     JOIN assets a ON a.id = t.asset_id
     {$whereSql}"
);
$countStmt->execute($params);
$total      = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT t.*, a.asset_code, a.name AS asset_name, a.serial_number
     FROM asset_transfers t
     JOIN assets a ON a.id = t.asset_id
     {$whereSql}
     ORDER BY t.transfer_date DESC, t.id DESC
     LIMIT {$perPage} OFFSET {$offset}"
);
$stmt->execute($params);
$transfers = $stmt->fetchAll();

$pageUrl = static function (int $p) use ($q, $unitFlt): string {
    return url('modules/aset/mutasi.php?' . http_build_query(array_filter([
        'q'       => $q !== '' ? $q : null,
        'unit_id' => $unitFlt > 0 ? $unitFlt : null,
        'page'    => $p,
    ])));
};

$invalid  = static fn(string $f): string => isset($errors[$f]) ? ' is-invalid' : '';
$feedback = static fn(string $f): string => isset($errors[$f]) ? '<div class="invalid-feedback">' . e($errors[$f]) . '</div>' : '';

$formatUnit = static function (int $uid) use ($unitMap): string {
    $u = $unitMap[$uid] ?? null;
    if (!$u) {
        return 'Unit #' . $uid;
    }
    return ($u['name'] ?? ('Unit #' . $uid)) . (!empty($u['unit_code']) ? ' (' . $u['unit_code'] . ')' : '');
};

$pageTitle = 'Lokasi & Mutasi Aset';
require __DIR__ . '/../../layouts/header.php';
?>

<div class="row g-3">
    <div class="col-xl-4">
        <div class="card">
            <div class="card-header">Catat Pemindahan / Mutasi Aset</div>
            <div class="card-body">
                <form method="post" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save">

                    <div class="mb-3">
                        <label class="form-label">Nomor Mutasi</label>
                        <input type="text" class="form-control bg-light" value="<?= e($form['transfer_no']) ?>" readonly disabled>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="asset_id">Pilih Aset <span class="text-danger">*</span></label>
                        <select id="asset_id" name="asset_id" class="form-select<?= $invalid('asset_id') ?>" required>
                            <option value="">-- Pilih Aset Tetap --</option>
                            <?php foreach ($assetList as $al): ?>
                                <?php $curUnitLabel = $formatUnit((int) $al['unit_id']); ?>
                                <option value="<?= (int) $al['id'] ?>"
                                        data-unit="<?= e($curUnitLabel) ?>"
                                        data-pic="<?= e((string) ($al['person_in_charge'] ?? '')) ?>"
                                        <?= (int) $form['asset_id'] === (int) $al['id'] ? 'selected' : '' ?>>
                                    <?= e($al['asset_code'] . ' - ' . $al['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?= $feedback('asset_id') ?>
                    </div>

                    <div class="p-2 mb-3 rounded bg-light border small">
                        <div><strong>Lokasi Awal:</strong> <span id="preview_from_unit">-</span></div>
                        <div class="mt-1"><strong>PJ Sebelumnya:</strong> <span id="preview_prev_pic">-</span></div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="to_unit_id">Lokasi Tujuan <span class="text-danger">*</span></label>
                        <select id="to_unit_id" name="to_unit_id" class="form-select<?= $invalid('to_unit_id') ?>" required>
                            <option value="">-- Pilih Lokasi Tujuan --</option>
                            <?php foreach ($units as $u): ?>
                                <option value="<?= (int) $u['id'] ?>" <?= (int) $form['to_unit_id'] === (int) $u['id'] ? 'selected' : '' ?>>
                                    <?= e($formatUnit((int) $u['id'])) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?= $feedback('to_unit_id') ?>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="transfer_date">Tanggal Pemindahan <span class="text-danger">*</span></label>
                        <input type="date" id="transfer_date" name="transfer_date" class="form-control<?= $invalid('transfer_date') ?>" value="<?= e($form['transfer_date']) ?>" required>
                        <?= $feedback('transfer_date') ?>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="new_pic">Penanggung Jawab Baru</label>
                        <input type="text" id="new_pic" name="new_pic" maxlength="100" class="form-control" value="<?= e($form['new_pic']) ?>" placeholder="Kosongkan jika tetap PJ lama">
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="reason">Alasan / Catatan Mutasi</label>
                        <textarea id="reason" name="reason" rows="2" class="form-control" placeholder="Mis. Penambahan alat di ruang rawat inap / relokasi unit"><?= e($form['reason']) ?></textarea>
                    </div>

                    <button type="submit" class="btn btn-primary btn-sm" <?= !$assetList ? 'disabled' : '' ?>>
                        <i class="bi bi-arrow-left-right me-1"></i>Simpan Mutasi Aset
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-xl-8">
        <div class="card">
            <div class="card-header d-flex align-items-center justify-content-between">
                <span>Riwayat Perpindahan Aset <span class="badge text-bg-light ms-1"><?= number_format($total, 0, ',', '.') ?></span></span>
            </div>

            <div class="card-body border-bottom">
                <form method="get" class="row g-2">
                    <div class="col-md-6">
                        <input type="search" name="q" value="<?= e($q) ?>" class="form-control" placeholder="Cari no. mutasi, kode/nama aset, PJ, alasan...">
                    </div>
                    <div class="col-md-4">
                        <select name="unit_id" class="form-select">
                            <option value="0">Semua Unit / Lokasi</option>
                            <?php foreach ($units as $u): ?>
                                <option value="<?= (int) $u['id'] ?>" <?= $unitFlt === (int) $u['id'] ? 'selected' : '' ?>>
                                    <?= e($formatUnit((int) $u['id'])) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex gap-1">
                        <button type="submit" class="btn btn-outline-primary w-100"><i class="bi bi-search"></i></button>
                        <?php if ($q !== '' || $unitFlt > 0): ?>
                            <a href="<?= e(url('modules/aset/mutasi.php')) ?>" class="btn btn-outline-secondary" title="Reset"><i class="bi bi-x-lg"></i></a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                    <tr>
                        <th>No. Mutasi &amp; Tanggal</th>
                        <th>Aset</th>
                        <th>Perpindahan Lokasi</th>
                        <th>Penanggung Jawab</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (!$transfers): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">Belum ada riwayat mutasi aset tercatat.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($transfers as $t): ?>
                        <tr>
                            <td class="text-nowrap">
                                <div class="fw-semibold"><code><?= e($t['transfer_no']) ?></code></div>
                                <div class="small text-muted"><?= e(aset_tgl($t['transfer_date'])) ?></div>
                            </td>
                            <td>
                                <div class="fw-semibold"><?= e($t['asset_name']) ?></div>
                                <div class="small text-muted"><code><?= e($t['asset_code']) ?></code></div>
                                <?php if (!empty($t['reason'])): ?>
                                    <div class="small text-muted fst-italic">"<?= e($t['reason']) ?>"</div>
                                <?php endif; ?>
                            </td>
                            <td class="small">
                                <div class="text-muted">Dari: <strong><?= e($formatUnit((int) $t['from_unit_id'])) ?></strong></div>
                                <div class="text-primary mt-1">Ke: <strong><?= e($formatUnit((int) $t['to_unit_id'])) ?></strong></div>
                            </td>
                            <td class="small">
                                <div class="text-muted">Lama: <?= e($t['previous_pic'] ?: '-') ?></div>
                                <div class="fw-semibold mt-1">Baru: <?= e($t['new_pic'] ?: '-') ?></div>
                            </td>
                            <td class="text-end text-nowrap">
                                <form method="post" class="d-inline"
                                      data-confirm-title="Hapus riwayat mutasi?"
                                      data-confirm="Riwayat mutasi <?= e($t['transfer_no']) ?> akan dihapus."
                                      data-confirm-ok="Hapus"
                                      data-confirm-variant="danger">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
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
    const assetSelect = document.getElementById('asset_id');
    const fromUnitEl  = document.getElementById('preview_from_unit');
    const prevPicEl   = document.getElementById('preview_prev_pic');
    const newPicInput = document.getElementById('new_pic');

    function syncAssetPreview() {
        if (!assetSelect) return;
        const opt = assetSelect.options[assetSelect.selectedIndex];
        if (!opt || !opt.value) {
            fromUnitEl.textContent = '-';
            prevPicEl.textContent  = '-';
            return;
        }
        const unitLabel = opt.getAttribute('data-unit') || '-';
        const picLabel  = opt.getAttribute('data-pic') || '-';
        fromUnitEl.textContent = unitLabel;
        prevPicEl.textContent  = picLabel || '-';
        if (newPicInput && newPicInput.value.trim() === '' && picLabel !== '-') {
            newPicInput.placeholder = 'Biarkan kosong jika tetap: ' + picLabel;
        }
    }

    if (assetSelect) {
        assetSelect.addEventListener('change', syncAssetPreview);
        syncAssetPreview();
    }
});
</script>

<?php require __DIR__ . '/../../layouts/footer.php'; ?>