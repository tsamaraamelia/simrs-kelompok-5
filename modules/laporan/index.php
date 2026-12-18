<?php
/**
 * MODUL  : Laporan Inventaris & Ekspor (Cetak PDF & Ekspor Excel)
 * PEMILIK: Anggota 5
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_MANAJEMEN, ROLE_PETUGAS_GUDANG, ROLE_PETUGAS_PENGADAAN, ROLE_PETUGAS_IPSRS]);
require_once __DIR__ . '/../aset/_helpers.php';

$tableExists = static function (string $table) use ($pdo): bool {
    $safe = str_replace(['\\', "'", '%', '_'], ['\\\\', "\\'", '\\%', '\\_'], $table);
    $stmt = $pdo->query("SHOW TABLES LIKE '{$safe}'");
    return (bool) $stmt->fetchColumn();
};

$getColumns = static function (string $table) use ($pdo, $tableExists): array {
    if (!$tableExists($table)) {
        return [];
    }
    return $pdo->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_COLUMN);
};

$pickCol = static function (array $cols, array $candidates): ?string {
    foreach ($candidates as $c) {
        if (in_array($c, $cols, true)) {
            return $c;
        }
    }
    return null;
};

// Deteksi kolom nama unit pada hospital_units (Anggota 2)
$unitCols    = $getColumns('hospital_units');
$unitNameCol = $pickCol($unitCols, ['name', 'unit_name', 'nama_unit', 'title', 'label']);
$unitCodeCol = $pickCol($unitCols, ['unit_code', 'code', 'kode_unit']);
$units       = [];
$unitMap     = [];
if ($unitCols) {
    $sel = 'id'
        . ($unitCodeCol ? ", `{$unitCodeCol}` AS unit_code" : ", '' AS unit_code")
        . ($unitNameCol ? ", `{$unitNameCol}` AS name" : ', id AS name');
    $order = $unitNameCol ? "`{$unitNameCol}` ASC" : 'id ASC';
    $units = $pdo->query("SELECT {$sel} FROM hospital_units ORDER BY {$order}")->fetchAll();
    foreach ($units as $u) {
        $unitMap[(int) $u['id']] = ($u['name'] ?? ('Unit #' . $u['id']))
            . (!empty($u['unit_code']) ? ' (' . $u['unit_code'] . ')' : '');
    }
}

// Kategori aset
$assetCategories = $tableExists('asset_categories')
    ? $pdo->query('SELECT id, code, name FROM asset_categories ORDER BY name ASC')->fetchAll()
    : [];

$reportTypes = [
    'aset_tetap'     => '1. Laporan Aset Tetap',
    'kondisi_aset'   => '2. Laporan Kondisi Aset',
    'mutasi_aset'    => '3. Laporan Mutasi Aset',
    'pemeliharaan'   => '4. Laporan Pemeliharaan Aset',
    'kalibrasi'      => '5. Laporan Kalibrasi Alat Kesehatan',
    'stok_gudang'    => '6. Laporan Stok Seluruh Gudang',
    'barang_masuk'   => '7. Laporan Barang Masuk',
    'barang_keluar'  => '8. Laporan Barang Keluar',
    'stok_opname'    => '9. Laporan Stok Opname',
    'pembelian'      => '10. Laporan Pembelian',
];

$jenis = (string) ($_GET['jenis'] ?? 'aset_tetap');
if (!isset($reportTypes[$jenis])) {
    $jenis = 'aset_tetap';
}
$dateFrom   = trim((string) ($_GET['date_from'] ?? ''));
$dateTo     = trim((string) ($_GET['date_to'] ?? ''));
$unitId     = (int) ($_GET['unit_id'] ?? 0);
$categoryId = (int) ($_GET['category_id'] ?? 0);
$exportMode = (string) ($_GET['export'] ?? '');

$columns   = [];
$rows      = [];
$noticeMsg = null;
$kpiCards  = [];

if ($jenis === 'aset_tetap' || $jenis === 'kondisi_aset') {
    $columns = ['Kode Aset', 'Nama Aset', 'Kategori', 'Merek / Tipe', 'No. Seri', 'Tahun', 'Unit / Lokasi', 'Penanggung Jawab', 'Kondisi', 'Status', 'Harga Perolehan'];
    $where   = [];
    $params  = [];

    if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
        $where[]  = 'COALESCE(a.acquisition_date, DATE(a.created_at)) >= ?';
        $params[] = $dateFrom;
    }
    if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
        $where[]  = 'COALESCE(a.acquisition_date, DATE(a.created_at)) <= ?';
        $params[] = $dateTo;
    }
    if ($unitId > 0) {
        $where[]  = 'a.unit_id = ?';
        $params[] = $unitId;
    }
    if ($categoryId > 0) {
        $where[]  = 'a.category_id = ?';
        $params[] = $categoryId;
    }

    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
    $orderSql = $jenis === 'kondisi_aset'
        ? 'ORDER BY FIELD(a.condition_status, "Rusak Berat", "Rusak Ringan", "Baik"), a.asset_code ASC'
        : 'ORDER BY a.asset_code ASC';

    $stmt = $pdo->prepare(
        "SELECT a.*, c.name AS category_name
         FROM assets a
         LEFT JOIN asset_categories c ON c.id = a.category_id
         {$whereSql}
         {$orderSql}"
    );
    $stmt->execute($params);
    foreach ($stmt->fetchAll() as $r) {
        $rows[] = [
            $r['asset_code'],
            $r['name'],
            $r['category_name'] ?? '-',
            trim(($r['brand'] ?? '') . ' ' . ($r['model_type'] ?? '')) ?: '-',
            $r['serial_number'] ?: '-',
            $r['purchase_year'] ?: '-',
            $unitMap[(int) $r['unit_id']] ?? ('Unit #' . $r['unit_id']),
            $r['person_in_charge'] ?: '-',
            $r['condition_status'],
            $r['usage_status'],
            aset_rupiah($r['acquisition_price']),
        ];
    }
    $kpiCards = [
        ['label' => 'Jumlah baris', 'value' => number_format(count($rows), 0, ',', '.')],
        ['label' => 'Unit/Ruangan', 'value' => $unitId > 0 ? ($unitMap[$unitId] ?? 'Unit #' . $unitId) : 'Semua unit'],
        ['label' => 'Kategori aset', 'value' => $categoryId > 0 ? 'Filter aktif' : 'Semua kategori'],
    ];
} elseif ($jenis === 'mutasi_aset') {
    $columns = ['No. Mutasi', 'Tanggal', 'Kode Aset', 'Nama Aset', 'Lokasi Asal', 'Lokasi Tujuan', 'PJ Lama', 'PJ Baru', 'Alasan'];
    $where   = [];
    $params  = [];

    if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
        $where[]  = 't.transfer_date >= ?';
        $params[] = $dateFrom;
    }
    if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
        $where[]  = 't.transfer_date <= ?';
        $params[] = $dateTo;
    }
    if ($unitId > 0) {
        $where[]  = '(t.from_unit_id = ? OR t.to_unit_id = ?)';
        $params[] = $unitId;
        $params[] = $unitId;
    }
    if ($categoryId > 0) {
        $where[]  = 'a.category_id = ?';
        $params[] = $categoryId;
    }

    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
    $stmt = $pdo->prepare(
        "SELECT t.*, a.asset_code, a.name AS asset_name
         FROM asset_transfers t
         JOIN assets a ON a.id = t.asset_id
         {$whereSql}
         ORDER BY t.transfer_date DESC, t.id DESC"
    );
    $stmt->execute($params);
    foreach ($stmt->fetchAll() as $r) {
        $rows[] = [
            $r['transfer_no'],
            aset_tgl($r['transfer_date']),
            $r['asset_code'],
            $r['asset_name'],
            $unitMap[(int) $r['from_unit_id']] ?? ('Unit #' . $r['from_unit_id']),
            $unitMap[(int) $r['to_unit_id']] ?? ('Unit #' . $r['to_unit_id']),
            $r['previous_pic'] ?: '-',
            $r['new_pic'] ?: '-',
            $r['reason'] ?: '-',
        ];
    }
} elseif ($jenis === 'pemeliharaan') {
    $columns = ['No. Pemeliharaan', 'Jadwal', 'Pelaksanaan', 'Kode & Nama Aset', 'Jenis', 'Teknisi', 'Status', 'Hasil Pemeriksaan', 'Biaya'];
    $where   = [];
    $params  = [];

    if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
        $where[]  = 'COALESCE(m.maintenance_date, m.scheduled_date) >= ?';
        $params[] = $dateFrom;
    }
    if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
        $where[]  = 'COALESCE(m.maintenance_date, m.scheduled_date) <= ?';
        $params[] = $dateTo;
    }
    if ($unitId > 0) {
        $where[]  = 'a.unit_id = ?';
        $params[] = $unitId;
    }
    if ($categoryId > 0) {
        $where[]  = 'a.category_id = ?';
        $params[] = $categoryId;
    }

    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
    $stmt = $pdo->prepare(
        "SELECT m.*, a.asset_code, a.name AS asset_name
         FROM maintenance_records m
         JOIN assets a ON a.id = m.asset_id
         {$whereSql}
         ORDER BY COALESCE(m.maintenance_date, m.scheduled_date, DATE(m.created_at)) DESC, m.id DESC"
    );
    $stmt->execute($params);
    foreach ($stmt->fetchAll() as $r) {
        $rows[] = [
            $r['maintenance_no'],
            aset_tgl($r['scheduled_date']),
            aset_tgl($r['maintenance_date']),
            $r['asset_code'] . ' - ' . $r['asset_name'],
            $r['maintenance_type'],
            $r['technician_name'] ?: '-',
            $r['status'],
            $r['inspection_result'] ?: '-',
            aset_rupiah($r['cost']),
        ];
    }
} elseif ($jenis === 'kalibrasi') {
    $columns = ['No. Kalibrasi', 'Kalibrasi Terakhir', 'Jadwal Berikutnya', 'Kode & Nama Alat', 'Penyedia Kalibrasi', 'No. Sertifikat', 'Hasil', 'Status'];
    $where   = [];
    $params  = [];

    if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
        $where[]  = 'k.last_calibration_date >= ?';
        $params[] = $dateFrom;
    }
    if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
        $where[]  = 'k.next_calibration_date <= ?';
        $params[] = $dateTo;
    }
    if ($unitId > 0) {
        $where[]  = 'a.unit_id = ?';
        $params[] = $unitId;
    }
    if ($categoryId > 0) {
        $where[]  = 'a.category_id = ?';
        $params[] = $categoryId;
    }

    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
    $stmt = $pdo->prepare(
        "SELECT k.*, a.asset_code, a.name AS asset_name
         FROM calibration_records k
         JOIN assets a ON a.id = k.asset_id
         {$whereSql}
         ORDER BY k.next_calibration_date ASC, k.id DESC"
    );
    $stmt->execute($params);
    foreach ($stmt->fetchAll() as $r) {
        $rows[] = [
            $r['calibration_no'],
            aset_tgl($r['last_calibration_date']),
            aset_tgl($r['next_calibration_date']),
            $r['asset_code'] . ' - ' . $r['asset_name'],
            $r['provider_name'],
            $r['certificate_no'] ?: '-',
            $r['calibration_result'],
            $r['status'],
        ];
    }
} elseif ($jenis === 'stok_gudang') {
    $columns = ['Kode Barang', 'Nama Barang', 'Kategori', 'Gudang', 'Lokasi Rak', 'Satuan', 'Jumlah Stok'];
    if ($tableExists('stock') && $tableExists('items') && $tableExists('warehouses')) {
        $where = ['w.is_active = 1'];
        $params = [];
        if ($categoryId > 0) {
            $where[] = 'i.category_id = ?';
            $params[] = $categoryId;
        }
        $whereSql = 'WHERE ' . implode(' AND ', $where);
        $stmt = $pdo->prepare(
            "SELECT s.quantity, s.storage_location,
                    i.item_code, i.name AS item_name,
                    cat.name AS category_name,
                    w.warehouse_code, w.name AS warehouse_name,
                    uom.name AS unit_name
             FROM stock s
             JOIN items i ON i.id = s.item_id
             JOIN warehouses w ON w.id = s.warehouse_id
             JOIN categories cat ON cat.id = i.category_id
             JOIN units_of_measure uom ON uom.id = i.unit_id
             {$whereSql}
             ORDER BY w.warehouse_code ASC, i.item_code ASC"
        );
        $stmt->execute($params);
        foreach ($stmt->fetchAll() as $r) {
            $rows[] = [
                $r['item_code'],
                $r['item_name'],
                $r['category_name'],
                $r['warehouse_code'] . ' - ' . $r['warehouse_name'],
                $r['storage_location'] ?: '-',
                $r['unit_name'],
                number_format((int) $r['quantity'], 0, ',', '.'),
            ];
        }
    } else {
        $noticeMsg = 'Tabel stok gudang, barang, atau gudang dari modul Anggota 2 belum tersedia di database.';
    }
} elseif ($jenis === 'barang_masuk' || $jenis === 'barang_keluar') {
    $isMasuk = $jenis === 'barang_masuk';
    $columns = [
        'No. Transaksi', 'Tanggal', 'Kode & Nama Barang', 'Gudang',
        $isMasuk ? 'Masuk' : 'Keluar', 'Saldo Gudang', 'Satuan', 'Nilai', 'Keterangan'
    ];
    if ($tableExists('stock_transactions')) {
        $where = ['t.transaction_type = ?'];
        $params = [$isMasuk ? 'barang_masuk' : 'barang_keluar'];
        if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $where[] = 'DATE(t.transaction_date) >= ?';
            $params[] = $dateFrom;
        }
        if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $where[] = 'DATE(t.transaction_date) <= ?';
            $params[] = $dateTo;
        }
        if (!$isMasuk && $unitId > 0) {
            $where[] = 't.hospital_unit_id = ?';
            $params[] = $unitId;
        }
        $stmt = $pdo->prepare(
            "SELECT t.*, i.item_code, i.name AS item_name,
                    uom.name AS unit_name, w.warehouse_code, w.name AS warehouse_name
             FROM stock_transactions t
             JOIN items i ON i.id = t.item_id
             JOIN warehouses w ON w.id = t.warehouse_id
             JOIN units_of_measure uom ON uom.id = i.unit_id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY t.transaction_date DESC, t.id DESC"
        );
        $stmt->execute($params);
        foreach ($stmt->fetchAll() as $r) {
            $rows[] = [
                $r['transaction_no'],
                aset_tgl(substr((string) $r['transaction_date'], 0, 10)),
                $r['item_code'] . ' - ' . $r['item_name'],
                $r['warehouse_code'] . ' - ' . $r['warehouse_name'],
                number_format((int) $r['quantity'], 0, ',', '.') . ' ' . $r['unit_name'],
                number_format((int) $r['balance_after'], 0, ',', '.') . ' ' . $r['unit_name'],
                $r['unit_name'],
                aset_rupiah(((float) $r['unit_price']) * (int) $r['quantity']),
                $r['notes'] ?: '-',
            ];
        }
    } else {
        $noticeMsg = 'Tabel transaksi stock_transactions dari modul Anggota 3 belum tersedia di database.';
    }
} elseif ($jenis === 'stok_opname') {
    $columns = ['No. Opname', 'Tanggal', 'Gudang', 'Status', 'Jumlah Barang', 'Barang Selisih', 'Total Selisih', 'Petugas'];
    if ($tableExists('stock_opname') && $tableExists('stock_opname_details')) {
        $where = [];
        $params = [];
        if ($dateFrom !== '') {
            $where[] = 'o.opname_date >= ?';
            $params[] = $dateFrom;
        }
        if ($dateTo !== '') {
            $where[] = 'o.opname_date <= ?';
            $params[] = $dateTo;
        }
        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
        $stmt = $pdo->prepare(
            "SELECT o.*, w.warehouse_code, w.name AS warehouse_name, u.name AS creator,
                    COUNT(d.id) AS item_count,
                    SUM(d.difference <> 0) AS diff_count,
                    COALESCE(SUM(d.difference), 0) AS total_difference
             FROM stock_opname o
             JOIN warehouses w ON w.id = o.warehouse_id
             JOIN users u ON u.id = o.created_by
             LEFT JOIN stock_opname_details d ON d.opname_id = o.id
             {$whereSql}
             GROUP BY o.id
             ORDER BY o.opname_date DESC, o.id DESC"
        );
        $stmt->execute($params);
        foreach ($stmt->fetchAll() as $r) {
            $rows[] = [
                $r['opname_no'],
                aset_tgl($r['opname_date']),
                $r['warehouse_code'] . ' - ' . $r['warehouse_name'],
                ucfirst($r['status']),
                number_format((int) $r['item_count'], 0, ',', '.'),
                number_format((int) $r['diff_count'], 0, ',', '.'),
                ($r['total_difference'] > 0 ? '+' : '') . number_format((int) $r['total_difference'], 0, ',', '.'),
                $r['creator'],
            ];
        }
    } else {
        $noticeMsg = 'Tabel stok_opname dan stock_opname_details dari modul Anggota 3 belum tersedia di database.';
    }
} elseif ($jenis === 'pembelian') {
    $columns = ['Informasi'];
    $noticeMsg = 'Tabel transaksi pembelian dari modul Anggota 4 belum tersedia di database.';
}

$kpiCards = array_values(array_filter($kpiCards));
if (!$kpiCards) {
    $kpiCards = [
        ['label' => 'Jumlah baris', 'value' => number_format(count($rows), 0, ',', '.')],
        ['label' => 'Periode', 'value' => ($dateFrom !== '' ? aset_tgl($dateFrom) : 'Semua') . ' s.d. ' . ($dateTo !== '' ? aset_tgl($dateTo) : 'Sekarang')],
        ['label' => 'Unit/Ruangan', 'value' => $unitId > 0 ? ($unitMap[$unitId] ?? 'Unit #' . $unitId) : 'Semua unit'],
    ];
}

if ($exportMode === 'pdf') {
    $periodText = 'Semua periode';
    if ($dateFrom !== '' || $dateTo !== '') {
        $periodText = ($dateFrom !== '' ? aset_tgl($dateFrom) : 'Awal') . ' s.d. ' . ($dateTo !== '' ? aset_tgl($dateTo) : 'Sekarang');
    }
    $unitText = $unitId > 0 ? ($unitMap[$unitId] ?? ('Unit #' . $unitId)) : 'Semua unit';
    $categoryText = 'Semua kategori';
    if ($categoryId > 0) {
        $categoryText = 'Kategori #' . $categoryId;
        foreach ($assetCategories as $assetCategory) {
            if ((int) $assetCategory['id'] === $categoryId) {
                $categoryText = $assetCategory['name'];
                break;
            }
        }
    }
    $printedAt = date('d/m/Y H:i');

    header('Content-Type: text/html; charset=utf-8');
    ?>
    <!doctype html>
    <html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?= e($reportTypes[$jenis]) ?> - <?= e(HOSPITAL_NAME) ?></title>
        <style>
            @page {
                size: A4 landscape;
                margin: 10mm 9mm 14mm 9mm;
            }
            * { box-sizing: border-box; }
            html, body {
                margin: 0;
                padding: 0;
                color: #1f2937;
                background: #fff;
                font-family: Arial, Helvetica, sans-serif;
                font-size: 9pt;
            }
            .report-header {
                border-bottom: 2px solid #263238;
                padding-bottom: 7px;
                margin-bottom: 8px;
            }
            .hospital-name {
                margin: 0;
                font-size: 15pt;
                line-height: 1.15;
                font-weight: 700;
                letter-spacing: .2px;
            }
            .app-name {
                margin-top: 2px;
                font-size: 8.5pt;
                color: #4b5563;
            }
            .report-title {
                margin: 8px 0 3px;
                text-align: center;
                font-size: 14pt;
                font-weight: 700;
            }
            .filter-summary {
                display: table;
                width: 100%;
                border-collapse: collapse;
                margin-bottom: 7px;
                font-size: 8.5pt;
            }
            .filter-summary div {
                display: table-cell;
                width: 25%;
                border: 1px solid #d1d5db;
                padding: 5px 7px;
                vertical-align: top;
            }
            .filter-summary strong {
                display: block;
                margin-bottom: 2px;
                color: #374151;
            }
            .kpi-grid {
                display: table;
                width: 100%;
                table-layout: fixed;
                border-collapse: separate;
                border-spacing: 5px 0;
                margin: 0 -5px 8px;
            }
            .kpi-card {
                display: table-cell;
                width: 25%;
                border: 1px solid #d1d5db;
                padding: 5px 7px;
                background: #fff;
            }
            .kpi-card .label {
                display: block;
                color: #6b7280;
                font-size: 8pt;
            }
            .kpi-card .value {
                display: block;
                margin-top: 2px;
                font-size: 11pt;
                font-weight: 700;
            }
            .report-table {
                width: 100%;
                border-collapse: collapse;
                table-layout: fixed;
            }
            .report-table th,
            .report-table td {
                border: 0.5px solid #bfc6cc;
                padding: 4px 5px;
                vertical-align: top;
                overflow-wrap: anywhere;
                word-break: normal;
                line-height: 1.25;
            }
            .report-table th {
                display: table-cell;
                background: #edf1f5;
                color: #263238;
                font-weight: 700;
                text-align: center;
            }
            .report-table thead { display: table-header-group; }
            .report-table tbody tr,
            .report-table tr { break-inside: avoid; page-break-inside: avoid; }
            .report-table td.num,
            .report-table th.num { text-align: right; white-space: nowrap; }
            .report-table td.center,
            .report-table th.center { text-align: center; }
            .number-column { text-align: right; }
            .empty-row td {
                height: 38px;
                text-align: center;
                vertical-align: middle;
                color: #6b7280;
            }
            .signatures {
                display: table;
                width: 100%;
                margin-top: 12mm;
                break-inside: avoid;
                page-break-inside: avoid;
            }
            .signature-cell {
                display: table-cell;
                width: 50%;
                text-align: center;
                padding: 0 18mm;
            }
            .signature-space {
                height: 18mm;
                margin-top: 4mm;
                border-bottom: 1px solid #6b7280;
            }
            .footer-page {
                position: fixed;
                left: 0;
                right: 0;
                bottom: -11mm;
                height: 8mm;
                border-top: 0.5px solid #bfc6cc;
                padding-top: 2mm;
                color: #6b7280;
                font-size: 8pt;
            }
            .footer-left { float: left; }
            .footer-right { float: right; }
            .page-number::after {
                content: counter(page);
            }
            @media screen {
                body { padding: 12mm 10mm 16mm; }
                .print-actions {
                    position: fixed;
                    top: 8px;
                    right: 8px;
                    z-index: 20;
                    padding: 6px;
                    background: #fff;
                    border: 1px solid #d1d5db;
                }
                .print-actions button,
                .print-actions a {
                    border: 1px solid #1f2937;
                    background: #fff;
                    color: #1f2937;
                    padding: 5px 9px;
                    margin-left: 4px;
                    text-decoration: none;
                    font-size: 9pt;
                }
            }
            @media print {
                .print-actions { display: none !important; }
            }
        </style>
    </head>
    <body>
        <div class="print-actions">
            <button type="button" onclick="window.print()">Cetak / Simpan PDF</button>
            <a href="javascript:window.close()">Tutup</a>
        </div>

        <div class="report-header">
            <div class="hospital-name">SIMRS Inventaris — <?= e(HOSPITAL_NAME) ?></div>
            <div class="app-name">Dokumen audit dan laporan inventaris rumah sakit</div>
        </div>

        <h1 class="report-title"><?= e($reportTypes[$jenis]) ?></h1>

        <div class="filter-summary">
            <div><strong>Periode</strong><?= e($periodText) ?></div>
            <div><strong>Unit/Ruangan</strong><?= e($unitText) ?></div>
            <div><strong>Kategori</strong><?= e($categoryText) ?></div>
            <div><strong>Tanggal Cetak</strong><?= e($printedAt) ?></div>
        </div>

        <?php if ($kpiCards): ?>
        <div class="kpi-grid">
            <?php foreach ($kpiCards as $kpi): ?>
                <div class="kpi-card">
                    <span class="label"><?= e($kpi['label']) ?></span>
                    <span class="value"><?= e($kpi['value']) ?></span>
                </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if ($noticeMsg): ?>
            <div style="border:1px solid #d1d5db;padding:8px;margin:8px 0;">
                <?= e($noticeMsg) ?>
            </div>
        <?php endif; ?>

        <table class="report-table">
            <thead>
                <tr>
                    <th class="center" style="width:32px;">No</th>
                    <?php foreach ($columns as $col): ?>
                        <th><?= e($col) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (!$rows): ?>
                    <tr class="empty-row"><td colspan="<?= count($columns) + 1 ?>">Tidak ada data aktual yang sesuai dengan filter laporan.</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $index => $row): ?>
                        <tr>
                            <td class="center"><?= $index + 1 ?></td>
                            <?php foreach ($row as $columnIndex => $value): ?>
                                <?php
                                $numeric = preg_match('/^(Rp\s|[-+]?\d[\d\.,]*(\s[A-Za-z\.]+)?$)/', (string) $value) === 1
                                    || preg_match('/^(Aman|Menipis|Habis|Aktif|Kedaluwarsa|Akan Jatuh Tempo)$/', (string) $value) === 1;
                                ?>
                                <td<?= $numeric ? ' class="num"' : '' ?>><?= e((string) $value) ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <div class="signatures">
            <div class="signature-cell">
                <strong>Petugas/Admin</strong>
                <div class="signature-space"></div>
                Nama &amp; tanda tangan
            </div>
            <div class="signature-cell">
                <strong>Kepala Unit / Aset</strong>
                <div class="signature-space"></div>
                Nama &amp; tanda tangan
            </div>
        </div>

        <div class="footer-page">
            <span class="footer-left"><?= e(HOSPITAL_NAME) ?> · <?= e(APP_NAME) ?></span>
            <span class="footer-right">Dicetak <?= e($printedAt) ?> · Halaman <span class="page-number"></span></span>
        </div>

        <script>
            // Buka dialog cetak hanya ketika halaman ekspor dimuat sebagai tab baru.
            window.addEventListener('load', function () {
                setTimeout(function () { window.print(); }, 300);
            });
        </script>
    </body>
    </html>
    <?php
    exit;
}

if ($exportMode === 'excel') {
    $fileName = 'laporan_' . $jenis . '_' . date('Ymd_His') . '.xls';
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $fileName . '"');
    echo "<html><head><meta charset=\"UTF-8\"></head><body>";
    echo "<h3>" . e(HOSPITAL_NAME) . " - " . e(APP_NAME) . "</h3>";
    echo "<h4>" . e($reportTypes[$jenis]) . "</h4>";
    echo "<table border=\"1\" cellpadding=\"6\" cellspacing=\"0\"><thead><tr>";
    foreach ($columns as $col) {
        echo "<th>" . e($col) . "</th>";
    }
    echo "</tr></thead><tbody>";
    foreach ($rows as $row) {
        echo "<tr>";
        foreach ($row as $cell) {
            echo "<td>" . e((string) $cell) . "</td>";
        }
        echo "</tr>";
    }
    echo "</tbody></table></body></html>";
    exit;
}

$exportQuery = static function (string $mode) use ($jenis, $dateFrom, $dateTo, $unitId, $categoryId): string {
    return url('modules/laporan/index.php?' . http_build_query(array_filter([
        'jenis'       => $jenis,
        'date_from'   => $dateFrom !== '' ? $dateFrom : null,
        'date_to'     => $dateTo !== '' ? $dateTo : null,
        'unit_id'     => $unitId > 0 ? $unitId : null,
        'category_id' => $categoryId > 0 ? $categoryId : null,
        'export'      => $mode,
    ])));
};

$pageTitle = 'Laporan Inventaris & Aset';
require __DIR__ . '/../../layouts/header.php';
?>

<div class="card mb-3 no-print">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <span>Filter Laporan Inventaris</span>
        <div class="d-flex gap-2">
            <a href="<?= e($exportQuery('excel')) ?>" class="btn btn-success btn-sm">
                <i class="bi bi-file-earmark-excel me-1"></i>Ekspor Excel
            </a>
            <a href="<?= e($exportQuery('pdf')) ?>" target="_blank" rel="noopener" class="btn btn-danger btn-sm">
                <i class="bi bi-file-earmark-pdf me-1"></i>Ekspor PDF
            </a>
        </div>
    </div>
    <div class="card-body">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label" for="jenis">Jenis Laporan</label>
                <select id="jenis" name="jenis" class="form-select">
                    <?php foreach ($reportTypes as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= $jenis === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="date_from">Dari Tanggal</label>
                <input type="date" id="date_from" name="date_from" class="form-control" value="<?= e($dateFrom) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="date_to">Sampai Tanggal</label>
                <input type="date" id="date_to" name="date_to" class="form-control" value="<?= e($dateTo) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="unit_id">Unit / Ruangan</label>
                <select id="unit_id" name="unit_id" class="form-select">
                    <option value="0">Semua Unit</option>
                    <?php foreach ($units as $u): ?>
                        <option value="<?= (int) $u['id'] ?>" <?= $unitId === (int) $u['id'] ? 'selected' : '' ?>>
                            <?= e($unitMap[(int) $u['id']] ?? ('Unit #' . $u['id'])) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="category_id">Kategori Aset</label>
                <select id="category_id" name="category_id" class="form-select">
                    <option value="0">Semua Kategori</option>
                    <?php foreach ($assetCategories as $cat): ?>
                        <option value="<?= (int) $cat['id'] ?>" <?= $categoryId === (int) $cat['id'] ? 'selected' : '' ?>>
                            <?= e($cat['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 d-flex gap-2 mt-2">
                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="bi bi-funnel me-1"></i>Tampilkan Laporan
                </button>
                <a href="<?= e(url('modules/laporan/index.php')) ?>" class="btn btn-outline-secondary btn-sm">Reset Filter</a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex align-items-center justify-content-between">
        <span><?= e($reportTypes[$jenis]) ?> <span class="badge text-bg-light ms-1"><?= number_format(count($rows), 0, ',', '.') ?> baris</span></span>
        <span class="small text-muted"><?= e(HOSPITAL_NAME) ?></span>
    </div>

    <?php if ($noticeMsg): ?>
        <div class="card-body">
            <div class="alert alert-info mb-0"><i class="bi bi-info-circle me-1"></i><?= e($noticeMsg) ?></div>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover table-bordered align-middle mb-0">
                <thead class="table-light">
                <tr>
                    <th class="text-center" style="width:50px;">No</th>
                    <?php foreach ($columns as $col): ?>
                        <th><?= e($col) ?></th>
                    <?php endforeach; ?>
                </tr>
                </thead>
                <tbody>
                <?php if (!$rows): ?>
                    <tr>
                        <td colspan="<?= count($columns) + 1 ?>" class="text-center text-muted py-4">
                            Tidak ada data aktual yang sesuai dengan filter laporan saat ini.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $idx => $r): ?>
                        <tr>
                            <td class="text-center small text-muted"><?= $idx + 1 ?></td>
                            <?php foreach ($r as $cIdx => $val): ?>
                                <td class="small <?= $cIdx === 0 ? 'fw-semibold' : '' ?>"><?= e((string) $val) ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../../layouts/footer.php'; ?>