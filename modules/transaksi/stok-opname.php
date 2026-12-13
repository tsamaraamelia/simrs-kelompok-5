<?php
/** Riwayat stok opname (Anggota 3) */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_GUDANG]);
require_once __DIR__ . '/_helpers.php';

$from = 'FROM stock_opname o JOIN warehouses w ON w.id = o.warehouse_id JOIN users u ON u.id = o.created_by';
[$page, $pages, $total, $limit] = trx_paginate($from, []);
$rows = trx_all("SELECT o.*, w.name AS warehouse_name, u.name AS creator,
    (SELECT COUNT(*) FROM stock_opname_details d WHERE d.opname_id = o.id AND d.difference <> 0) AS diff_count
    {$from} ORDER BY o.id DESC {$limit}");

$pageTitle = 'Stok Opname';
require __DIR__ . '/../../layouts/header.php';
?>
<div class="card">
    <div class="card-header d-flex flex-wrap align-items-center gap-2">
        <span>Riwayat Stok Opname <span class="badge text-bg-light ms-1"><?= $total ?></span></span>
        <a href="<?= e(url('modules/transaksi/stok-opname-form.php')) ?>" class="btn btn-primary btn-sm ms-auto"><i class="bi bi-plus-lg me-1"></i>Opname Baru</a>
    </div>
    <div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>No.</th><th>Tanggal</th><th>Gudang</th><th class="text-end">Barang selisih</th><th>Petugas</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php if (!$rows): ?><tr><td colspan="7" class="text-center text-muted py-4">Belum ada stok opname.</td></tr><?php endif; ?>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td class="text-nowrap"><code><?= e($r['opname_no']) ?></code></td>
                <td class="text-nowrap"><?= e(format_tanggal($r['opname_date'])) ?></td>
                <td><?= e($r['warehouse_name']) ?></td><td class="text-end"><?= (int) $r['diff_count'] ?></td><td><?= e($r['creator']) ?></td>
                <td><?= trx_badge($r['status']) ?></td>
                <td><a class="btn btn-sm btn-outline-primary" href="<?= e(url('modules/transaksi/stok-opname-detail.php?id=' . (int) $r['id'])) ?>"><i class="bi bi-eye"></i></a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php md_render_pagination($page, $pages, $total, trx_page_url('stok-opname.php')); ?>
</div>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
