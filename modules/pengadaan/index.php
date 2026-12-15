<?php
/**
 * MODUL : Pengadaan & Pembelian — Ringkasan (Overview)
 * PEMILIK: Anggota 4
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_PENGADAAN, ROLE_MANAJEMEN, ROLE_PETUGAS_GUDANG]);

$hasPengadaanTables = table_exists('purchase_requests')
    && table_exists('purchase_orders')
    && table_exists('purchase_receipts')
    && table_exists('purchase_returns');

$prWaiting = $prTotal = $poActive = $poDraft = $receiptMonth = $returnCount = $returnPending = null;
$recentPr = [];
$recentPo = [];

if ($hasPengadaanTables) {
    $prRow = $pdo->query(
        "SELECT COUNT(*) AS total,
                COALESCE(SUM(status = 'menunggu'), 0) AS waiting
         FROM purchase_requests"
    )->fetch();
    $prTotal   = (int) $prRow['total'];
    $prWaiting = (int) $prRow['waiting'];

    $poRow = $pdo->query(
        "SELECT COALESCE(SUM(status IN ('menunggu', 'disetujui', 'dikirim', 'diterima_sebagian')), 0) AS active,
                COALESCE(SUM(status = 'draft'), 0) AS draft
         FROM purchase_orders"
    )->fetch();
    $poActive = (int) $poRow['active'];
    $poDraft  = (int) $poRow['draft'];

    $monthStart     = date('Y-m-01 00:00:00');
    $nextMonthStart = date('Y-m-01 00:00:00', strtotime('first day of next month'));
    $stmtReceipt = $pdo->prepare(
        "SELECT COUNT(*) FROM purchase_receipts
         WHERE status = 'diterima' AND receipt_date >= ? AND receipt_date < ?"
    );
    $stmtReceipt->execute([$monthStart, $nextMonthStart]);
    $receiptMonth = (int) $stmtReceipt->fetchColumn();

    $retRow = $pdo->query(
        "SELECT COALESCE(SUM(status <> 'dibatalkan'), 0) AS total,
                COALESCE(SUM(status IN ('menunggu', 'disetujui', 'dikirim_ke_supplier')), 0) AS pending
         FROM purchase_returns"
    )->fetch();
    $returnCount   = (int) $retRow['total'];
    $returnPending = (int) $retRow['pending'];

    $recentPr = $pdo->query(
        "SELECT pr.id, pr.pr_no, pr.pr_date, pr.priority, pr.status,
                COALESCE(hu.unit_name, '-') AS unit_name,
                u.name AS creator_name,
                COALESCE((SELECT SUM(d.quantity * d.estimated_price) FROM purchase_request_details d WHERE d.purchase_request_id = pr.id), 0) AS est_total
         FROM purchase_requests pr
         LEFT JOIN hospital_units hu ON hu.id = pr.hospital_unit_id
         JOIN users u ON u.id = pr.created_by
         ORDER BY pr.id DESC
         LIMIT 5"
    )->fetchAll();

    $recentPo = $pdo->query(
        "SELECT po.id, po.po_no, po.po_date, po.total_amount, po.status,
                s.company_name AS supplier_name
         FROM purchase_orders po
         JOIN suppliers s ON s.id = po.supplier_id
         ORDER BY po.id DESC
         LIMIT 5"
    )->fetchAll();
}

$fmtNum = static fn(?int $n): string => $n === null ? '—' : number_format($n, 0, ',', '.');

$canPr        = has_role([ROLE_PETUGAS_PENGADAAN, ROLE_MANAJEMEN]);
$canPo        = has_role([ROLE_PETUGAS_PENGADAAN, ROLE_MANAJEMEN]);
$canReceipt   = has_role([ROLE_PETUGAS_PENGADAAN, ROLE_PETUGAS_GUDANG]);
$canReturn    = has_role([ROLE_PETUGAS_PENGADAAN]);
$canHistory   = has_role([ROLE_PETUGAS_PENGADAAN, ROLE_MANAJEMEN]);

$stats = [
    [
        'label'  => 'PR menunggu persetujuan',
        'icon'   => 'bi-clipboard-check',
        'module' => 'pengadaan',
        'tone'   => ($prWaiting !== null && $prWaiting > 0) ? 'alert' : null,
        'value'  => $fmtNum($prWaiting),
        'note'   => $hasPengadaanTables ? ('Dari total ' . $fmtNum($prTotal) . ' pengajuan PR') : 'Menunggu import SQL pengadaan',
        'link'   => ($hasPengadaanTables && $canPr) ? 'modules/pengadaan/pr.php?status=menunggu' : null,
    ],
    [
        'label'  => 'Purchase Order aktif',
        'icon'   => 'bi-file-earmark-text',
        'module' => 'pengadaan',
        'tone'   => null,
        'value'  => $fmtNum($poActive),
        'note'   => $hasPengadaanTables ? ($fmtNum($poDraft) . ' PO berstatus draft') : 'Menunggu import SQL pengadaan',
        'link'   => ($hasPengadaanTables && $canPo) ? 'modules/pengadaan/po.php' : null,
    ],
    [
        'label'  => 'Penerimaan bulan ini',
        'icon'   => 'bi-box-arrow-in-down',
        'module' => 'pengadaan',
        'tone'   => null,
        'value'  => $fmtNum($receiptMonth),
        'note'   => 'Periode ' . format_tanggal(date('Y-m-01')),
        'link'   => ($hasPengadaanTables && $canReceipt) ? 'modules/pengadaan/penerimaan.php' : null,
    ],
    [
        'label'  => 'Retur pembelian',
        'icon'   => 'bi-arrow-return-left',
        'module' => 'pengadaan',
        'tone'   => ($returnPending !== null && $returnPending > 0) ? 'alert' : null,
        'value'  => $fmtNum($returnCount),
        'note'   => $hasPengadaanTables ? ($fmtNum($returnPending) . ' retur masih berjalan') : 'Menunggu import SQL pengadaan',
        'link'   => ($hasPengadaanTables && $canReturn) ? 'modules/pengadaan/retur.php' : null,
    ],
];

$shortcuts = [
    [
        'title'   => 'Purchase Request (PR)',
        'desc'    => 'Ajukan permintaan pembelian barang & persetujuan pengadaan.',
        'icon'    => 'bi-clipboard-plus',
        'url'     => 'modules/pengadaan/pr.php',
        'allowed' => $canPr,
    ],
    [
        'title'   => 'Purchase Order (PO)',
        'desc'    => 'Buat dan kelola surat pesanan resmi ke pemasok.',
        'icon'    => 'bi-receipt',
        'url'     => 'modules/pengadaan/po.php',
        'allowed' => $canPo,
    ],
    [
        'title'   => 'Penerimaan Pembelian',
        'desc'    => 'Catat barang datang dari PO dan masukkan ke stok gudang.',
        'icon'    => 'bi-truck',
        'url'     => 'modules/pengadaan/penerimaan.php',
        'allowed' => $canReceipt,
    ],
    [
        'title'   => 'Retur Pembelian',
        'desc'    => 'Ajukan pengembalian barang rusak atau tidak sesuai ke pemasok.',
        'icon'    => 'bi-arrow-counterclockwise',
        'url'     => 'modules/pengadaan/retur.php',
        'allowed' => $canReturn,
    ],
    [
        'title'   => 'Riwayat Pengadaan',
        'desc'    => 'Telusuri rekapitulasi PR, PO, penerimaan, dan retur.',
        'icon'    => 'bi-clock-history',
        'url'     => 'modules/pengadaan/riwayat.php',
        'allowed' => $canHistory,
    ],
];

$statusBadge = static function (string $status): string {
    $map = [
        'draft'             => ['text-bg-secondary', 'Draft'],
        'menunggu'          => ['text-bg-warning', 'Menunggu'],
        'disetujui'         => ['text-bg-info', 'Disetujui'],
        'ditolak'           => ['text-bg-danger', 'Ditolak'],
        'diproses_po'       => ['text-bg-primary', 'Diproses PO'],
        'dikirim'           => ['text-bg-primary', 'Dikirim'],
        'diterima_sebagian' => ['text-bg-primary', 'Diterima Sebagian'],
        'selesai'           => ['text-bg-success', 'Selesai'],
        'dibatalkan'        => ['text-bg-secondary', 'Dibatalkan'],
    ];
    [$cls, $label] = $map[$status] ?? ['text-bg-secondary', ucfirst(str_replace('_', ' ', $status))];
    return '<span class="badge ' . $cls . '">' . e($label) . '</span>';
};

$pageTitle = 'Pengadaan & Pembelian';
require __DIR__ . '/../../layouts/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
    <div>
        <h4 class="mb-1">Ringkasan Pengadaan &amp; Pembelian</h4>
        <p class="text-muted mb-0">Pantau status pengajuan pembelian, pesanan ke pemasok, penerimaan barang, dan retur.</p>
    </div>
    <?php if (has_role(ROLE_PETUGAS_PENGADAAN)): ?>
        <a href="<?= e(url('modules/pengadaan/pr.php?new=1')) ?>" class="btn btn-primary">
            <i class="bi bi-plus-lg me-1"></i>Ajukan Purchase Request
        </a>
    <?php endif; ?>
</div>

<?php if (!$hasPengadaanTables): ?>
    <div class="alert alert-warning">
        <i class="bi bi-exclamation-triangle me-1"></i>
        Tabel modul pengadaan belum tersedia di database. Silakan import file <code>database/04_pengadaan_anggota4.sql</code> terlebih dahulu.
    </div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <?php foreach ($stats as $s): ?>
        <div class="col-sm-6 col-xl-3">
            <div class="card stat-card h-100 position-relative" data-module="<?= e($s['module']) ?>" <?= $s['tone'] ? 'data-tone="' . e($s['tone']) . '"' : '' ?>>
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
                    <a href="<?= e(url($s['link'])) ?>" class="stretched-link" aria-label="<?= e($s['label']) ?>"></a>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="card mb-4">
    <div class="card-header d-flex align-items-center justify-content-between">
        <span><i class="bi bi-grid me-2 text-primary"></i>Pintasan Menu Pengadaan</span>
        <span class="module-badge" data-module="pengadaan">Modul Pengadaan</span>
    </div>
    <div class="card-body">
        <div class="row g-3">
            <?php foreach ($shortcuts as $sc): if (!$sc['allowed']) continue; ?>
                <div class="col-md-6 col-xl-4">
                    <a href="<?= e(url($sc['url'])) ?>" class="card h-100 text-decoration-none text-reset border">
                        <div class="card-body d-flex align-items-start gap-3">
                            <span class="stat-icon rounded-3 d-flex align-items-center justify-content-center flex-shrink-0"
                                  style="width:42px;height:42px;background:var(--zone-soft);color:var(--zone);" data-module="pengadaan">
                                <i class="bi <?= e($sc['icon']) ?> fs-5"></i>
                            </span>
                            <div class="min-w-0">
                                <div class="fw-semibold mb-1"><?= e($sc['title']) ?></div>
                                <div class="small text-muted"><?= e($sc['desc']) ?></div>
                            </div>
                        </div>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<?php if ($hasPengadaanTables): ?>
<div class="row g-3">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header d-flex align-items-center justify-content-between">
                <span>Purchase Request Terbaru</span>
                <?php if ($canPr): ?>
                    <a href="<?= e(url('modules/pengadaan/pr.php')) ?>" class="btn btn-sm btn-outline-primary">Lihat semua</a>
                <?php endif; ?>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>No. PR</th>
                            <th>Tanggal</th>
                            <th>Unit</th>
                            <th class="text-end">Estimasi</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!$recentPr): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">Belum ada data Purchase Request.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($recentPr as $r): ?>
                        <tr>
                            <td class="text-nowrap"><code><?= e($r['pr_no']) ?></code></td>
                            <td class="text-nowrap"><?= e(format_tanggal($r['pr_date'])) ?></td>
                            <td><?= e($r['unit_name']) ?></td>
                            <td class="text-end text-nowrap"><?= e(format_rupiah($r['est_total'])) ?></td>
                            <td><?= $statusBadge($r['status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header d-flex align-items-center justify-content-between">
                <span>Purchase Order Terbaru</span>
                <?php if ($canPo): ?>
                    <a href="<?= e(url('modules/pengadaan/po.php')) ?>" class="btn btn-sm btn-outline-primary">Lihat semua</a>
                <?php endif; ?>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>No. PO</th>
                            <th>Tanggal</th>
                            <th>Pemasok</th>
                            <th class="text-end">Total</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!$recentPo): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">Belum ada data Purchase Order.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($recentPo as $r): ?>
                        <tr>
                            <td class="text-nowrap"><code><?= e($r['po_no']) ?></code></td>
                            <td class="text-nowrap"><?= e(format_tanggal($r['po_date'])) ?></td>
                            <td><?= e($r['supplier_name']) ?></td>
                            <td class="text-end text-nowrap"><?= e(format_rupiah($r['total_amount'])) ?></td>
                            <td><?= $statusBadge($r['status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/../../layouts/footer.php'; ?>
