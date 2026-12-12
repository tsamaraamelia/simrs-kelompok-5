<?php
/**
 * MODUL : Master Data – Ringkasan
 * PEMILIK: Anggota 2
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_GUDANG, ROLE_PETUGAS_PENGADAAN]);

$counts = [
    'items'          => (int) $pdo->query('SELECT COUNT(*) FROM items')->fetchColumn(),
    'categories'     => (int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn(),
    'units'          => (int) $pdo->query('SELECT COUNT(*) FROM units_of_measure')->fetchColumn(),
    'hospital_units' => (int) $pdo->query('SELECT COUNT(*) FROM hospital_units')->fetchColumn(),
    'suppliers'      => (int) $pdo->query('SELECT COUNT(*) FROM suppliers')->fetchColumn(),
    'warehouses'     => (int) $pdo->query('SELECT COUNT(*) FROM warehouses')->fetchColumn(),
];

$cards = [
    [
        'title' => 'Master Barang',
        'desc'  => 'Kelola data barang inventaris, kategori, satuan, harga, stok min/maks, dan kedaluwarsa.',
        'count' => $counts['items'],
        'icon'  => 'bi-box-seam',
        'url'   => 'modules/master-data/barang.php',
        'roles' => [ROLE_PETUGAS_GUDANG],
    ],
    [
        'title' => 'Master Kategori',
        'desc'  => 'Kelompokkan barang inventaris rumah sakit berdasarkan jenis kebutuhan.',
        'count' => $counts['categories'],
        'icon'  => 'bi-tags',
        'url'   => 'modules/master-data/kategori.php',
        'roles' => [ROLE_PETUGAS_GUDANG],
    ],
    [
        'title' => 'Master Satuan',
        'desc'  => 'Atur satuan pengukuran barang seperti unit, pcs, box, pack, botol, dan set.',
        'count' => $counts['units'],
        'icon'  => 'bi-rulers',
        'url'   => 'modules/master-data/satuan.php',
        'roles' => [ROLE_PETUGAS_GUDANG],
    ],
    [
        'title' => 'Master Unit & Ruangan',
        'desc'  => 'Data unit layanan, ruangan, penanggung jawab, dan lokasi di rumah sakit.',
        'count' => $counts['hospital_units'],
        'icon'  => 'bi-hospital',
        'url'   => 'modules/master-data/unit.php',
        'roles' => [ROLE_PETUGAS_GUDANG],
    ],
    [
        'title' => 'Master Pemasok',
        'desc'  => 'Daftar pemasok barang sebagai sumber data modul pengadaan & pembelian.',
        'count' => $counts['suppliers'],
        'icon'  => 'bi-truck',
        'url'   => 'modules/master-data/pemasok.php',
        'roles' => [ROLE_PETUGAS_GUDANG, ROLE_PETUGAS_PENGADAAN],
    ],
    [
        'title' => 'Gudang & Stok',
        'desc'  => 'Kelola lokasi gudang penyimpanan dan pantau stok barang per gudang.',
        'count' => $counts['warehouses'],
        'icon'  => 'bi-buildings',
        'url'   => 'modules/gudang/index.php',
        'roles' => [ROLE_PETUGAS_GUDANG],
    ],
];

$pageTitle = 'Master Data';
require __DIR__ . '/../../layouts/header.php';
?>

<div class="row g-3">
    <?php foreach ($cards as $c): if (!has_role($c['roles'])) continue; ?>
        <div class="col-md-6 col-xl-4">
            <div class="card h-100">
                <div class="card-body d-flex flex-column">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <div class="stat-icon rounded-3 d-flex align-items-center justify-content-center"
                             style="width:44px;height:44px;background:var(--medical-blue-soft);color:var(--medical-blue);font-size:1.3rem;">
                            <i class="bi <?= e($c['icon']) ?>"></i>
                        </div>
                        <span class="badge text-bg-light fs-6"><?= number_format($c['count'], 0, ',', '.') ?> data</span>
                    </div>
                    <h5 class="h6 mb-1"><?= e($c['title']) ?></h5>
                    <p class="text-muted small mb-3 flex-grow-1"><?= e($c['desc']) ?></p>
                    <a href="<?= e(url($c['url'])) ?>" class="btn btn-sm btn-outline-primary align-self-start">
                        Kelola <i class="bi bi-arrow-right ms-1"></i>
                    </a>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php require __DIR__ . '/../../layouts/footer.php'; ?>
