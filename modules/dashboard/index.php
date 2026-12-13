<?php
/**
 * MODUL : Dashboard
 * PEMILIK: Anggota 1
 *
 * Sumber data:
 *   - Jenis barang, stok, stok minimum -> items, stock, warehouses   (Anggota 2) ✔ sudah dipakai
 *   - Total aset                       -> assets                     (Anggota 5) dipakai otomatis jika tabelnya sudah ada
 *   - Grafik barang masuk/keluar       -> stock_transactions         (Anggota 3) ✔ sudah dipakai
 *     Dihitung: jumlah transaksi barang_masuk & barang_keluar yang tidak dibatalkan.
 *     Mutasi antar gudang & koreksi opname tidak dihitung (barang tidak masuk/keluar rumah sakit).
 * Selama tabel modul lain belum diimport, kartunya menampilkan "—" dan tidak error.
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_login();

$user = current_user();

// Sapu stok menipis -> notifikasi untuk Petugas Gudang (paling sering 5 menit sekali per sesi)
if (time() - ($_SESSION['low_stock_sync_at'] ?? 0) > 300) {
    sync_low_stock_notifications();
    $_SESSION['low_stock_sync_at'] = time();
}

$hasStock  = table_exists('stock') && table_exists('items') && table_exists('warehouses');
$hasAssets = table_exists('assets');

// ---- Angka kartu statistik ----
$itemCount = $totalQty = $inventoryValue = $warehouseCount = $restockCount = $emptyCount = $assetCount = null;

if ($hasStock) {
    $itemCount = (int) $pdo->query('SELECT COUNT(*) FROM items WHERE is_active = 1')->fetchColumn();

    $row = $pdo->query(
        'SELECT COALESCE(SUM(s.quantity), 0) AS qty,
                COALESCE(SUM(s.quantity * i.unit_price), 0) AS value,
                COUNT(DISTINCT w.id) AS warehouses
         FROM stock s
         JOIN items i ON i.id = s.item_id AND i.is_active = 1
         JOIN warehouses w ON w.id = s.warehouse_id AND w.is_active = 1'
    )->fetch();
    $totalQty       = (int) $row['qty'];
    $inventoryValue = (float) $row['value'];
    $warehouseCount = (int) $row['warehouses'];

    $row = $pdo->query(
        'SELECT COUNT(*) AS restock, COALESCE(SUM(s.quantity <= 0), 0) AS empty
         FROM stock s
         JOIN items i ON i.id = s.item_id AND i.is_active = 1
         JOIN warehouses w ON w.id = s.warehouse_id AND w.is_active = 1
         WHERE ' . LOW_STOCK_SQL
    )->fetch();
    $restockCount = (int) $row['restock'];
    $emptyCount   = (int) $row['empty'];
}
if ($hasAssets) {
    $assetCount = (int) $pdo->query('SELECT COUNT(*) FROM assets')->fetchColumn();
}

$canOpenStock = has_role([ROLE_PETUGAS_GUDANG, ROLE_MANAJEMEN]);
$num = static fn(?int $n): string => $n === null ? '—' : number_format($n, 0, ',', '.');

/** Rp 32,1 jt / Rp 1,2 M */
$shortRupiah = static function (float $v): string {
    if ($v >= 1e9) return 'Rp ' . number_format($v / 1e9, 1, ',', '.') . ' M';
    if ($v >= 1e6) return 'Rp ' . number_format($v / 1e6, 1, ',', '.') . ' jt';
    return format_rupiah($v);
};

// 'module' menentukan warna zona kartu (lihat style.css); 'tone' => 'alert' untuk kartu peringatan
$stats = [
    [
        'label' => 'Jenis barang aktif',
        'icon'  => 'bi-box-seam', 'module' => 'master-data',
        'value' => $num($itemCount),
        'note'  => $hasStock ? null : 'Menunggu modul Master Data',
    ],
    [
        'label' => $hasStock ? 'Total stok di ' . $warehouseCount . ' gudang' : 'Total stok',
        'icon'  => 'bi-stack', 'module' => 'gudang',
        'value' => $num($totalQty),
        'note'  => $hasStock ? 'Nilai persediaan ' . $shortRupiah($inventoryValue) : 'Menunggu modul Gudang',
    ],
    [
        'label' => 'Total aset rumah sakit',
        'icon'  => 'bi-hdd-rack', 'module' => 'aset',
        'value' => $num($assetCount),
        'note'  => $hasAssets ? null : 'Menunggu modul Aset',
    ],
    [
        'label' => 'Perlu restock',
        'icon'  => 'bi-exclamation-triangle', 'module' => 'gudang', 'tone' => 'alert',
        'value' => $num($restockCount),
        'note'  => $hasStock ? ($emptyCount . ' di antaranya habis') : 'Menunggu modul Gudang',
        'link'  => ($hasStock && $canOpenStock) ? 'modules/gudang/stok.php?state=menipis' : null,
    ],
];

// ---- Grafik barang masuk & keluar ----
$hasTrx     = table_exists('stock_transactions');
$chartRange = (int) ($_GET['range'] ?? 30);
if (!in_array($chartRange, [7, 30, 180], true)) {
    $chartRange = 30;
}
$chart = ['labels' => [], 'masuk' => [], 'keluar' => [], 'masukValue' => [], 'keluarValue' => []];
$chartTotals = ['masuk' => 0, 'keluar' => 0, 'masukValue' => 0.0, 'keluarValue' => 0.0];

if ($hasTrx) {
    $monthly = $chartRange === 180;
    $bulanPendek = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    // Siapkan semua periode (hari / bulan) supaya periode tanpa transaksi tetap tampil sebagai 0
    $periods = [];
    if ($monthly) {
        $start = new DateTime('first day of this month');
        $start->modify('-5 months');
        for ($i = 0; $i < 6; $i++) {
            $key = $start->format('Y-m');
            $periods[$key] = $bulanPendek[(int) $start->format('n')] . ' ' . $start->format('Y');
            $start->modify('+1 month');
        }
        $groupSql = "DATE_FORMAT(st.transaction_date, '%Y-%m')";
    } else {
        $start = new DateTime('today');
        $start->modify('-' . ($chartRange - 1) . ' days');
        for ($i = 0; $i < $chartRange; $i++) {
            $periods[$start->format('Y-m-d')] = $start->format('j') . ' ' . $bulanPendek[(int) $start->format('n')];
            $start->modify('+1 day');
        }
        $groupSql = 'DATE(st.transaction_date)';
    }
    $fromDate = array_key_first($periods) . ($monthly ? '-01' : '');

    $stmt = $pdo->prepare(
        "SELECT {$groupSql} AS period, st.transaction_type AS type,
                COUNT(*) AS total, COALESCE(SUM(st.quantity * st.unit_price), 0) AS value
         FROM stock_transactions st
         WHERE st.transaction_type IN ('barang_masuk', 'barang_keluar')
           AND st.transaction_date >= ?
           AND NOT EXISTS (SELECT 1 FROM stock_transactions r WHERE r.reversal_of = st.id)
         GROUP BY period, st.transaction_type"
    );
    $stmt->execute([$fromDate]);
    $rows = [];
    foreach ($stmt->fetchAll() as $r) {
        $rows[$r['period']][$r['type']] = $r;
    }

    foreach ($periods as $key => $label) {
        $in  = $rows[$key]['barang_masuk'] ?? null;
        $out = $rows[$key]['barang_keluar'] ?? null;
        $chart['labels'][]      = $label;
        $chart['masuk'][]       = $in ? (int) $in['total'] : 0;
        $chart['keluar'][]      = $out ? (int) $out['total'] : 0;
        $chart['masukValue'][]  = $in ? (float) $in['value'] : 0;
        $chart['keluarValue'][] = $out ? (float) $out['value'] : 0;
    }
    $chartTotals = [
        'masuk'       => array_sum($chart['masuk']),
        'keluar'      => array_sum($chart['keluar']),
        'masukValue'  => array_sum($chart['masukValue']),
        'keluarValue' => array_sum($chart['keluarValue']),
    ];
}
$rangeLabels = [7 => '7 hari', 30 => '30 hari', 180 => '6 bulan'];

// ---- Daftar barang yang perlu restock (paling kritis di atas) ----
$restockList = [];
if ($hasStock) {
    $restockList = $pdo->query(
        'SELECT i.item_code, i.name AS item_name, i.min_stock, s.quantity, s.warehouse_id,
                w.name AS warehouse_name, u.name AS unit_name
         FROM stock s
         JOIN items i ON i.id = s.item_id AND i.is_active = 1
         JOIN warehouses w ON w.id = s.warehouse_id AND w.is_active = 1
         LEFT JOIN units_of_measure u ON u.id = i.unit_id
         WHERE ' . LOW_STOCK_SQL . '
         ORDER BY (s.quantity <= 0) DESC, s.quantity / NULLIF(i.min_stock, 0) ASC, i.name
         LIMIT 6'
    )->fetchAll();
}

$recentActivities = $pdo->query(
    'SELECT a.action, a.module, a.description, a.created_at, u.name
     FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id
     ORDER BY a.created_at DESC, a.id DESC LIMIT 8'
)->fetchAll();

$hari  = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
$bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$todayLabel = $hari[(int) date('w')] . ', ' . date('j') . ' ' . $bulan[(int) date('n')] . ' ' . date('Y');

$pageTitle = 'Dashboard';
require __DIR__ . '/../../layouts/header.php';
?>

<div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-4">
    <div>
        <h2 class="h4 mb-1">Selamat datang, <?= e($user['name']) ?></h2>
        <p class="text-muted mb-0">Anda masuk sebagai <?= e($user['role_name']) ?> di <?= e(HOSPITAL_NAME) ?>.</p>
    </div>
    <p class="text-muted mb-0"><i class="bi bi-calendar3 me-1"></i><?= e($todayLabel) ?></p>
</div>

<div class="row g-3 mb-4">
    <?php foreach ($stats as $s): ?>
        <div class="col-sm-6 col-xl-3">
            <div class="card stat-card h-100 position-relative" data-module="<?= e($s['module']) ?>" <?= isset($s['tone']) ? 'data-tone="' . e($s['tone']) . '"' : '' ?>>
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="stat-icon"><i class="bi <?= e($s['icon']) ?>"></i></div>
                    <div class="min-w-0">
                        <div class="stat-value"><?= e($s['value']) ?></div>
                        <div class="stat-label"><?= e($s['label']) ?></div>
                        <?php if (!empty($s['note'])): ?>
                            <div class="stat-note"><?= e($s['note']) ?></div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if (!empty($s['link'])): ?>
                    <a href="<?= e(url($s['link'])) ?>" class="stretched-link" aria-label="Lihat daftar barang yang perlu restock"></a>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php if ($hasTrx): ?>
<div class="card mb-4">
    <div class="card-header d-flex flex-wrap align-items-center gap-2">
        <span>Barang masuk &amp; keluar</span>
        <div class="btn-group btn-group-sm ms-auto" role="group" aria-label="Rentang waktu grafik">
            <?php foreach ($rangeLabels as $r => $label): ?>
                <a href="<?= e(url('modules/dashboard/index.php?range=' . $r)) ?>"
                   class="btn <?= $chartRange === $r ? 'btn-primary' : 'btn-outline-primary' ?>"
                   <?= $chartRange === $r ? 'aria-current="true"' : '' ?>><?= e($label) ?></a>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="card-body">
        <div class="d-flex flex-wrap gap-4 mb-3">
            <div class="chart-key" data-series="masuk">
                <span class="chart-key-swatch"></span>
                <div>
                    <div class="fw-semibold">Barang masuk</div>
                    <div class="small text-muted"><?= number_format($chartTotals['masuk'], 0, ',', '.') ?> transaksi &middot; <?= e(format_rupiah($chartTotals['masukValue'])) ?></div>
                </div>
            </div>
            <div class="chart-key" data-series="keluar">
                <span class="chart-key-swatch"></span>
                <div>
                    <div class="fw-semibold">Barang keluar</div>
                    <div class="small text-muted"><?= number_format($chartTotals['keluar'], 0, ',', '.') ?> transaksi &middot; <?= e(format_rupiah($chartTotals['keluarValue'])) ?></div>
                </div>
            </div>
        </div>

        <?php if ($chartTotals['masuk'] + $chartTotals['keluar'] === 0): ?>
            <div class="text-center text-muted py-5">
                <i class="bi bi-graph-up fs-3 d-block mb-2"></i>
                Belum ada transaksi barang masuk atau keluar dalam <?= e($rangeLabels[$chartRange]) ?> terakhir.
            </div>
        <?php else: ?>
            <div class="chart-box">
                <canvas id="trxChart" role="img"
                        aria-label="Diagram batang jumlah transaksi barang masuk dan keluar, <?= e($rangeLabels[$chartRange]) ?> terakhir"></canvas>
            </div>
            <details class="mt-3">
                <summary class="small fw-semibold text-primary">Lihat data dalam tabel</summary>
                <div class="table-responsive mt-2" style="max-height: 280px">
                    <table class="table table-sm align-middle">
                        <thead><tr><th>Periode</th><th class="text-end">Masuk</th><th class="text-end">Nilai masuk</th><th class="text-end">Keluar</th><th class="text-end">Nilai keluar</th></tr></thead>
                        <tbody>
                        <?php foreach ($chart['labels'] as $i => $label): ?>
                            <tr>
                                <td><?= e($label) ?></td>
                                <td class="text-end"><?= $chart['masuk'][$i] ?></td>
                                <td class="text-end"><?= e(format_rupiah($chart['masukValue'][$i])) ?></td>
                                <td class="text-end"><?= $chart['keluar'][$i] ?></td>
                                <td class="text-end"><?= e(format_rupiah($chart['keluarValue'][$i])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </details>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php if ($hasStock): ?>
<div class="card mb-4">
    <div class="card-header d-flex align-items-center">
        <span>Barang yang perlu restock</span>
        <?php if ($canOpenStock && $restockCount > count($restockList)): ?>
            <a href="<?= e(url('modules/gudang/stok.php?state=menipis')) ?>" class="ms-auto small fw-semibold">Lihat semua (<?= $restockCount ?>)</a>
        <?php endif; ?>
    </div>
    <?php if (!$restockList): ?>
        <div class="card-body text-center text-muted py-4">
            <i class="bi bi-check-circle text-success fs-3 d-block mb-2"></i>
            Semua stok di atas batas minimum.
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table align-middle">
                <thead>
                <tr><th>Barang</th><th>Gudang</th><th class="text-end">Sisa</th><th class="text-end">Minimum</th><th>Status</th></tr>
                </thead>
                <tbody>
                <?php foreach ($restockList as $r):
                    $empty = (int) $r['quantity'] <= 0; ?>
                    <tr>
                        <td>
                            <div class="fw-semibold"><?= e($r['item_name']) ?></div>
                            <div class="small text-muted"><?= e($r['item_code']) ?></div>
                        </td>
                        <td><?= e($r['warehouse_name']) ?></td>
                        <td class="text-end fw-semibold <?= $empty ? 'text-danger' : '' ?>"><?= max(0, (int) $r['quantity']) ?> <span class="fw-normal text-muted small"><?= e($r['unit_name'] ?? '') ?></span></td>
                        <td class="text-end text-muted"><?= (int) $r['min_stock'] ?></td>
                        <td>
                            <?php if ($empty): ?>
                                <span class="badge text-bg-danger">Habis</span>
                            <?php else: ?>
                                <span class="badge text-bg-warning">Menipis</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header">Aktivitas terbaru</div>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>Waktu</th><th>Pengguna</th><th>Modul</th><th>Keterangan</th></tr></thead>
            <tbody>
            <?php if (!$recentActivities): ?>
                <tr><td colspan="4" class="text-center text-muted py-4">Belum ada aktivitas.</td></tr>
            <?php endif; ?>
            <?php foreach ($recentActivities as $a): ?>
                <tr>
                    <td class="text-nowrap"><?= e(format_tanggal($a['created_at'], true)) ?></td>
                    <td><?= e($a['name'] ?? '—') ?></td>
                    <td><span class="module-badge" data-module="<?= e($a['module']) ?>"><?= e($a['module']) ?></span></td>
                    <td><?= e($a['description']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
if ($hasTrx && $chartTotals['masuk'] + $chartTotals['keluar'] > 0) {
    $chartJson = json_encode($chart, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    $pageScripts = '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.js"></script>
<script>
(function () {
    var data = ' . $chartJson . ';
    var css = getComputedStyle(document.documentElement);
    var colors = {
        masuk: css.getPropertyValue("--chart-in").trim() || "#0e8a7a",
        keluar: css.getPropertyValue("--chart-out").trim() || "#5450c4"
    };
    var rupiah = function (v) { return "Rp " + Math.round(v).toLocaleString("id-ID"); };
    Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
    Chart.defaults.color = "#5b6675";

    function series(key, label) {
        return {
            label: label,
            data: data[key],
            backgroundColor: colors[key],
            borderRadius: { topLeft: 4, topRight: 4 },
            borderSkipped: "bottom",
            barPercentage: 0.9,
            categoryPercentage: data.labels.length > 14 ? 0.85 : 0.6,
            maxBarThickness: 28
        };
    }
    var highest = Math.max.apply(null, data.masuk.concat(data.keluar));

    new Chart(document.getElementById("trxChart"), {
        type: "bar",
        data: { labels: data.labels, datasets: [series("masuk", "Barang masuk"), series("keluar", "Barang keluar")] },
        options: {
            maintainAspectRatio: false,
            interaction: { mode: "index", intersect: false },
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: "#0b2e59",
                    padding: 10,
                    boxPadding: 4,
                    callbacks: {
                        label: function (ctx) {
                            var key = ctx.datasetIndex === 0 ? "masukValue" : "keluarValue";
                            return " " + ctx.dataset.label + ": " + ctx.parsed.y + " transaksi (" + rupiah(data[key][ctx.dataIndex]) + ")";
                        }
                    }
                }
            },
            scales: {
                x: { grid: { display: false }, ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 10 } },
                y: {
                    beginAtZero: true,
                    suggestedMax: highest + 1,
                    ticks: { precision: 0 },
                    grid: { color: "#edf1f5" },
                    border: { display: false },
                    title: { display: true, text: "Jumlah transaksi" }
                }
            }
        }
    });
})();
</script>';
}
require __DIR__ . '/../../layouts/footer.php';