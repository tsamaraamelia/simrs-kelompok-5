<?php
/** Daftar mutasi antar gudang (Anggota 3) */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_GUDANG]);
require_once __DIR__ . '/_helpers.php';

$from = 'FROM stock_transfers m JOIN warehouses a ON a.id = m.from_warehouse_id JOIN warehouses b ON b.id = m.to_warehouse_id JOIN users u ON u.id = m.created_by';
[$page, $pages, $total, $limit] = trx_paginate($from, []);
$rows = trx_all("SELECT m.*, a.name AS from_name, b.name AS to_name, u.name AS creator {$from} ORDER BY m.id DESC {$limit}");

$pageTitle = 'Mutasi Antar Gudang';
require __DIR__ . '/../../layouts/header.php';
?>
<div class="card">
    <div class="card-header d-flex flex-wrap align-items-center gap-2">
        <span>Daftar Mutasi <span class="badge text-bg-light ms-1"><?= $total ?></span></span>
        <a href="<?= e(url('modules/transaksi/mutasi-form.php')) ?>" class="btn btn-primary btn-sm ms-auto"><i class="bi bi-plus-lg me-1"></i>Buat Mutasi</a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>No.</th><th>Tanggal</th><th>Gudang asal</th><th>Gudang tujuan</th><th>Pembuat</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php if (!$rows): ?><tr><td colspan="7" class="text-center text-muted py-4">Belum ada mutasi.</td></tr><?php endif; ?>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td class="text-nowrap"><code><?= e($r['transfer_no']) ?></code></td>
                    <td class="text-nowrap"><?= e(format_tanggal($r['transfer_date'])) ?></td>
                    <td><?= e($r['from_name']) ?></td><td><?= e($r['to_name']) ?></td><td><?= e($r['creator']) ?></td>
                    <td><?= trx_badge($r['status']) ?></td>
                    <td><a class="btn btn-sm btn-outline-primary" href="<?= e(url('modules/transaksi/mutasi-detail.php?id=' . (int) $r['id'])) ?>"><i class="bi bi-eye"></i></a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php md_render_pagination($page, $pages, $total, trx_page_url('mutasi.php')); ?>
</div>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
