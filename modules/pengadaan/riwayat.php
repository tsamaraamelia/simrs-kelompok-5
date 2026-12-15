<?php
/**
 * MODUL : Pengadaan & Pembelian — Laporan & Riwayat Pengadaan
 * PEMILIK: Anggota 4
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_PENGADAAN, ROLE_MANAJEMEN]);

$me = current_user();

// ---- Validasi Filter Periode & Pemasok ----
$isValidDate = static function (string $d): bool {
    if ($d === '') {
        return false;
    }
    $dt = DateTime::createFromFormat('!Y-m-d', $d);
    return $dt && $dt->format('Y-m-d') === $d;
};

$fromRaw    = trim((string) ($_GET['from'] ?? ''));
$toRaw      = trim((string) ($_GET['to'] ?? ''));
$from       = $isValidDate($fromRaw) ? $fromRaw : '';
$to         = $isValidDate($toRaw) ? $toRaw : '';
$supplierId = max(0, (int) ($_GET['supplier_id'] ?? 0));

if ($from !== '' && $to !== '' && $from > $to) {
    [$from, $to] = [$to, $from];
}

// Daftar pemasok untuk dropdown filter
$suppliers = $pdo->query(
    'SELECT id, supplier_code, company_name FROM suppliers ORDER BY company_name ASC'
)->fetchAll();

$selectedSupplierName = 'Semua Pemasok';
foreach ($suppliers as $sup) {
    if ((int) $sup['id'] === $supplierId) {
        $selectedSupplierName = $sup['supplier_code'] . ' - ' . $sup['company_name'];
        break;
    }
}

$periodLabel = 'Semua Periode';
if ($from !== '' && $to !== '') {
    $periodLabel = format_tanggal($from) . ' s.d. ' . format_tanggal($to);
} elseif ($from !== '') {
    $periodLabel = 'Mulai ' . format_tanggal($from);
} elseif ($to !== '') {
    $periodLabel = 'Sampai ' . format_tanggal($to);
}

// ---- Helper Kondisi Filter per Entitas ----
// 1) Purchase Requests
$prWhere  = ['1=1'];
$prParams = [];
if ($from !== '') {
    $prWhere[]  = 'pr.pr_date >= ?';
    $prParams[] = $from;
}
if ($to !== '') {
    $prWhere[]  = 'pr.pr_date <= ?';
    $prParams[] = $to;
}
if ($supplierId > 0) {
    $prWhere[]  = 'EXISTS (SELECT 1 FROM purchase_orders po_f WHERE po_f.purchase_request_id = pr.id AND po_f.supplier_id = ?)';
    $prParams[] = $supplierId;
}
$prWhereSql = implode(' AND ', $prWhere);

// 2) Purchase Orders
$poWhere  = ['1=1'];
$poParams = [];
if ($from !== '') {
    $poWhere[]  = 'po.po_date >= ?';
    $poParams[] = $from;
}
if ($to !== '') {
    $poWhere[]  = 'po.po_date <= ?';
    $poParams[] = $to;
}
if ($supplierId > 0) {
    $poWhere[]  = 'po.supplier_id = ?';
    $poParams[] = $supplierId;
}
$poWhereSql = implode(' AND ', $poWhere);

// 3) Purchase Receipts
$recWhere  = ['1=1'];
$recParams = [];
if ($from !== '') {
    $recWhere[]  = 'rec.receipt_date >= ?';
    $recParams[] = $from . ' 00:00:00';
}
if ($to !== '') {
    $recWhere[]  = 'rec.receipt_date <= ?';
    $recParams[] = $to . ' 23:59:59';
}
if ($supplierId > 0) {
    $recWhere[]  = 'rec.supplier_id = ?';
    $recParams[] = $supplierId;
}
$recWhereSql = implode(' AND ', $recWhere);

// 4) Purchase Returns
$retWhere  = ['1=1'];
$retParams = [];
if ($from !== '') {
    $retWhere[]  = 'rt.return_date >= ?';
    $retParams[] = $from;
}
if ($to !== '') {
    $retWhere[]  = 'rt.return_date <= ?';
    $retParams[] = $to;
}
if ($supplierId > 0) {
    $retWhere[]  = 'rt.supplier_id = ?';
    $retParams[] = $supplierId;
}
$retWhereSql = implode(' AND ', $retWhere);

// ---- Query Ringkasan Statistik Aktual ----
$stmtPrSummary = $pdo->prepare(
    "SELECT COUNT(*) AS total_count,
            COALESCE(SUM(CASE WHEN pr.status NOT IN ('ditolak','dibatalkan') THEN COALESCE(agg.est_total, 0) ELSE 0 END), 0) AS est_value
     FROM purchase_requests pr
     LEFT JOIN (
         SELECT purchase_request_id, SUM(quantity * estimated_price) AS est_total
         FROM purchase_request_details
         GROUP BY purchase_request_id
     ) agg ON agg.purchase_request_id = pr.id
     WHERE {$prWhereSql}"
);
$stmtPrSummary->execute($prParams);
$prSummary = $stmtPrSummary->fetch();

$stmtPoSummary = $pdo->prepare(
    "SELECT COUNT(*) AS total_count,
            COALESCE(SUM(CASE WHEN po.status NOT IN ('ditolak','dibatalkan') THEN 1 ELSE 0 END), 0) AS valid_count,
            COALESCE(SUM(CASE WHEN po.status NOT IN ('ditolak','dibatalkan') THEN po.total_amount ELSE 0 END), 0) AS valid_value
     FROM purchase_orders po
     WHERE {$poWhereSql}"
);
$stmtPoSummary->execute($poParams);
$poSummary = $stmtPoSummary->fetch();

$stmtRecSummary = $pdo->prepare(
    "SELECT COUNT(*) AS total_count,
            COALESCE(SUM(CASE WHEN rec.status = 'diterima' THEN 1 ELSE 0 END), 0) AS valid_count,
            COALESCE(SUM(CASE WHEN rec.status = 'diterima' THEN COALESCE(agg.good_value, 0) ELSE 0 END), 0) AS valid_value
     FROM purchase_receipts rec
     LEFT JOIN (
         SELECT purchase_receipt_id,
                SUM(CASE WHEN item_condition = 'baik' THEN quantity_received * unit_price ELSE 0 END) AS good_value
         FROM purchase_receipt_details
         GROUP BY purchase_receipt_id
     ) agg ON agg.purchase_receipt_id = rec.id
     WHERE {$recWhereSql}"
);
$stmtRecSummary->execute($recParams);
$recSummary = $stmtRecSummary->fetch();

$stmtRetSummary = $pdo->prepare(
    "SELECT COUNT(*) AS total_count,
            COALESCE(SUM(CASE WHEN rt.status NOT IN ('ditolak','dibatalkan') THEN 1 ELSE 0 END), 0) AS valid_count,
            COALESCE(SUM(CASE WHEN rt.status NOT IN ('ditolak','dibatalkan') THEN rt.total_amount ELSE 0 END), 0) AS valid_value
     FROM purchase_returns rt
     WHERE {$retWhereSql}"
);
$stmtRetSummary->execute($retParams);
$retSummary = $stmtRetSummary->fetch();

// ---- Query Rekap Pembelian per Pemasok ----
$poSubWhere = ["po.status NOT IN ('ditolak', 'dibatalkan')"];
$poSubParam = [];
if ($from !== '') {
    $poSubWhere[] = 'po.po_date >= ?';
    $poSubParam[] = $from;
}
if ($to !== '') {
    $poSubWhere[] = 'po.po_date <= ?';
    $poSubParam[] = $to;
}

$rtSubWhere = ["rt.status NOT IN ('ditolak', 'dibatalkan')"];
$rtSubParam = [];
if ($from !== '') {
    $rtSubWhere[] = 'rt.return_date >= ?';
    $rtSubParam[] = $from;
}
if ($to !== '') {
    $rtSubWhere[] = 'rt.return_date <= ?';
    $rtSubParam[] = $to;
}

$supFilterSql = $supplierId > 0 ? 'WHERE s.id = ?' : '';
$supParams    = array_merge($poSubParam, $rtSubParam, $supplierId > 0 ? [$supplierId] : []);

$stmtSupRecap = $pdo->prepare(
    "SELECT s.id, s.supplier_code, s.company_name,
            COALESCE(po_agg.po_count, 0) AS po_count,
            COALESCE(po_agg.po_total, 0) AS po_total,
            COALESCE(rt_agg.ret_count, 0) AS ret_count,
            COALESCE(rt_agg.ret_total, 0) AS ret_total,
            (COALESCE(po_agg.po_total, 0) - COALESCE(rt_agg.ret_total, 0)) AS net_total
     FROM suppliers s
     LEFT JOIN (
         SELECT po.supplier_id, COUNT(*) AS po_count, SUM(po.total_amount) AS po_total
         FROM purchase_orders po
         WHERE " . implode(' AND ', $poSubWhere) . "
         GROUP BY po.supplier_id
     ) po_agg ON po_agg.supplier_id = s.id
     LEFT JOIN (
         SELECT rt.supplier_id, COUNT(*) AS ret_count, SUM(rt.total_amount) AS ret_total
         FROM purchase_returns rt
         WHERE " . implode(' AND ', $rtSubWhere) . "
         GROUP BY rt.supplier_id
     ) rt_agg ON rt_agg.supplier_id = s.id
     {$supFilterSql}
     ORDER BY po_total DESC, s.company_name ASC"
);
$stmtSupRecap->execute($supParams);
$supplierRecaps = $stmtSupRecap->fetchAll();

$recapTotals = ['po_count' => 0, 'po_total' => 0.0, 'ret_count' => 0, 'ret_total' => 0.0, 'net_total' => 0.0];
foreach ($supplierRecaps as $sr) {
    $recapTotals['po_count']  += (int) $sr['po_count'];
    $recapTotals['po_total']  += (float) $sr['po_total'];
    $recapTotals['ret_count'] += (int) $sr['ret_count'];
    $recapTotals['ret_total'] += (float) $sr['ret_total'];
    $recapTotals['net_total'] += (float) $sr['net_total'];
}

// ---- Query 4 Tabel Riwayat Transaksi Lengkap ----
// 1) Riwayat PR
$stmtPrList = $pdo->prepare(
    "SELECT pr.id, pr.pr_no, pr.pr_date, pr.priority, pr.status, pr.notes,
            COALESCE(hu.unit_name, '-') AS unit_name,
            u.name AS creator_name,
            COALESCE(agg.est_total, 0) AS est_total
     FROM purchase_requests pr
     LEFT JOIN hospital_units hu ON hu.id = pr.hospital_unit_id
     JOIN users u ON u.id = pr.created_by
     LEFT JOIN (
         SELECT purchase_request_id, SUM(quantity * estimated_price) AS est_total
         FROM purchase_request_details
         GROUP BY purchase_request_id
     ) agg ON agg.purchase_request_id = pr.id
     WHERE {$prWhereSql}
     ORDER BY pr.pr_date DESC, pr.id DESC"
);
$stmtPrList->execute($prParams);
$prRows = $stmtPrList->fetchAll();

// 2) Riwayat PO
$stmtPoList = $pdo->prepare(
    "SELECT po.id, po.po_no, po.po_date, po.total_amount, po.status,
            pr.pr_no, s.company_name AS supplier_name, w.name AS warehouse_name
     FROM purchase_orders po
     LEFT JOIN purchase_requests pr ON pr.id = po.purchase_request_id
     JOIN suppliers s ON s.id = po.supplier_id
     JOIN warehouses w ON w.id = po.warehouse_id
     WHERE {$poWhereSql}
     ORDER BY po.po_date DESC, po.id DESC"
);
$stmtPoList->execute($poParams);
$poRows = $stmtPoList->fetchAll();

// 3) Riwayat Penerimaan
$stmtRecList = $pdo->prepare(
    "SELECT rec.id, rec.receipt_no, rec.receipt_date, rec.invoice_no, rec.status,
            po.po_no, s.company_name AS supplier_name, w.name AS warehouse_name,
            COALESCE(agg.qty_good, 0) AS qty_good,
            COALESCE(agg.qty_bad, 0) AS qty_bad,
            COALESCE(agg.good_value, 0) AS good_value
     FROM purchase_receipts rec
     JOIN purchase_orders po ON po.id = rec.purchase_order_id
     JOIN suppliers s ON s.id = rec.supplier_id
     JOIN warehouses w ON w.id = rec.warehouse_id
     LEFT JOIN (
         SELECT purchase_receipt_id,
                SUM(CASE WHEN item_condition = 'baik' THEN quantity_received ELSE 0 END) AS qty_good,
                SUM(CASE WHEN item_condition <> 'baik' THEN quantity_received ELSE 0 END) AS qty_bad,
                SUM(CASE WHEN item_condition = 'baik' THEN quantity_received * unit_price ELSE 0 END) AS good_value
         FROM purchase_receipt_details
         GROUP BY purchase_receipt_id
     ) agg ON agg.purchase_receipt_id = rec.id
     WHERE {$recWhereSql}
     ORDER BY rec.receipt_date DESC, rec.id DESC"
);
$stmtRecList->execute($recParams);
$recRows = $stmtRecList->fetchAll();

// 4) Riwayat Retur
$stmtRetList = $pdo->prepare(
    "SELECT rt.id, rt.return_no, rt.return_date, rt.reason, rt.resolution, rt.total_amount, rt.status,
            pr.receipt_no, po.po_no, s.company_name AS supplier_name
     FROM purchase_returns rt
     JOIN purchase_receipts pr ON pr.id = rt.purchase_receipt_id
     LEFT JOIN purchase_orders po ON po.id = rt.purchase_order_id
     JOIN suppliers s ON s.id = rt.supplier_id
     WHERE {$retWhereSql}
     ORDER BY rt.return_date DESC, rt.id DESC"
);
$stmtRetList->execute($retParams);
$retRows = $stmtRetList->fetchAll();

$statusBadge = static function (string $status): string {
    $map = [
        'draft'               => ['text-bg-secondary', 'Draft'],
        'menunggu'            => ['text-bg-warning', 'Menunggu'],
        'disetujui'           => ['text-bg-info', 'Disetujui'],
        'ditolak'             => ['text-bg-danger', 'Ditolak'],
        'diproses_po'         => ['text-bg-primary', 'Diproses PO'],
        'dikirim'             => ['text-bg-primary', 'Dikirim'],
        'diterima_sebagian'   => ['text-bg-primary', 'Diterima Sebagian'],
        'diterima'            => ['text-bg-success', 'Diterima'],
        'dikirim_ke_supplier' => ['text-bg-primary', 'Dikirim ke Pemasok'],
        'selesai'             => ['text-bg-success', 'Selesai'],
        'dibatalkan'          => ['text-bg-secondary', 'Dibatalkan'],
    ];
    [$cls, $label] = $map[$status] ?? ['text-bg-secondary', ucfirst(str_replace('_', ' ', $status))];
    return '<span class="badge ' . $cls . '">' . e($label) . '</span>';
};

$resolutionLabels = [
    'tukar_barang'   => 'Tukar Barang',
    'potong_tagihan' => 'Potong Tagihan',
    'refund'         => 'Refund',
];

$stats = [
    [
        'label' => 'Total Pengajuan PR',
        'icon'  => 'bi-clipboard-check',
        'value' => number_format((int) $prSummary['total_count'], 0, ',', '.'),
        'note'  => 'Estimasi ' . format_rupiah($prSummary['est_value']),
        'tone'  => null,
    ],
    [
        'label' => 'Total Nilai PO (Pembelian)',
        'icon'  => 'bi-receipt',
        'value' => format_rupiah($poSummary['valid_value']),
        'note'  => number_format((int) $poSummary['valid_count'], 0, ',', '.') . ' PO aktif/selesai',
        'tone'  => null,
    ],
    [
        'label' => 'Total Nilai Penerimaan',
        'icon'  => 'bi-box-arrow-in-down',
        'value' => format_rupiah($recSummary['valid_value']),
        'note'  => number_format((int) $recSummary['valid_count'], 0, ',', '.') . ' transaksi diterima',
        'tone'  => null,
    ],
    [
        'label' => 'Total Nilai Retur',
        'icon'  => 'bi-arrow-return-left',
        'value' => format_rupiah($retSummary['valid_value']),
        'note'  => number_format((int) $retSummary['valid_count'], 0, ',', '.') . ' pengajuan retur valid',
        'tone'  => ((float) $retSummary['valid_value'] > 0) ? 'alert' : null,
    ],
];

$pageTitle = 'Laporan & Riwayat Pengadaan';
require __DIR__ . '/../../layouts/header.php';
?>
<style>
@media print {
    @page {
        size: A4 portrait;
        margin: 12mm;
    }
    body {
        background: #fff !important;
        font-size: 10.5px !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    .app-sidebar,
    .app-topbar,
    .app-footer,
    .sidebar-backdrop,
    .no-print,
    .alert {
        display: none !important;
    }
    .app-wrapper,
    .app-main,
    .app-content {
        display: block !important;
        margin: 0 !important;
        padding: 0 !important;
        width: 100% !important;
        min-height: 0 !important;
    }
    .card {
        border: 1px solid #d0d7de !important;
        box-shadow: none !important;
        break-inside: auto;
        margin-bottom: 12px !important;
    }
    .stat-card {
        border-top: 2px solid #0e8a7a !important;
    }
    .col-sm-6.col-xl-3 {
        flex: 0 0 25% !important;
        max-width: 25% !important;
    }
    .tab-content > .tab-pane {
        display: block !important;
        opacity: 1 !important;
        margin-bottom: 14px !important;
    }
    .table-responsive {
        overflow: visible !important;
    }
    .table {
        width: 100% !important;
        table-layout: auto !important;
        font-size: 10px !important;
        border-collapse: collapse !important;
    }
    .table > :not(caption) > * > * {
        padding: .3rem .4rem !important;
        white-space: normal !important;
        word-break: break-word;
    }
    .table .text-nowrap {
        white-space: nowrap !important;
    }
    .table thead {
        display: table-header-group;
    }
    .table tfoot {
        display: table-row-group;
    }
    .table tr {
        break-inside: avoid !important;
        page-break-inside: avoid !important;
    }
    .print-section-title {
        display: block !important;
        font-weight: 700;
        font-size: 12px;
        margin-bottom: 6px;
        padding-bottom: 3px;
        border-bottom: 1px solid #d0d7de;
    }
}
</style>

<!-- Kop Cetak Laporan (khusus mode print) -->
<div class="d-none d-print-block border-bottom pb-3 mb-3">
    <div class="d-flex justify-content-between align-items-start">
        <div>
            <h4 class="mb-0 text-uppercase"><?= e(HOSPITAL_NAME) ?></h4>
            <div class="small text-muted">Unit Pengadaan &amp; Logistik Inventaris Rumah Sakit</div>
        </div>
        <div class="text-end">
            <h5 class="mb-0 text-primary">LAPORAN &amp; RIWAYAT PENGADAAN</h5>
            <div class="small">Periode: <strong><?= e($periodLabel) ?></strong></div>
            <div class="small">Pemasok: <strong><?= e($selectedSupplierName) ?></strong></div>
        </div>
    </div>
</div>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 no-print">
    <div>
        <h4 class="mb-1">Laporan &amp; Riwayat Pengadaan</h4>
        <p class="text-muted mb-0">Rekapitulasi nilai pembelian per pemasok serta riwayat lengkap PR, PO, penerimaan, dan retur.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(url('modules/pengadaan/index.php')) ?>" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i>Ringkasan
        </a>
        <button type="button" class="btn btn-primary" onclick="window.print()">
            <i class="bi bi-printer me-1"></i>Cetak Laporan Pengadaan
        </button>
    </div>
</div>

<!-- Filter Periode & Pemasok -->
<div class="card mb-4 no-print">
    <div class="card-body">
        <form method="get" action="<?= e(url('modules/pengadaan/riwayat.php')) ?>" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label for="from" class="form-label">Dari Tanggal</label>
                <input type="date" id="from" name="from" class="form-control" value="<?= e($from) ?>">
            </div>
            <div class="col-md-3">
                <label for="to" class="form-label">Sampai Tanggal</label>
                <input type="date" id="to" name="to" class="form-control" value="<?= e($to) ?>">
            </div>
            <div class="col-md-4">
                <label for="supplier_id" class="form-label">Pemasok</label>
                <select id="supplier_id" name="supplier_id" class="form-select">
                    <option value="">Semua Pemasok</option>
                    <?php foreach ($suppliers as $sup): ?>
                        <option value="<?= (int) $sup['id'] ?>" <?= $supplierId === (int) $sup['id'] ? 'selected' : '' ?>>
                            <?= e($sup['supplier_code'] . ' - ' . $sup['company_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-outline-primary flex-grow-1">
                    <i class="bi bi-funnel me-1"></i>Terapkan
                </button>
                <?php if ($from !== '' || $to !== '' || $supplierId > 0): ?>
                    <a href="<?= e(url('modules/pengadaan/riwayat.php')) ?>" class="btn btn-light">Reset</a>
                <?php endif; ?>
            </div>
        </form>
        <div class="small text-muted mt-2">
            Menampilkan data untuk <strong><?= e($periodLabel) ?></strong> &middot; <strong><?= e($selectedSupplierName) ?></strong>.
        </div>
    </div>
</div>

<!-- Kartu Ringkasan -->
<div class="row g-3 mb-4">
    <?php foreach ($stats as $s): ?>
        <div class="col-sm-6 col-xl-3">
            <div class="card stat-card h-100" data-module="pengadaan" <?= $s['tone'] ? 'data-tone="' . e($s['tone']) . '"' : '' ?>>
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="stat-icon"><i class="bi <?= e($s['icon']) ?>"></i></div>
                    <div class="min-w-0">
                        <div class="stat-value fs-5"><?= e($s['value']) ?></div>
                        <div class="stat-label"><?= e($s['label']) ?></div>
                        <div class="stat-note"><?= e($s['note']) ?></div>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<!-- Rekap Pembelian per Pemasok -->
<div class="card mb-4">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <span><i class="bi bi-building me-2 text-primary no-print"></i>Rekap Pembelian per Pemasok</span>
        <span class="small text-muted">Menghitung PO &amp; Retur non-ditolak/non-batal</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Nama Pemasok</th>
                    <th class="text-center">Jumlah PO</th>
                    <th class="text-end">Total Nilai Pembelian (PO)</th>
                    <th class="text-center">Jumlah Retur</th>
                    <th class="text-end">Total Nilai Retur</th>
                    <th class="text-end">Pembelian Bersih</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$supplierRecaps): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">Tidak ada data pemasok.</td></tr>
            <?php endif; ?>
            <?php foreach ($supplierRecaps as $sr): ?>
                <tr>
                    <td class="text-nowrap"><code><?= e($sr['supplier_code']) ?></code></td>
                    <td class="fw-semibold"><?= e($sr['company_name']) ?></td>
                    <td class="text-center"><?= number_format((int) $sr['po_count'], 0, ',', '.') ?></td>
                    <td class="text-end text-nowrap"><?= e(format_rupiah($sr['po_total'])) ?></td>
                    <td class="text-center"><?= number_format((int) $sr['ret_count'], 0, ',', '.') ?></td>
                    <td class="text-end text-nowrap text-danger"><?= e(format_rupiah($sr['ret_total'])) ?></td>
                    <td class="text-end text-nowrap fw-bold text-primary"><?= e(format_rupiah($sr['net_total'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr class="table-light">
                    <th colspan="2" class="text-end">Total Keseluruhan</th>
                    <th class="text-center"><?= number_format($recapTotals['po_count'], 0, ',', '.') ?></th>
                    <th class="text-end text-nowrap"><?= e(format_rupiah($recapTotals['po_total'])) ?></th>
                    <th class="text-center"><?= number_format($recapTotals['ret_count'], 0, ',', '.') ?></th>
                    <th class="text-end text-nowrap text-danger"><?= e(format_rupiah($recapTotals['ret_total'])) ?></th>
                    <th class="text-end text-nowrap text-primary"><?= e(format_rupiah($recapTotals['net_total'])) ?></th>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<!-- Tab Riwayat Transaksi Lengkap -->
<div class="card">
    <div class="card-header no-print">
        <ul class="nav nav-tabs card-header-tabs" id="historyTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="tab-pr-btn" data-bs-toggle="tab" data-bs-target="#tab-pr" type="button" role="tab">
                    Purchase Request <span class="badge text-bg-light ms-1"><?= count($prRows) ?></span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="tab-po-btn" data-bs-toggle="tab" data-bs-target="#tab-po" type="button" role="tab">
                    Purchase Order <span class="badge text-bg-light ms-1"><?= count($poRows) ?></span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="tab-rec-btn" data-bs-toggle="tab" data-bs-target="#tab-rec" type="button" role="tab">
                    Penerimaan Barang <span class="badge text-bg-light ms-1"><?= count($recRows) ?></span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="tab-ret-btn" data-bs-toggle="tab" data-bs-target="#tab-ret" type="button" role="tab">
                    Retur Pembelian <span class="badge text-bg-light ms-1"><?= count($retRows) ?></span>
                </button>
            </li>
        </ul>
    </div>

    <div class="card-body p-0 p-print-0">
        <div class="tab-content">
            <!-- 1. Riwayat PR -->
            <div class="tab-pane fade show active" id="tab-pr" role="tabpanel" aria-labelledby="tab-pr-btn">
                <div class="d-none print-section-title pt-2 px-2">1. Riwayat Purchase Request (PR)</div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>No. PR</th>
                                <th>Tanggal</th>
                                <th>Unit Pemohon</th>
                                <th>Alasan Pengadaan</th>
                                <th class="text-end">Estimasi Total</th>
                                <th>Pengaju</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (!$prRows): ?>
                            <tr><td colspan="7" class="text-center text-muted py-4">Tidak ada riwayat Purchase Request pada filter ini.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($prRows as $r): ?>
                            <tr>
                                <td class="text-nowrap"><code><?= e($r['pr_no']) ?></code></td>
                                <td class="text-nowrap"><?= e(format_tanggal($r['pr_date'])) ?></td>
                                <td><?= e($r['unit_name']) ?></td>
                                <td><?= e($r['notes'] ?: '-') ?></td>
                                <td class="text-end text-nowrap"><?= e(format_rupiah($r['est_total'])) ?></td>
                                <td class="text-nowrap"><?= e($r['creator_name']) ?></td>
                                <td class="text-nowrap"><?= $statusBadge($r['status']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 2. Riwayat PO -->
            <div class="tab-pane fade" id="tab-po" role="tabpanel" aria-labelledby="tab-po-btn">
                <div class="d-none print-section-title pt-2 px-2">2. Riwayat Purchase Order (PO)</div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>No. PO</th>
                                <th>Tanggal</th>
                                <th>Ref. PR</th>
                                <th>Pemasok</th>
                                <th>Gudang Tujuan</th>
                                <th class="text-end">Total Nilai</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (!$poRows): ?>
                            <tr><td colspan="7" class="text-center text-muted py-4">Tidak ada riwayat Purchase Order pada filter ini.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($poRows as $r): ?>
                            <tr>
                                <td class="text-nowrap"><code><?= e($r['po_no']) ?></code></td>
                                <td class="text-nowrap"><?= e(format_tanggal($r['po_date'])) ?></td>
                                <td class="text-nowrap"><?= e($r['pr_no'] ?: 'PO Langsung') ?></td>
                                <td><?= e($r['supplier_name']) ?></td>
                                <td><?= e($r['warehouse_name']) ?></td>
                                <td class="text-end text-nowrap fw-semibold"><?= e(format_rupiah($r['total_amount'])) ?></td>
                                <td class="text-nowrap"><?= $statusBadge($r['status']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 3. Riwayat Penerimaan Barang -->
            <div class="tab-pane fade" id="tab-rec" role="tabpanel" aria-labelledby="tab-rec-btn">
                <div class="d-none print-section-title pt-2 px-2">3. Riwayat Penerimaan Pembelian</div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>No. Penerimaan</th>
                                <th>Tanggal</th>
                                <th>PO Terkait</th>
                                <th>No. Faktur</th>
                                <th>Pemasok</th>
                                <th>Gudang</th>
                                <th class="text-center">Baik / Rusak</th>
                                <th class="text-end">Nilai Diterima (Baik)</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (!$recRows): ?>
                            <tr><td colspan="9" class="text-center text-muted py-4">Tidak ada riwayat penerimaan barang pada filter ini.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($recRows as $r): ?>
                            <tr>
                                <td class="text-nowrap"><code><?= e($r['receipt_no']) ?></code></td>
                                <td class="text-nowrap"><?= e(format_tanggal($r['receipt_date'], true)) ?></td>
                                <td class="text-nowrap"><code><?= e($r['po_no']) ?></code></td>
                                <td class="text-nowrap"><?= e($r['invoice_no'] ?: '-') ?></td>
                                <td><?= e($r['supplier_name']) ?></td>
                                <td><?= e($r['warehouse_name']) ?></td>
                                <td class="text-center text-nowrap"><?= (int) $r['qty_good'] ?> / <?= (int) $r['qty_bad'] ?></td>
                                <td class="text-end text-nowrap fw-semibold"><?= e(format_rupiah($r['good_value'])) ?></td>
                                <td class="text-nowrap"><?= $statusBadge($r['status']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 4. Riwayat Retur Pembelian -->
            <div class="tab-pane fade" id="tab-ret" role="tabpanel" aria-labelledby="tab-ret-btn">
                <div class="d-none print-section-title pt-2 px-2">4. Riwayat Retur Pembelian</div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>No. Retur</th>
                                <th>Tanggal</th>
                                <th>Ref. Penerimaan / PO</th>
                                <th>Pemasok</th>
                                <th>Alasan Retur</th>
                                <th>Penyelesaian</th>
                                <th class="text-end">Nilai Retur</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (!$retRows): ?>
                            <tr><td colspan="8" class="text-center text-muted py-4">Tidak ada riwayat retur pembelian pada filter ini.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($retRows as $r): ?>
                            <tr>
                                <td class="text-nowrap"><code><?= e($r['return_no']) ?></code></td>
                                <td class="text-nowrap"><?= e(format_tanggal($r['return_date'])) ?></td>
                                <td class="text-nowrap">
                                    <code><?= e($r['receipt_no']) ?></code>
                                    <?php if (!empty($r['po_no'])): ?>
                                        <span class="small text-muted">(<?= e($r['po_no']) ?>)</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($r['supplier_name']) ?></td>
                                <td><?= e($r['reason']) ?></td>
                                <td class="text-nowrap"><?= e($resolutionLabels[$r['resolution']] ?? ucfirst($r['resolution'])) ?></td>
                                <td class="text-end text-nowrap fw-semibold"><?= e(format_rupiah($r['total_amount'])) ?></td>
                                <td class="text-nowrap"><?= $statusBadge($r['status']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Kolom Tanda Tangan Cetak -->
<div class="d-none d-print-flex row text-center mt-4 pt-2 small">
    <div class="col-6">
        <div>Dicetak oleh,</div>
        <div class="text-muted"><?= e($me['role_name']) ?></div>
        <div style="height:56px;"></div>
        <div class="fw-semibold">( <?= e($me['name']) ?> )</div>
        <div class="text-muted">Dicetak pada <?= e(format_tanggal(date('Y-m-d H:i:s'), true)) ?></div>
    </div>
    <div class="col-6">
        <div>Mengetahui,</div>
        <div class="text-muted">Manajemen <?= e(HOSPITAL_NAME) ?></div>
        <div style="height:56px;"></div>
        <div class="fw-semibold">( .............................. )</div>
    </div>
</div>

<?php require __DIR__ . '/../../layouts/footer.php'; ?>
