<?php
/**
 * MODUL : Pengadaan & Pembelian — Purchase Request (PR)
 * PEMILIK: Anggota 4
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_PENGADAAN, ROLE_MANAJEMEN]);

$me         = current_user();
$canCreate  = has_role([ROLE_PETUGAS_PENGADAAN]);
$canApprove = has_role([ROLE_MANAJEMEN]);

$statuses = [
    'draft'       => 'Draft',
    'menunggu'    => 'Menunggu',
    'disetujui'   => 'Disetujui',
    'ditolak'     => 'Ditolak',
    'diproses_po' => 'Diproses PO',
    'selesai'     => 'Selesai',
    'dibatalkan'  => 'Dibatalkan',
];

$priorities = [
    'rendah' => 'Rendah',
    'normal' => 'Normal',
    'tinggi' => 'Tinggi',
    'cito'   => 'CITO (Mendesak)',
];

// ---- Proses Aksi POST (Create / Approve / Reject) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create') {
        if (!$canCreate) {
            flash('danger', 'Role Anda tidak memiliki izin untuk mengajukan Purchase Request.');
            redirect('modules/pengadaan/pr.php');
        }

        try {
            $formToken = (string) ($_POST['form_token'] ?? '');
            if (!preg_match('/^[a-f0-9]{32}$/', $formToken)) {
                throw new RuntimeException('Token formulir tidak valid atau kedaluwarsa. Silakan muat ulang halaman.');
            }

            $prDate = trim((string) ($_POST['pr_date'] ?? ''));
            $dtPr   = DateTime::createFromFormat('!Y-m-d', $prDate);
            if (!$dtPr || $dtPr->format('Y-m-d') !== $prDate || $prDate > date('Y-m-d')) {
                throw new RuntimeException('Tanggal permintaan tidak valid atau melebihi hari ini.');
            }

            $neededDateRaw = trim((string) ($_POST['needed_date'] ?? ''));
            $neededDate    = null;
            if ($neededDateRaw !== '') {
                $dtNeed = DateTime::createFromFormat('!Y-m-d', $neededDateRaw);
                if (!$dtNeed || $dtNeed->format('Y-m-d') !== $neededDateRaw) {
                    throw new RuntimeException('Tanggal dibutuhkan tidak valid.');
                }
                if ($neededDateRaw < $prDate) {
                    throw new RuntimeException('Tanggal dibutuhkan tidak boleh lebih awal dari tanggal permintaan.');
                }
                $neededDate = $neededDateRaw;
            }

            $unitId = (int) ($_POST['hospital_unit_id'] ?? 0);
            $stmtUnit = $pdo->prepare('SELECT id, unit_name FROM hospital_units WHERE id = ? AND is_active = 1');
            $stmtUnit->execute([$unitId]);
            $unit = $stmtUnit->fetch();
            if (!$unit) {
                throw new RuntimeException('Unit pemohon wajib dipilih dari unit aktif.');
            }

            $warehouseIdRaw = (int) ($_POST['warehouse_id'] ?? 0);
            $warehouseId    = null;
            if ($warehouseIdRaw > 0) {
                $stmtWh = $pdo->prepare('SELECT id FROM warehouses WHERE id = ? AND is_active = 1');
                $stmtWh->execute([$warehouseIdRaw]);
                if (!$stmtWh->fetchColumn()) {
                    throw new RuntimeException('Gudang tujuan tidak valid atau tidak aktif.');
                }
                $warehouseId = $warehouseIdRaw;
            }

            $priority = (string) ($_POST['priority'] ?? 'normal');
            if (!array_key_exists($priority, $priorities)) {
                throw new RuntimeException('Prioritas pengajuan tidak valid.');
            }

            $notes = trim((string) ($_POST['notes'] ?? ''));
            if ($notes === '' || mb_strlen($notes) > 2000) {
                throw new RuntimeException('Alasan pengadaan wajib diisi (maks. 2000 karakter).');
            }

            $rawItemIds = (array) ($_POST['item_id'] ?? []);
            $rawQtys    = (array) ($_POST['quantity'] ?? []);
            $rawPrices  = (array) ($_POST['estimated_price'] ?? []);
            $rawNotes   = (array) ($_POST['item_notes'] ?? []);

            $itemRows = [];
            $stmtItemCheck = $pdo->prepare('SELECT id, name FROM items WHERE id = ? AND is_active = 1');

            foreach ($rawItemIds as $idx => $rawItemId) {
                $rawItemId = trim((string) $rawItemId);
                if ($rawItemId === '') {
                    continue;
                }
                $itemId = filter_var($rawItemId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($itemId === false) {
                    throw new RuntimeException('Pilihan barang tidak valid.');
                }

                $stmtItemCheck->execute([$itemId]);
                $itemRow = $stmtItemCheck->fetch();
                if (!$itemRow) {
                    throw new RuntimeException('Salah satu barang tidak ditemukan atau sudah nonaktif.');
                }
                if (isset($itemRows[$itemId])) {
                    throw new RuntimeException('Barang "' . $itemRow['name'] . '" dipilih lebih dari sekali. Gabungkan jumlahnya pada satu baris.');
                }

                $qty = filter_var($rawQtys[$idx] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]]);
                if ($qty === false) {
                    throw new RuntimeException('Jumlah untuk "' . $itemRow['name'] . '" harus bilangan bulat antara 1 sampai 1.000.000.');
                }

                $priceRaw = str_replace(',', '.', trim((string) ($rawPrices[$idx] ?? '0')));
                if (!is_numeric($priceRaw) || (float) $priceRaw < 0) {
                    throw new RuntimeException('Estimasi harga satuan untuk "' . $itemRow['name'] . '" tidak valid.');
                }
                $price = round((float) $priceRaw, 2);

                $itemNote = trim((string) ($rawNotes[$idx] ?? ''));
                if (mb_strlen($itemNote) > 255) {
                    throw new RuntimeException('Catatan barang maksimal 255 karakter.');
                }

                $itemRows[$itemId] = [
                    'item_id'         => (int) $itemId,
                    'quantity'        => (int) $qty,
                    'estimated_price' => $price,
                    'notes'           => $itemNote !== '' ? $itemNote : null,
                ];
            }

            if (!$itemRows) {
                throw new RuntimeException('Pilih minimal satu barang untuk diajukan.');
            }

            $pdo->beginTransaction();
            $prNo = generate_number('PR', 'purchase_requests', 'pr_no');

            $stmtInsPr = $pdo->prepare(
                "INSERT INTO purchase_requests
                 (pr_no, pr_date, hospital_unit_id, warehouse_id, needed_date, priority, notes, status, form_token, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'menunggu', ?, ?)"
            );
            $stmtInsPr->execute([
                $prNo,
                $prDate,
                $unit['id'],
                $warehouseId,
                $neededDate,
                $priority,
                $notes,
                $formToken,
                (int) $me['id'],
            ]);
            $newPrId = (int) $pdo->lastInsertId();

            $stmtInsDetail = $pdo->prepare(
                'INSERT INTO purchase_request_details (purchase_request_id, item_id, quantity, estimated_price, notes)
                 VALUES (?, ?, ?, ?, ?)'
            );
            foreach ($itemRows as $row) {
                $stmtInsDetail->execute([
                    $newPrId,
                    $row['item_id'],
                    $row['quantity'],
                    $row['estimated_price'],
                    $row['notes'],
                ]);
            }

            log_activity('create', 'pengadaan', "Mengajukan Purchase Request {$prNo} untuk {$unit['unit_name']}", 'purchase_requests', $newPrId);
            notify_role(
                ROLE_MANAJEMEN,
                'pengadaan',
                'PR menunggu persetujuan',
                "{$prNo} dari {$unit['unit_name']} menunggu persetujuan.",
                'modules/pengadaan/pr.php?status=menunggu'
            );

            $pdo->commit();
            flash('success', "Purchase Request {$prNo} berhasil diajukan dan menunggu persetujuan.");
            redirect('modules/pengadaan/pr.php');
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ((int) ($ex->errorInfo[1] ?? 0) === 1062 && str_contains($ex->getMessage(), 'uq_pr_token')) {
                flash('warning', 'Pengajuan Purchase Request ini sudah tersimpan sebelumnya.');
                redirect('modules/pengadaan/pr.php');
            }
            error_log('PR create error: ' . $ex->getMessage());
            flash('danger', 'Gagal menyimpan Purchase Request. Silakan coba lagi.');
            redirect('modules/pengadaan/pr.php?new=1');
        } catch (RuntimeException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash('danger', $ex->getMessage());
            redirect('modules/pengadaan/pr.php?new=1');
        }
    } elseif ($action === 'approve' || $action === 'reject') {
        if (!$canApprove) {
            flash('danger', 'Role Anda tidak memiliki izin untuk melakukan persetujuan Purchase Request.');
            redirect('modules/pengadaan/pr.php');
        }

        $prId         = (int) ($_POST['pr_id'] ?? 0);
        $rejectReason = trim((string) ($_POST['reject_reason'] ?? ''));

        try {
            if ($prId <= 0) {
                throw new RuntimeException('Data Purchase Request tidak valid.');
            }
            if ($action === 'reject' && ($rejectReason === '' || mb_strlen($rejectReason) > 255)) {
                throw new RuntimeException('Alasan penolakan wajib diisi (maks. 255 karakter).');
            }

            $pdo->beginTransaction();
            $stmtLock = $pdo->prepare('SELECT id, pr_no, status, created_by FROM purchase_requests WHERE id = ? FOR UPDATE');
            $stmtLock->execute([$prId]);
            $pr = $stmtLock->fetch();

            if (!$pr) {
                throw new RuntimeException('Purchase Request tidak ditemukan.');
            }
            if ($pr['status'] !== 'menunggu') {
                throw new RuntimeException('Status PR "' . $pr['pr_no'] . '" sudah berubah dan tidak dapat diproses ulang.');
            }

            if ($action === 'approve') {
                $stmtUpd = $pdo->prepare(
                    "UPDATE purchase_requests
                     SET status = 'disetujui', approved_by = ?, approved_at = NOW(), reject_reason = NULL
                     WHERE id = ?"
                );
                $stmtUpd->execute([(int) $me['id'], $prId]);

                log_activity('approve', 'pengadaan', "Menyetujui Purchase Request {$pr['pr_no']}", 'purchase_requests', $prId);
                notify_user(
                    (int) $pr['created_by'],
                    'pengadaan',
                    'Purchase Request disetujui',
                    "{$pr['pr_no']} telah disetujui.",
                    'modules/pengadaan/pr.php?q=' . urlencode($pr['pr_no'])
                );
                flash('success', "Purchase Request {$pr['pr_no']} berhasil disetujui.");
            } else {
                $stmtUpd = $pdo->prepare(
                    "UPDATE purchase_requests
                     SET status = 'ditolak', approved_by = ?, approved_at = NOW(), reject_reason = ?
                     WHERE id = ?"
                );
                $stmtUpd->execute([(int) $me['id'], $rejectReason, $prId]);

                log_activity('reject', 'pengadaan', "Menolak Purchase Request {$pr['pr_no']}: {$rejectReason}", 'purchase_requests', $prId);
                notify_user(
                    (int) $pr['created_by'],
                    'pengadaan',
                    'Purchase Request ditolak',
                    "{$pr['pr_no']} ditolak: {$rejectReason}",
                    'modules/pengadaan/pr.php?q=' . urlencode($pr['pr_no'])
                );
                flash('warning', "Purchase Request {$pr['pr_no']} telah ditolak.");
            }

            $pdo->commit();
        } catch (Exception $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('PR approval error: ' . $ex->getMessage());
            flash('danger', $ex instanceof PDOException ? 'Gagal memproses persetujuan PR.' : $ex->getMessage());
        }

        redirect('modules/pengadaan/pr.php');
    }
}

// ---- Data Master untuk Formulir ----
$units = $pdo->query(
    'SELECT id, unit_code, unit_name, room_name
     FROM hospital_units
     WHERE is_active = 1
     ORDER BY unit_name'
)->fetchAll();

$warehouses = $pdo->query(
    'SELECT id, warehouse_code, name
     FROM warehouses
     WHERE is_active = 1
     ORDER BY name'
)->fetchAll();

$items = $pdo->query(
    'SELECT i.id, i.item_code, i.name, i.unit_price, u.name AS unit_name
     FROM items i
     JOIN units_of_measure u ON u.id = i.unit_id
     WHERE i.is_active = 1
     ORDER BY i.name'
)->fetchAll();

// ---- Filter, Pencarian, dan Pagination Daftar PR ----
$q            = trim((string) ($_GET['q'] ?? ''));
$statusFilter = (string) ($_GET['status'] ?? '');
$openNewForm  = $canCreate && (($_GET['new'] ?? '') === '1');

$whereParts = ['1=1'];
$params     = [];

if ($statusFilter !== '' && array_key_exists($statusFilter, $statuses)) {
    $whereParts[] = 'pr.status = ?';
    $params[]     = $statusFilter;
}

if ($q !== '') {
    $like         = '%' . $q . '%';
    $whereParts[] = '(pr.pr_no LIKE ? OR hu.unit_name LIKE ? OR u.name LIKE ? OR pr.notes LIKE ?)';
    $params[]     = $like;
    $params[]     = $like;
    $params[]     = $like;
    $params[]     = $like;
}

$whereSql = implode(' AND ', $whereParts);

$stmtCount = $pdo->prepare(
    "SELECT COUNT(*)
     FROM purchase_requests pr
     LEFT JOIN hospital_units hu ON hu.id = pr.hospital_unit_id
     JOIN users u ON u.id = pr.created_by
     WHERE {$whereSql}"
);
$stmtCount->execute($params);
$total   = (int) $stmtCount->fetchColumn();
$perPage = 10;
$pages   = max(1, (int) ceil($total / $perPage));
$page    = min(max(1, (int) ($_GET['page'] ?? 1)), $pages);
$offset  = ($page - 1) * $perPage;

$stmtList = $pdo->prepare(
    "SELECT pr.*,
            COALESCE(hu.unit_name, '-') AS unit_name,
            COALESCE(hu.unit_code, '') AS unit_code,
            COALESCE(w.name, '-') AS warehouse_name,
            u.name AS creator_name,
            a.name AS approver_name,
            COALESCE(agg.item_count, 0) AS item_count,
            COALESCE(agg.total_qty, 0) AS total_qty,
            COALESCE(agg.est_total, 0) AS est_total
     FROM purchase_requests pr
     LEFT JOIN hospital_units hu ON hu.id = pr.hospital_unit_id
     LEFT JOIN warehouses w ON w.id = pr.warehouse_id
     JOIN users u ON u.id = pr.created_by
     LEFT JOIN users a ON a.id = pr.approved_by
     LEFT JOIN (
         SELECT purchase_request_id,
                COUNT(*) AS item_count,
                SUM(quantity) AS total_qty,
                SUM(quantity * estimated_price) AS est_total
         FROM purchase_request_details
         GROUP BY purchase_request_id
     ) agg ON agg.purchase_request_id = pr.id
     WHERE {$whereSql}
     ORDER BY pr.id DESC
     LIMIT {$perPage} OFFSET {$offset}"
);
$stmtList->execute($params);
$rows = $stmtList->fetchAll();

// Ambil detail barang untuk seluruh PR di halaman aktif (untuk Modal Detail)
$detailsByPr = [];
if ($rows) {
    $prIds = array_map(static fn(array $r): int => (int) $r['id'], $rows);
    $marks = implode(',', array_fill(0, count($prIds), '?'));
    $stmtDetails = $pdo->prepare(
        "SELECT d.purchase_request_id, d.quantity, d.estimated_price, d.notes,
                (d.quantity * d.estimated_price) AS subtotal,
                i.item_code, i.name AS item_name, um.name AS unit_name
         FROM purchase_request_details d
         JOIN items i ON i.id = d.item_id
         JOIN units_of_measure um ON um.id = i.unit_id
         WHERE d.purchase_request_id IN ({$marks})
         ORDER BY d.id ASC"
    );
    $stmtDetails->execute($prIds);
    foreach ($stmtDetails->fetchAll() as $d) {
        $detailsByPr[(int) $d['purchase_request_id']][] = [
            'item_code'       => $d['item_code'],
            'item_name'       => $d['item_name'],
            'unit_name'       => $d['unit_name'],
            'quantity'        => (int) $d['quantity'],
            'estimated_price' => (float) $d['estimated_price'],
            'subtotal'        => (float) $d['subtotal'],
            'notes'           => $d['notes'] ?? '',
        ];
    }
}

$statusBadge = static function (string $status) use ($statuses): string {
    $map = [
        'draft'       => 'text-bg-secondary',
        'menunggu'    => 'text-bg-warning',
        'disetujui'   => 'text-bg-info',
        'ditolak'     => 'text-bg-danger',
        'diproses_po' => 'text-bg-primary',
        'selesai'     => 'text-bg-success',
        'dibatalkan'  => 'text-bg-secondary',
    ];
    $label = $statuses[$status] ?? ucfirst(str_replace('_', ' ', $status));
    return '<span class="badge ' . ($map[$status] ?? 'text-bg-secondary') . '">' . e($label) . '</span>';
};

$priorityBadge = static function (string $priority) use ($priorities): string {
    $map = [
        'rendah' => 'text-bg-light text-dark border',
        'normal' => 'text-bg-light text-dark border',
        'tinggi' => 'text-bg-warning',
        'cito'   => 'text-bg-danger',
    ];
    return '<span class="badge ' . ($map[$priority] ?? 'text-bg-light') . '">' . e($priorities[$priority] ?? ucfirst($priority)) . '</span>';
};

// Preview perkiraan nomor PR berikutnya (nomor final tetap dikunci generate_number() saat simpan)
$prHead    = 'PR-' . date('Ym') . '-';
$stmtNext  = $pdo->prepare('SELECT pr_no FROM purchase_requests WHERE pr_no LIKE ? ORDER BY LENGTH(pr_no) DESC, pr_no DESC LIMIT 1');
$stmtNext->execute([$prHead . '%']);
$lastPrNo  = (string) $stmtNext->fetchColumn();
$nextSeq   = preg_match('/(\d+)$/', $lastPrNo, $m) ? ((int) $m[1]) + 1 : 1;
$prPreview = $prHead . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);

$modalPayload = [];
foreach ($rows as $r) {
    $id = (int) $r['id'];
    $modalPayload[$id] = [
        'id'             => $id,
        'pr_no'          => $r['pr_no'],
        'pr_date'        => format_tanggal($r['pr_date']),
        'needed_date'    => $r['needed_date'] ? format_tanggal($r['needed_date']) : '-',
        'unit_name'      => $r['unit_name'],
        'warehouse_name' => $r['warehouse_name'],
        'priority'       => $priorities[$r['priority']] ?? ucfirst($r['priority']),
        'status'         => $r['status'],
        'status_label'   => $statuses[$r['status']] ?? ucfirst($r['status']),
        'creator_name'   => $r['creator_name'],
        'approver_name'  => $r['approver_name'] ?: '-',
        'approved_at'    => $r['approved_at'] ? format_tanggal($r['approved_at'], true) : '-',
        'reject_reason'  => $r['reject_reason'] ?: '',
        'notes'          => $r['notes'] ?: '-',
        'est_total'      => (float) $r['est_total'],
        'items'          => $detailsByPr[$id] ?? [],
    ];
}

$pageTitle = 'Purchase Request (PR)';
require __DIR__ . '/../../layouts/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
        <h4 class="mb-1">Purchase Request (PR)</h4>
        <p class="text-muted mb-0">Pengajuan permintaan pembelian barang dari unit kerja dan persetujuan pengadaan.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(url('modules/pengadaan/index.php')) ?>" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i>Ringkasan
        </a>
        <?php if ($canCreate): ?>
            <button type="button" class="btn btn-primary" data-bs-toggle="collapse" data-bs-target="#collapseFormPr"
                    aria-expanded="<?= $openNewForm ? 'true' : 'false' ?>" aria-controls="collapseFormPr">
                <i class="bi bi-plus-lg me-1"></i>Ajukan PR Baru
            </button>
        <?php endif; ?>
    </div>
</div>

<?php if ($canCreate): ?>
<div class="collapse <?= $openNewForm ? 'show' : '' ?> mb-4" id="collapseFormPr">
    <div class="card border-primary-subtle">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <span><i class="bi bi-clipboard-plus me-2 text-primary"></i>Formulir Pengajuan Purchase Request</span>
            <span class="badge text-bg-light border">Perkiraan No. PR: <code><?= e($prPreview) ?></code></span>
        </div>
        <div class="card-body">
            <form method="post" action="<?= e(url('modules/pengadaan/pr.php')) ?>" id="formCreatePr">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create">
                <input type="hidden" name="form_token" value="<?= e(bin2hex(random_bytes(16))) ?>">

                <div class="row g-3 mb-3">
                    <div class="col-md-3">
                        <label class="form-label">Nomor PR (Otomatis)</label>
                        <input type="text" class="form-control bg-light" value="<?= e($prPreview) ?>" readonly>
                        <div class="form-text">Digenerate otomatis &amp; unik saat disimpan.</div>
                    </div>
                    <div class="col-md-3">
                        <label for="pr_date" class="form-label">Tanggal Permintaan *</label>
                        <input type="date" id="pr_date" name="pr_date" class="form-control"
                               value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-md-3">
                        <label for="needed_date" class="form-label">Tanggal Dibutuhkan</label>
                        <input type="date" id="needed_date" name="needed_date" class="form-control" min="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-3">
                        <label for="priority" class="form-label">Prioritas *</label>
                        <select id="priority" name="priority" class="form-select" required>
                            <?php foreach ($priorities as $pKey => $pLabel): ?>
                                <option value="<?= e($pKey) ?>" <?= $pKey === 'normal' ? 'selected' : '' ?>><?= e($pLabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label for="hospital_unit_id" class="form-label">Unit Pemohon *</label>
                        <select id="hospital_unit_id" name="hospital_unit_id" class="form-select" required>
                            <option value="">-- Pilih Unit / Ruangan --</option>
                            <?php foreach ($units as $u): ?>
                                <option value="<?= (int) $u['id'] ?>">
                                    <?= e($u['unit_code'] . ' - ' . $u['unit_name'] . ' (' . $u['room_name'] . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label for="warehouse_id" class="form-label">Gudang Tujuan (Opsional)</label>
                        <select id="warehouse_id" name="warehouse_id" class="form-select">
                            <option value="">-- Pilih Gudang Tujuan --</option>
                            <?php foreach ($warehouses as $w): ?>
                                <option value="<?= (int) $w['id'] ?>">
                                    <?= e($w['warehouse_code'] . ' - ' . $w['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-12">
                        <label for="pr_notes" class="form-label">Alasan Pengadaan *</label>
                        <textarea id="pr_notes" name="notes" class="form-control" rows="2" maxlength="2000"
                                  placeholder="Jelaskan kebutuhan pengadaan barang, urgensi, atau kondisi stok saat ini..." required></textarea>
                    </div>
                </div>

                <div class="border rounded-3 p-3 bg-light-subtle mb-3">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                        <span class="fw-semibold"><i class="bi bi-box-seam me-1"></i>Daftar Barang yang Diajukan *</span>
                        <button type="button" class="btn btn-sm btn-outline-primary" id="btnAddPrItem">
                            <i class="bi bi-plus-lg me-1"></i>Tambah Baris Barang
                        </button>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-bordered bg-white align-middle mb-0" id="prItemsTable">
                            <thead>
                                <tr>
                                    <th style="min-width:250px;">Barang</th>
                                    <th style="width:110px;">Jumlah</th>
                                    <th style="width:170px;">Estimasi Harga (Rp)</th>
                                    <th style="width:160px;" class="text-end">Subtotal</th>
                                    <th style="min-width:160px;">Catatan</th>
                                    <th style="width:54px;" class="text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="prItemsBody">
                                <tr class="pr-item-row">
                                    <td>
                                        <select name="item_id[]" class="form-select form-select-sm pr-item-select" required>
                                            <option value="">-- Pilih Barang --</option>
                                            <?php foreach ($items as $it): ?>
                                                <option value="<?= (int) $it['id'] ?>"
                                                        data-price="<?= e((string) $it['unit_price']) ?>"
                                                        data-unit="<?= e($it['unit_name']) ?>">
                                                    <?= e($it['item_code'] . ' - ' . $it['name'] . ' (' . $it['unit_name'] . ')') ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td>
                                        <input type="number" name="quantity[]" class="form-control form-control-sm text-end pr-qty"
                                               min="1" max="1000000" value="1" required>
                                    </td>
                                    <td>
                                        <input type="number" name="estimated_price[]" class="form-control form-control-sm text-end pr-price"
                                               min="0" step="0.01" value="0" required>
                                    </td>
                                    <td class="text-end text-nowrap fw-semibold pr-row-subtotal">Rp 0</td>
                                    <td>
                                        <input type="text" name="item_notes[]" class="form-control form-control-sm"
                                               maxlength="255" placeholder="Opsional">
                                    </td>
                                    <td class="text-center">
                                        <button type="button" class="btn btn-sm btn-outline-danger pr-remove-row" title="Hapus baris">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                            <tfoot>
                                <tr class="table-light">
                                    <th colspan="3" class="text-end">Estimasi Total Biaya</th>
                                    <th class="text-end text-primary fs-6 text-nowrap" id="prGrandTotal">Rp 0</th>
                                    <th colspan="2"></th>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>

                <div class="d-flex flex-wrap gap-2">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-send me-1"></i>Simpan &amp; Ajukan PR
                    </button>
                    <button type="button" class="btn btn-light" data-bs-toggle="collapse" data-bs-target="#collapseFormPr">
                        Tutup
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header d-flex flex-wrap align-items-center gap-2">
        <span>Daftar Purchase Request <span class="badge text-bg-light ms-1"><?= number_format($total, 0, ',', '.') ?></span></span>
    </div>
    <div class="card-body border-bottom">
        <form method="get" action="<?= e(url('modules/pengadaan/pr.php')) ?>" class="row g-2 align-items-center">
            <div class="col-md-5">
                <input type="text" name="q" class="form-control" value="<?= e($q) ?>"
                       placeholder="Cari no. PR, unit pemohon, pengaju, atau alasan...">
            </div>
            <div class="col-md-4">
                <select name="status" class="form-select">
                    <option value="">Semua Status</option>
                    <?php foreach ($statuses as $sKey => $sLabel): ?>
                        <option value="<?= e($sKey) ?>" <?= $statusFilter === $sKey ? 'selected' : '' ?>><?= e($sLabel) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-outline-primary flex-grow-1">
                    <i class="bi bi-search me-1"></i>Filter
                </button>
                <?php if ($q !== '' || $statusFilter !== ''): ?>
                    <a href="<?= e(url('modules/pengadaan/pr.php')) ?>" class="btn btn-light">Reset</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>No. PR</th>
                    <th>Tanggal</th>
                    <th>Unit Pemohon</th>
                    <th>Alasan Pengadaan</th>
                    <th class="text-center">Item</th>
                    <th class="text-end">Estimasi Total</th>
                    <th>Prioritas</th>
                    <th>Pengaju</th>
                    <th>Status</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr>
                    <td colspan="10" class="text-center text-muted py-4">Belum ada data Purchase Request yang sesuai.</td>
                </tr>
            <?php endif; ?>
            <?php foreach ($rows as $r): ?>
                <?php
                    $prId = (int) $r['id'];
                    $shortNote = mb_strlen((string) $r['notes']) > 65
                        ? mb_substr((string) $r['notes'], 0, 65) . '...'
                        : (string) $r['notes'];
                ?>
                <tr>
                    <td class="text-nowrap"><code><?= e($r['pr_no']) ?></code></td>
                    <td class="text-nowrap"><?= e(format_tanggal($r['pr_date'])) ?></td>
                    <td><?= e($r['unit_name']) ?></td>
                    <td>
                        <div><?= e($shortNote ?: '-') ?></div>
                        <?php if ($r['status'] === 'ditolak' && !empty($r['reject_reason'])): ?>
                            <div class="small text-danger mt-1">
                                <i class="bi bi-info-circle me-1"></i>Alasan tolak: <?= e($r['reject_reason']) ?>
                            </div>
                        <?php endif; ?>
                    </td>
                    <td class="text-center text-nowrap"><?= (int) $r['item_count'] ?> brg (<?= (int) $r['total_qty'] ?>)</td>
                    <td class="text-end text-nowrap fw-semibold"><?= e(format_rupiah($r['est_total'])) ?></td>
                    <td class="text-nowrap"><?= $priorityBadge($r['priority']) ?></td>
                    <td class="text-nowrap"><?= e($r['creator_name']) ?></td>
                    <td class="text-nowrap"><?= $statusBadge($r['status']) ?></td>
                    <td class="text-end text-nowrap">
                        <div class="d-inline-flex gap-1">
                            <button type="button" class="btn btn-sm btn-outline-primary btn-pr-detail"
                                    data-pr-id="<?= $prId ?>" title="Lihat Detail Item PR">
                                <i class="bi bi-eye me-1"></i>Detail
                            </button>

                            <?php if ($canApprove && $r['status'] === 'menunggu'): ?>
                                <form method="post" action="<?= e(url('modules/pengadaan/pr.php')) ?>" class="d-inline"
                                      data-confirm="Setujui Purchase Request <?= e($r['pr_no']) ?> dari <?= e($r['unit_name']) ?>?"
                                      data-confirm-title="Setujui Purchase Request?"
                                      data-confirm-ok="Ya, Setujui"
                                      data-confirm-variant="success">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="approve">
                                    <input type="hidden" name="pr_id" value="<?= $prId ?>">
                                    <button type="submit" class="btn btn-sm btn-success" title="Setujui PR">
                                        <i class="bi bi-check-lg"></i> Setujui
                                    </button>
                                </form>

                                <button type="button" class="btn btn-sm btn-outline-danger btn-pr-reject"
                                        data-pr-id="<?= $prId ?>"
                                        data-pr-no="<?= e($r['pr_no']) ?>"
                                        title="Tolak PR">
                                    <i class="bi bi-x-lg"></i> Tolak
                                </button>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($pages > 1): ?>
        <div class="card-footer bg-white d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="small text-muted">
                Halaman <?= $page ?> dari <?= $pages ?> (total <?= number_format($total, 0, ',', '.') ?> data)
            </div>
            <nav aria-label="Navigasi halaman Purchase Request">
                <ul class="pagination pagination-sm mb-0">
                    <?php
                    $buildPageUrl = static function (int $p): string {
                        return url('modules/pengadaan/pr.php?' . http_build_query(array_merge($_GET, ['page' => $p])));
                    };
                    ?>
                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= e($buildPageUrl(max(1, $page - 1))) ?>">&laquo;</a>
                    </li>
                    <?php for ($p = 1; $p <= $pages; $p++): ?>
                        <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                            <a class="page-link" href="<?= e($buildPageUrl($p)) ?>"><?= $p ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?= $page >= $pages ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= e($buildPageUrl(min($pages, $page + 1))) ?>">&raquo;</a>
                    </li>
                </ul>
            </nav>
        </div>
    <?php endif; ?>
</div>

<!-- Modal Detail Item Purchase Request -->
<div class="modal fade" id="modalPrDetail" tabindex="-1" aria-labelledby="modalPrDetailLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalPrDetailLabel">Detail Purchase Request</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2 mb-3 small">
                    <div class="col-md-6">
                        <div><span class="text-muted">No. PR:</span> <code id="detPrNo">-</code></div>
                        <div><span class="text-muted">Tanggal Pengajuan:</span> <strong id="detPrDate">-</strong></div>
                        <div><span class="text-muted">Tanggal Dibutuhkan:</span> <strong id="detNeededDate">-</strong></div>
                        <div><span class="text-muted">Unit Pemohon:</span> <strong id="detUnit">-</strong></div>
                    </div>
                    <div class="col-md-6">
                        <div><span class="text-muted">Gudang Tujuan:</span> <strong id="detWarehouse">-</strong></div>
                        <div><span class="text-muted">Prioritas:</span> <strong id="detPriority">-</strong></div>
                        <div><span class="text-muted">Status:</span> <strong id="detStatus">-</strong></div>
                        <div><span class="text-muted">Diajukan oleh:</span> <strong id="detCreator">-</strong></div>
                    </div>
                    <div class="col-12 mt-2">
                        <div class="p-2 rounded bg-light border">
                            <div class="text-muted mb-1">Alasan Pengadaan:</div>
                            <div id="detNotes">-</div>
                        </div>
                    </div>
                    <div class="col-12 d-none" id="detApprovalBox">
                        <div class="p-2 rounded bg-light border">
                            <div><span class="text-muted">Diproses oleh:</span> <strong id="detApprover">-</strong> (<span id="detApprovedAt">-</span>)</div>
                            <div class="text-danger d-none mt-1" id="detRejectWrap">
                                <span class="fw-semibold">Alasan Penolakan:</span> <span id="detRejectReason"></span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Kode</th>
                                <th>Nama Barang</th>
                                <th>Satuan</th>
                                <th class="text-end">Jumlah</th>
                                <th class="text-end">Est. Harga</th>
                                <th class="text-end">Subtotal</th>
                                <th>Catatan</th>
                            </tr>
                        </thead>
                        <tbody id="detItemsBody"></tbody>
                        <tfoot>
                            <tr class="table-light">
                                <th colspan="5" class="text-end">Total Estimasi Biaya</th>
                                <th class="text-end text-primary text-nowrap" id="detGrandTotal">Rp 0</th>
                                <th></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<?php if ($canApprove): ?>
<!-- Modal Tolak Purchase Request -->
<div class="modal fade" id="modalPrReject" tabindex="-1" aria-labelledby="modalPrRejectLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" action="<?= e(url('modules/pengadaan/pr.php')) ?>" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reject">
            <input type="hidden" name="pr_id" id="rejectPrId" value="">
            <div class="modal-header">
                <h5 class="modal-title" id="modalPrRejectLabel">Tolak Purchase Request</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">Anda akan menolak pengajuan <code id="rejectPrNo"></code>.</p>
                <label for="rejectReasonInput" class="form-label">Alasan Penolakan *</label>
                <textarea id="rejectReasonInput" name="reject_reason" class="form-control" rows="3" maxlength="255"
                          placeholder="Tuliskan alasan penolakan pengajuan PR ini..." required></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-danger">Tolak PR</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php
$jsonPayload = json_encode($modalPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$pageScripts = <<<HTML
<script>
(function () {
    var prDetailsData = {$jsonPayload};

    function formatRupiah(num) {
        var val = Number(num) || 0;
        return 'Rp ' + val.toLocaleString('id-ID', { maximumFractionDigits: 2 });
    }

    // ---- Form Dinamis Multi-Barang ----
    var tbody = document.getElementById('prItemsBody');
    var btnAdd = document.getElementById('btnAddPrItem');
    var grandTotalEl = document.getElementById('prGrandTotal');

    function recalcFormTotals() {
        if (!tbody || !grandTotalEl) return;
        var total = 0;
        tbody.querySelectorAll('.pr-item-row').forEach(function (row) {
            var qty = parseFloat(row.querySelector('.pr-qty').value) || 0;
            var price = parseFloat(row.querySelector('.pr-price').value) || 0;
            var sub = Math.max(0, qty) * Math.max(0, price);
            row.querySelector('.pr-row-subtotal').textContent = formatRupiah(sub);
            total += sub;
        });
        grandTotalEl.textContent = formatRupiah(total);
    }

    if (tbody && btnAdd) {
        btnAdd.addEventListener('click', function () {
            var clone = tbody.firstElementChild.cloneNode(true);
            clone.querySelector('.pr-item-select').value = '';
            clone.querySelector('.pr-qty').value = '1';
            clone.querySelector('.pr-price').value = '0';
            clone.querySelector('input[name="item_notes[]"]').value = '';
            clone.querySelector('.pr-row-subtotal').textContent = 'Rp 0';
            tbody.appendChild(clone);
            recalcFormTotals();
        });

        tbody.addEventListener('change', function (e) {
            if (e.target.classList.contains('pr-item-select')) {
                var opt = e.target.options[e.target.selectedIndex];
                var row = e.target.closest('.pr-item-row');
                var priceInput = row.querySelector('.pr-price');
                if (opt && opt.value !== '') {
                    priceInput.value = opt.getAttribute('data-price') || '0';
                } else {
                    priceInput.value = '0';
                }
                recalcFormTotals();
            }
        });

        tbody.addEventListener('input', function (e) {
            if (e.target.classList.contains('pr-qty') || e.target.classList.contains('pr-price')) {
                recalcFormTotals();
            }
        });

        tbody.addEventListener('click', function (e) {
            var btn = e.target.closest('.pr-remove-row');
            if (!btn) return;
            if (tbody.querySelectorAll('.pr-item-row').length > 1) {
                btn.closest('.pr-item-row').remove();
                recalcFormTotals();
            }
        });
    }

    // ---- Modal Detail PR ----
    var detailModalEl = document.getElementById('modalPrDetail');
    var detailModal = detailModalEl ? new bootstrap.Modal(detailModalEl) : null;

    document.querySelectorAll('.btn-pr-detail').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!detailModal) return;
            var prId = btn.getAttribute('data-pr-id');
            var data = prDetailsData[prId];
            if (!data) return;

            document.getElementById('detPrNo').textContent = data.pr_no;
            document.getElementById('detPrDate').textContent = data.pr_date;
            document.getElementById('detNeededDate').textContent = data.needed_date;
            document.getElementById('detUnit').textContent = data.unit_name;
            document.getElementById('detWarehouse').textContent = data.warehouse_name;
            document.getElementById('detPriority').textContent = data.priority;
            document.getElementById('detStatus').textContent = data.status_label;
            document.getElementById('detCreator').textContent = data.creator_name;
            document.getElementById('detNotes').textContent = data.notes;
            document.getElementById('detGrandTotal').textContent = formatRupiah(data.est_total);

            var approvalBox = document.getElementById('detApprovalBox');
            var rejectWrap = document.getElementById('detRejectWrap');
            if (data.approver_name && data.approver_name !== '-') {
                approvalBox.classList.remove('d-none');
                document.getElementById('detApprover').textContent = data.approver_name;
                document.getElementById('detApprovedAt').textContent = data.approved_at;
                if (data.reject_reason) {
                    rejectWrap.classList.remove('d-none');
                    document.getElementById('detRejectReason').textContent = data.reject_reason;
                } else {
                    rejectWrap.classList.add('d-none');
                    document.getElementById('detRejectReason').textContent = '';
                }
            } else {
                approvalBox.classList.add('d-none');
            }

            var detBody = document.getElementById('detItemsBody');
            detBody.innerHTML = '';
            if (!data.items || data.items.length === 0) {
                var emptyTr = document.createElement('tr');
                var emptyTd = document.createElement('td');
                emptyTd.colSpan = 7;
                emptyTd.className = 'text-center text-muted py-3';
                emptyTd.textContent = 'Tidak ada rincian barang.';
                emptyTr.appendChild(emptyTd);
                detBody.appendChild(emptyTr);
            } else {
                data.items.forEach(function (it) {
                    var tr = document.createElement('tr');
                    var cells = [
                        { text: it.item_code, cls: 'text-nowrap' },
                        { text: it.item_name, cls: '' },
                        { text: it.unit_name, cls: 'text-nowrap' },
                        { text: String(it.quantity), cls: 'text-end text-nowrap' },
                        { text: formatRupiah(it.estimated_price), cls: 'text-end text-nowrap' },
                        { text: formatRupiah(it.subtotal), cls: 'text-end text-nowrap fw-semibold' },
                        { text: it.notes || '-', cls: 'small text-muted' }
                    ];
                    cells.forEach(function (c) {
                        var td = document.createElement('td');
                        td.className = c.cls;
                        td.textContent = c.text;
                        tr.appendChild(td);
                    });
                    detBody.appendChild(tr);
                });
            }

            detailModal.show();
        });
    });

    // ---- Modal Tolak PR ----
    var rejectModalEl = document.getElementById('modalPrReject');
    var rejectModal = rejectModalEl ? new bootstrap.Modal(rejectModalEl) : null;
    document.querySelectorAll('.btn-pr-reject').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!rejectModal) return;
            document.getElementById('rejectPrId').value = btn.getAttribute('data-pr-id') || '';
            document.getElementById('rejectPrNo').textContent = btn.getAttribute('data-pr-no') || '';
            document.getElementById('rejectReasonInput').value = '';
            rejectModal.show();
        });
    });
})();
</script>
HTML;
require __DIR__ . '/../../layouts/footer.php';
?>
