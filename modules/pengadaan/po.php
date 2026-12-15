<?php
/**
 * MODUL : Pengadaan & Pembelian — Purchase Order (PO) & Informasi Pemasok
 * PEMILIK: Anggota 4
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_PENGADAAN, ROLE_MANAJEMEN]);

$me         = current_user();
$canCreate  = has_role([ROLE_PETUGAS_PENGADAAN]);
$canApprove = has_role([ROLE_MANAJEMEN]);

$statuses = [
    'draft'             => 'Draft',
    'menunggu'          => 'Menunggu',
    'disetujui'         => 'Disetujui',
    'ditolak'           => 'Ditolak',
    'dikirim'           => 'Dikirim',
    'diterima_sebagian' => 'Diterima Sebagian',
    'selesai'           => 'Selesai',
    'dibatalkan'        => 'Dibatalkan',
];

$statusBadge = static function (string $status) use ($statuses): string {
    $map = [
        'draft'             => 'text-bg-secondary',
        'menunggu'          => 'text-bg-warning',
        'disetujui'         => 'text-bg-info',
        'ditolak'           => 'text-bg-danger',
        'dikirim'           => 'text-bg-primary',
        'diterima_sebagian' => 'text-bg-primary',
        'selesai'           => 'text-bg-success',
        'dibatalkan'        => 'text-bg-secondary',
    ];
    $label = $statuses[$status] ?? ucfirst(str_replace('_', ' ', $status));
    return '<span class="badge ' . ($map[$status] ?? 'text-bg-secondary') . '">' . e($label) . '</span>';
};

// ---- Mode Cetak Dokumen PO (?print=ID) ----
$printId = (int) ($_GET['print'] ?? 0);
if ($printId > 0) {
    $stmtPrint = $pdo->prepare(
        "SELECT po.*,
                pr.pr_no,
                s.supplier_code, s.company_name AS supplier_name, s.address AS supplier_address,
                s.phone AS supplier_phone, s.email AS supplier_email, s.contact_person AS supplier_pic,
                w.warehouse_code, w.name AS warehouse_name, w.location AS warehouse_location,
                u.name AS creator_name, a.name AS approver_name
         FROM purchase_orders po
         LEFT JOIN purchase_requests pr ON pr.id = po.purchase_request_id
         JOIN suppliers s ON s.id = po.supplier_id
         JOIN warehouses w ON w.id = po.warehouse_id
         JOIN users u ON u.id = po.created_by
         LEFT JOIN users a ON a.id = po.approved_by
         WHERE po.id = ?"
    );
    $stmtPrint->execute([$printId]);
    $poPrint = $stmtPrint->fetch();

    if (!$poPrint) {
        flash('warning', 'Dokumen Purchase Order tidak ditemukan.');
        redirect('modules/pengadaan/po.php');
    }

    $stmtPrintDetails = $pdo->prepare(
        "SELECT d.*, i.item_code, i.name AS item_name, um.name AS unit_name
         FROM purchase_order_details d
         JOIN items i ON i.id = d.item_id
         JOIN units_of_measure um ON um.id = i.unit_id
         WHERE d.purchase_order_id = ?
         ORDER BY d.id ASC"
    );
    $stmtPrintDetails->execute([$printId]);
    $printDetails = $stmtPrintDetails->fetchAll();

    $pageTitle = 'Cetak PO ' . $poPrint['po_no'];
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
            font-size: 11px !important;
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
        #poDocument {
            position: static !important;
            width: 100% !important;
            max-width: 100% !important;
            margin: 0 !important;
            border: 0 !important;
            box-shadow: none !important;
        }
        #poDocument > .card-body {
            padding: 0 !important;
        }
        #poDocument .col-md-6 {
            flex: 0 0 50% !important;
            max-width: 50% !important;
        }
        #poDocument .text-md-end {
            text-align: right !important;
        }
        #poDocument .table-responsive {
            overflow: visible !important;
        }
        #poDocument .table {
            width: 100% !important;
            table-layout: auto !important;
            font-size: 11px !important;
            border-collapse: collapse !important;
        }
        #poDocument .table > :not(caption) > * > * {
            padding: .35rem .4rem !important;
            width: auto !important;
            white-space: normal !important;
            word-break: break-word;
        }
        #poDocument .table .text-nowrap {
            white-space: nowrap !important;
        }
        #poDocument .table thead {
            display: table-header-group;
        }
        #poDocument .table tfoot {
            display: table-row-group;
        }
        #poDocument .table tr {
            break-inside: avoid !important;
            page-break-inside: avoid !important;
        }
        #poDocument .row {
            break-inside: avoid !important;
            page-break-inside: avoid !important;
        }
    }
    </style>

    <div class="d-flex flex-wrap gap-2 mb-3 no-print">
        <a href="<?= e(url('modules/pengadaan/po.php')) ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i>Kembali ke Daftar PO
        </a>
        <button type="button" class="btn btn-primary btn-sm ms-auto" onclick="window.print()">
            <i class="bi bi-printer me-1"></i>Cetak Dokumen PO
        </button>
    </div>

    <div class="card" id="poDocument">
        <div class="card-body p-4 p-md-5">
            <div class="d-flex flex-wrap justify-content-between align-items-start border-bottom pb-3 mb-4 gap-3">
                <div>
                    <h4 class="mb-1 text-uppercase"><?= e(HOSPITAL_NAME) ?></h4>
                    <div class="text-muted small">Unit Pengadaan &amp; Logistik Inventaris Rumah Sakit</div>
                </div>
                <div class="text-md-end">
                    <h5 class="mb-1 text-primary">PURCHASE ORDER</h5>
                    <div class="fw-semibold">No. PO: <code><?= e($poPrint['po_no']) ?></code></div>
                    <div class="small text-muted">Tanggal: <?= e(format_tanggal($poPrint['po_date'])) ?></div>
                    <?php if (in_array($poPrint['status'], ['draft', 'ditolak', 'dibatalkan'], true)): ?>
                        <div class="mt-1"><?= $statusBadge($poPrint['status']) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="row g-3 mb-4 small">
                <div class="col-md-6">
                    <div class="border rounded-3 p-3 h-100">
                        <div class="text-uppercase text-muted fw-semibold mb-2">Kepada Pemasok</div>
                        <div class="fw-bold fs-6 mb-1"><?= e($poPrint['supplier_name']) ?> <span class="text-muted fw-normal">(<?= e($poPrint['supplier_code']) ?>)</span></div>
                        <div><?= e($poPrint['supplier_address']) ?></div>
                        <div class="mt-1">Telp: <?= e($poPrint['supplier_phone']) ?><?= $poPrint['supplier_email'] ? ' &middot; Email: ' . e($poPrint['supplier_email']) : '' ?></div>
                        <div>Kontak Person: <strong><?= e($poPrint['supplier_pic']) ?></strong></div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="border rounded-3 p-3 h-100">
                        <div class="text-uppercase text-muted fw-semibold mb-2">Informasi Pengiriman &amp; Pesanan</div>
                        <div>Gudang Tujuan: <strong><?= e($poPrint['warehouse_name']) ?></strong> (<?= e($poPrint['warehouse_code']) ?>)</div>
                        <div>Lokasi Gudang: <?= e($poPrint['warehouse_location']) ?></div>
                        <div>Estimasi Kedatangan: <strong><?= $poPrint['expected_date'] ? e(format_tanggal($poPrint['expected_date'])) : '-' ?></strong></div>
                        <div>Ref. Purchase Request: <strong><?= $poPrint['pr_no'] ? e($poPrint['pr_no']) : 'PO Langsung' ?></strong></div>
                        <div>Termin Pembayaran: <strong><?= $poPrint['payment_terms'] ? e($poPrint['payment_terms']) : '-' ?></strong></div>
                    </div>
                </div>
            </div>

            <div class="table-responsive mb-4">
                <table class="table table-bordered align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width:45px;" class="text-center">No.</th>
                            <th style="width:110px;">Kode</th>
                            <th>Nama Barang</th>
                            <th style="width:90px;">Satuan</th>
                            <th style="width:90px;" class="text-end">Jumlah</th>
                            <th style="width:140px;" class="text-end">Harga Satuan</th>
                            <th style="width:150px;" class="text-end">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($printDetails as $idx => $d): ?>
                        <tr>
                            <td class="text-center"><?= $idx + 1 ?></td>
                            <td class="text-nowrap"><?= e($d['item_code']) ?></td>
                            <td>
                                <div class="fw-semibold"><?= e($d['item_name']) ?></div>
                                <?php if (!empty($d['notes'])): ?>
                                    <div class="small text-muted"><?= e($d['notes']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-nowrap"><?= e($d['unit_name']) ?></td>
                            <td class="text-end text-nowrap"><?= number_format((int) $d['quantity'], 0, ',', '.') ?></td>
                            <td class="text-end text-nowrap"><?= e(format_rupiah($d['unit_price'])) ?></td>
                            <td class="text-end text-nowrap fw-semibold"><?= e(format_rupiah($d['subtotal'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="6" class="text-end">Subtotal</th>
                            <th class="text-end text-nowrap"><?= e(format_rupiah($poPrint['subtotal'])) ?></th>
                        </tr>
                        <?php if ((float) $poPrint['discount_amount'] > 0): ?>
                        <tr>
                            <th colspan="6" class="text-end">Diskon</th>
                            <th class="text-end text-nowrap text-danger">- <?= e(format_rupiah($poPrint['discount_amount'])) ?></th>
                        </tr>
                        <?php endif; ?>
                        <tr>
                            <th colspan="6" class="text-end">Pajak / PPN (<?= e(rtrim(rtrim(number_format((float) $poPrint['tax_percent'], 2, '.', ''), '0'), '.')) ?>%)</th>
                            <th class="text-end text-nowrap"><?= e(format_rupiah($poPrint['tax_amount'])) ?></th>
                        </tr>
                        <tr class="table-light">
                            <th colspan="6" class="text-end fs-6">Total Biaya Akhir</th>
                            <th class="text-end fs-6 text-primary text-nowrap"><?= e(format_rupiah($poPrint['total_amount'])) ?></th>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <?php if (!empty($poPrint['notes'])): ?>
                <div class="border rounded-3 p-3 bg-light small mb-4">
                    <strong>Catatan Pesanan:</strong> <?= e($poPrint['notes']) ?>
                </div>
            <?php endif; ?>

            <div class="row text-center mt-5 pt-3 small">
                <div class="col-4">
                    <div>Dibuat Oleh,</div>
                    <div class="text-muted">Petugas Pengadaan</div>
                    <div style="height:64px;"></div>
                    <div class="fw-semibold">( <?= e($poPrint['creator_name']) ?> )</div>
                </div>
                <div class="col-4">
                    <div>Disetujui Oleh,</div>
                    <div class="text-muted">Manajemen</div>
                    <div style="height:64px;"></div>
                    <div class="fw-semibold">( <?= $poPrint['approver_name'] ? e($poPrint['approver_name']) : '..............................' ?> )</div>
                </div>
                <div class="col-4">
                    <div>Diterima / Disepakati Oleh,</div>
                    <div class="text-muted"><?= e($poPrint['supplier_name']) ?></div>
                    <div style="height:64px;"></div>
                    <div class="fw-semibold">( <?= e($poPrint['supplier_pic']) ?> )</div>
                </div>
            </div>
        </div>
    </div>
    <?php
    require __DIR__ . '/../../layouts/footer.php';
    exit;
}

// ---- Proses Aksi POST (Create / Approve / Reject / Send / Cancel) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create') {
        if (!$canCreate) {
            flash('danger', 'Role Anda tidak memiliki izin untuk membuat Purchase Order.');
            redirect('modules/pengadaan/po.php');
        }

        try {
            $formToken = (string) ($_POST['form_token'] ?? '');
            if (!preg_match('/^[a-f0-9]{32}$/', $formToken)) {
                throw new RuntimeException('Token formulir tidak valid atau kedaluwarsa. Muat ulang halaman.');
            }

            $poDate = trim((string) ($_POST['po_date'] ?? ''));
            $dtPo   = DateTime::createFromFormat('!Y-m-d', $poDate);
            if (!$dtPo || $dtPo->format('Y-m-d') !== $poDate || $poDate > date('Y-m-d')) {
                throw new RuntimeException('Tanggal pemesanan tidak valid atau melebihi hari ini.');
            }

            $expectedDateRaw = trim((string) ($_POST['expected_date'] ?? ''));
            $expectedDate    = null;
            if ($expectedDateRaw !== '') {
                $dtExp = DateTime::createFromFormat('!Y-m-d', $expectedDateRaw);
                if (!$dtExp || $dtExp->format('Y-m-d') !== $expectedDateRaw) {
                    throw new RuntimeException('Tanggal estimasi kedatangan tidak valid.');
                }
                if ($expectedDateRaw < $poDate) {
                    throw new RuntimeException('Tanggal estimasi kedatangan tidak boleh lebih awal dari tanggal pemesanan.');
                }
                $expectedDate = $expectedDateRaw;
            }

            $supplierId = (int) ($_POST['supplier_id'] ?? 0);
            $stmtSup = $pdo->prepare('SELECT id, company_name FROM suppliers WHERE id = ? AND is_active = 1');
            $stmtSup->execute([$supplierId]);
            $supplier = $stmtSup->fetch();
            if (!$supplier) {
                throw new RuntimeException('Pemasok wajib dipilih dari daftar pemasok aktif.');
            }

            $warehouseId = (int) ($_POST['warehouse_id'] ?? 0);
            $stmtWh = $pdo->prepare('SELECT id, name FROM warehouses WHERE id = ? AND is_active = 1');
            $stmtWh->execute([$warehouseId]);
            $warehouse = $stmtWh->fetch();
            if (!$warehouse) {
                throw new RuntimeException('Gudang tujuan wajib dipilih dari daftar gudang aktif.');
            }

            $prIdRaw      = (int) ($_POST['purchase_request_id'] ?? 0);
            $paymentTerms = trim((string) ($_POST['payment_terms'] ?? ''));
            if (mb_strlen($paymentTerms) > 100) {
                throw new RuntimeException('Termin pembayaran maksimal 100 karakter.');
            }
            $notes = trim((string) ($_POST['notes'] ?? ''));
            if (mb_strlen($notes) > 2000) {
                throw new RuntimeException('Catatan PO maksimal 2000 karakter.');
            }

            $taxRaw = str_replace(',', '.', trim((string) ($_POST['tax_percent'] ?? '0')));
            if (!is_numeric($taxRaw) || (float) $taxRaw < 0 || (float) $taxRaw > 100) {
                throw new RuntimeException('Persentase pajak (PPN) harus antara 0% sampai 100%.');
            }
            $taxPercent = round((float) $taxRaw, 2);

            $discRaw = str_replace(',', '.', trim((string) ($_POST['discount_amount'] ?? '0')));
            if (!is_numeric($discRaw) || (float) $discRaw < 0) {
                throw new RuntimeException('Nominal diskon tidak valid.');
            }
            $discountAmount = round((float) $discRaw, 2);

            $rawItemIds = (array) ($_POST['item_id'] ?? []);
            $rawQtys    = (array) ($_POST['quantity'] ?? []);
            $rawPrices  = (array) ($_POST['unit_price'] ?? []);
            $rawNotes   = (array) ($_POST['item_notes'] ?? []);

            $itemRows = [];
            $subtotal = 0.00;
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
                    throw new RuntimeException('Barang "' . $itemRow['name'] . '" dipilih lebih dari sekali pada PO yang sama.');
                }

                $qty = filter_var($rawQtys[$idx] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]]);
                if ($qty === false) {
                    throw new RuntimeException('Jumlah pesanan untuk "' . $itemRow['name'] . '" harus bilangan bulat 1 s.d. 1.000.000.');
                }

                $priceRaw = str_replace(',', '.', trim((string) ($rawPrices[$idx] ?? '0')));
                if (!is_numeric($priceRaw) || (float) $priceRaw < 0) {
                    throw new RuntimeException('Harga satuan untuk "' . $itemRow['name'] . '" tidak valid.');
                }
                $unitPrice    = round((float) $priceRaw, 2);
                $lineSubtotal = round($qty * $unitPrice, 2);
                $subtotal    += $lineSubtotal;

                $itemNote = trim((string) ($rawNotes[$idx] ?? ''));
                if (mb_strlen($itemNote) > 255) {
                    throw new RuntimeException('Catatan barang maksimal 255 karakter.');
                }

                $itemRows[$itemId] = [
                    'item_id'    => (int) $itemId,
                    'quantity'   => (int) $qty,
                    'unit_price' => $unitPrice,
                    'subtotal'   => $lineSubtotal,
                    'notes'      => $itemNote !== '' ? $itemNote : null,
                ];
            }

            if (!$itemRows) {
                throw new RuntimeException('Pilih minimal satu barang untuk dipesan.');
            }
            if ($discountAmount > $subtotal) {
                throw new RuntimeException('Diskon tidak boleh melebihi subtotal pesanan.');
            }

            $dpp         = round($subtotal - $discountAmount, 2);
            $taxAmount   = round($dpp * ($taxPercent / 100), 2);
            $totalAmount = round($dpp + $taxAmount, 2);

            $pdo->beginTransaction();

            $prId = null;
            if ($prIdRaw > 0) {
                $stmtPrLock = $pdo->prepare('SELECT id, pr_no, status FROM purchase_requests WHERE id = ? FOR UPDATE');
                $stmtPrLock->execute([$prIdRaw]);
                $prRow = $stmtPrLock->fetch();
                if (!$prRow || $prRow['status'] !== 'disetujui') {
                    throw new RuntimeException('Referensi PR tidak ditemukan atau belum berstatus Disetujui.');
                }
                $prId = (int) $prRow['id'];
            }

            $poNo = generate_number('PO', 'purchase_orders', 'po_no');

            $stmtInsPo = $pdo->prepare(
                "INSERT INTO purchase_orders
                 (po_no, po_date, expected_date, purchase_request_id, supplier_id, warehouse_id,
                  subtotal, tax_percent, tax_amount, discount_amount, total_amount,
                  payment_terms, notes, status, form_token, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'menunggu', ?, ?)"
            );
            $stmtInsPo->execute([
                $poNo,
                $poDate,
                $expectedDate,
                $prId,
                $supplier['id'],
                $warehouse['id'],
                $subtotal,
                $taxPercent,
                $taxAmount,
                $discountAmount,
                $totalAmount,
                $paymentTerms !== '' ? $paymentTerms : null,
                $notes !== '' ? $notes : null,
                $formToken,
                (int) $me['id'],
            ]);
            $newPoId = (int) $pdo->lastInsertId();

            $stmtInsDetail = $pdo->prepare(
                'INSERT INTO purchase_order_details (purchase_order_id, item_id, quantity, received_quantity, unit_price, subtotal, notes)
                 VALUES (?, ?, ?, 0, ?, ?, ?)'
            );
            foreach ($itemRows as $row) {
                $stmtInsDetail->execute([
                    $newPoId,
                    $row['item_id'],
                    $row['quantity'],
                    $row['unit_price'],
                    $row['subtotal'],
                    $row['notes'],
                ]);
            }

            if ($prId !== null) {
                $pdo->prepare("UPDATE purchase_requests SET status = 'diproses_po' WHERE id = ?")->execute([$prId]);
            }

            log_activity('create', 'pengadaan', "Membuat Purchase Order {$poNo} ke {$supplier['company_name']}", 'purchase_orders', $newPoId);
            notify_role(
                ROLE_MANAJEMEN,
                'pengadaan',
                'PO menunggu persetujuan',
                "{$poNo} ke {$supplier['company_name']} menunggu persetujuan.",
                'modules/pengadaan/po.php?status=menunggu'
            );

            $pdo->commit();
            flash('success', "Purchase Order {$poNo} berhasil dibuat dan menunggu persetujuan.");
            redirect('modules/pengadaan/po.php');
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ((int) ($ex->errorInfo[1] ?? 0) === 1062 && str_contains($ex->getMessage(), 'uq_po_token')) {
                flash('warning', 'Purchase Order ini sudah tersimpan sebelumnya.');
                redirect('modules/pengadaan/po.php');
            }
            error_log('PO create error: ' . $ex->getMessage());
            flash('danger', 'Gagal menyimpan Purchase Order. Silakan coba lagi.');
            redirect('modules/pengadaan/po.php?new=1');
        } catch (RuntimeException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash('danger', $ex->getMessage());
            redirect('modules/pengadaan/po.php?new=1');
        }
    } elseif (in_array($action, ['approve', 'reject', 'send_supplier', 'cancel'], true)) {
        $poId = (int) ($_POST['po_id'] ?? 0);

        try {
            if ($poId <= 0) {
                throw new RuntimeException('Data Purchase Order tidak valid.');
            }

            $pdo->beginTransaction();
            $stmtLock = $pdo->prepare(
                'SELECT id, po_no, status, purchase_request_id, created_by
                 FROM purchase_orders
                 WHERE id = ?
                 FOR UPDATE'
            );
            $stmtLock->execute([$poId]);
            $po = $stmtLock->fetch();
            if (!$po) {
                throw new RuntimeException('Purchase Order tidak ditemukan.');
            }

            $poNo = $po['po_no'];

            if ($action === 'approve') {
                if (!$canApprove) {
                    throw new RuntimeException('Role Anda tidak memiliki izin untuk menyetujui Purchase Order.');
                }
                if ($po['status'] !== 'menunggu') {
                    throw new RuntimeException("Status PO {$poNo} sudah berubah dan tidak dapat disetujui.");
                }
                $pdo->prepare(
                    "UPDATE purchase_orders
                     SET status = 'disetujui', approved_by = ?, approved_at = NOW(), reject_reason = NULL
                     WHERE id = ?"
                )->execute([(int) $me['id'], $poId]);

                log_activity('approve', 'pengadaan', "Menyetujui Purchase Order {$poNo}", 'purchase_orders', $poId);
                notify_user(
                    (int) $po['created_by'],
                    'pengadaan',
                    'Purchase Order disetujui',
                    "{$poNo} telah disetujui dan siap dikirim ke pemasok.",
                    'modules/pengadaan/po.php?q=' . urlencode($poNo)
                );
                flash('success', "Purchase Order {$poNo} berhasil disetujui.");
            } elseif ($action === 'reject') {
                if (!$canApprove) {
                    throw new RuntimeException('Role Anda tidak memiliki izin untuk menolak Purchase Order.');
                }
                if ($po['status'] !== 'menunggu') {
                    throw new RuntimeException("Status PO {$poNo} sudah berubah dan tidak dapat ditolak.");
                }
                $rejectReason = trim((string) ($_POST['reject_reason'] ?? ''));
                if ($rejectReason === '' || mb_strlen($rejectReason) > 255) {
                    throw new RuntimeException('Alasan penolakan wajib diisi (maks. 255 karakter).');
                }
                $pdo->prepare(
                    "UPDATE purchase_orders
                     SET status = 'ditolak', approved_by = ?, approved_at = NOW(), reject_reason = ?
                     WHERE id = ?"
                )->execute([(int) $me['id'], $rejectReason, $poId]);

                log_activity('reject', 'pengadaan', "Menolak Purchase Order {$poNo}: {$rejectReason}", 'purchase_orders', $poId);
                notify_user(
                    (int) $po['created_by'],
                    'pengadaan',
                    'Purchase Order ditolak',
                    "{$poNo} ditolak: {$rejectReason}",
                    'modules/pengadaan/po.php?q=' . urlencode($poNo)
                );
                flash('warning', "Purchase Order {$poNo} telah ditolak.");
            } elseif ($action === 'send_supplier') {
                if (!$canCreate) {
                    throw new RuntimeException('Role Anda tidak memiliki izin untuk mengirim PO ke pemasok.');
                }
                if ($po['status'] !== 'disetujui') {
                    throw new RuntimeException("Hanya PO berstatus Disetujui yang dapat dikirim ke pemasok.");
                }
                $pdo->prepare("UPDATE purchase_orders SET status = 'dikirim' WHERE id = ?")->execute([$poId]);
                log_activity('update', 'pengadaan', "Mengirim Purchase Order {$poNo} ke pemasok", 'purchase_orders', $poId);
                flash('success', "Status {$poNo} diperbarui menjadi Dikirim ke Pemasok.");
            } elseif ($action === 'cancel') {
                if (!($canCreate || $canApprove)) {
                    throw new RuntimeException('Role Anda tidak memiliki izin untuk membatalkan PO.');
                }
                if (!in_array($po['status'], ['draft', 'menunggu', 'disetujui'], true)) {
                    throw new RuntimeException("PO {$poNo} sudah diproses/dikirim dan tidak dapat dibatalkan.");
                }
                $pdo->prepare("UPDATE purchase_orders SET status = 'dibatalkan' WHERE id = ?")->execute([$poId]);

                if (!empty($po['purchase_request_id'])) {
                    $stmtOther = $pdo->prepare(
                        "SELECT COUNT(*) FROM purchase_orders
                         WHERE purchase_request_id = ? AND id <> ? AND status NOT IN ('ditolak', 'dibatalkan')"
                    );
                    $stmtOther->execute([(int) $po['purchase_request_id'], $poId]);
                    if ((int) $stmtOther->fetchColumn() === 0) {
                        $pdo->prepare("UPDATE purchase_requests SET status = 'disetujui' WHERE id = ? AND status = 'diproses_po'")
                            ->execute([(int) $po['purchase_request_id']]);
                    }
                }

                log_activity('cancel', 'pengadaan', "Membatalkan Purchase Order {$poNo}", 'purchase_orders', $poId);
                flash('warning', "Purchase Order {$poNo} telah dibatalkan.");
            }

            $pdo->commit();
        } catch (Exception $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('PO action error: ' . $ex->getMessage());
            flash('danger', $ex instanceof PDOException ? 'Gagal memproses perubahan status PO.' : $ex->getMessage());
        }

        redirect('modules/pengadaan/po.php');
    }
}

// ---- Data Master & Referensi PR untuk Formulir ----
$suppliers = $pdo->query(
    'SELECT id, supplier_code, company_name, address, phone, email, contact_person, is_active
     FROM suppliers
     ORDER BY is_active DESC, company_name ASC'
)->fetchAll();

$activeSuppliers = array_values(array_filter($suppliers, static fn(array $s): bool => (int) $s['is_active'] === 1));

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

$approvedPrs = $pdo->query(
    "SELECT pr.id, pr.pr_no, pr.pr_date, pr.warehouse_id, pr.notes,
            COALESCE(hu.unit_name, '-') AS unit_name
     FROM purchase_requests pr
     LEFT JOIN hospital_units hu ON hu.id = pr.hospital_unit_id
     WHERE pr.status = 'disetujui'
     ORDER BY pr.id DESC"
)->fetchAll();

$approvedPrMap = [];
if ($approvedPrs) {
    $prIds = array_map(static fn(array $r): int => (int) $r['id'], $approvedPrs);
    $marks = implode(',', array_fill(0, count($prIds), '?'));
    $stmtPrDet = $pdo->prepare(
        "SELECT d.purchase_request_id, d.item_id, d.quantity, d.estimated_price, d.notes
         FROM purchase_request_details d
         JOIN items i ON i.id = d.item_id AND i.is_active = 1
         WHERE d.purchase_request_id IN ({$marks})
         ORDER BY d.id ASC"
    );
    $stmtPrDet->execute($prIds);
    $prItemsByPr = [];
    foreach ($stmtPrDet->fetchAll() as $d) {
        $prItemsByPr[(int) $d['purchase_request_id']][] = [
            'item_id'         => (int) $d['item_id'],
            'quantity'        => (int) $d['quantity'],
            'estimated_price' => (float) $d['estimated_price'],
            'notes'           => $d['notes'] ?? '',
        ];
    }
    foreach ($approvedPrs as $pr) {
        $pid = (int) $pr['id'];
        $approvedPrMap[$pid] = [
            'id'           => $pid,
            'pr_no'        => $pr['pr_no'],
            'warehouse_id' => $pr['warehouse_id'] ? (string) $pr['warehouse_id'] : '',
            'notes'        => $pr['notes'] ?? '',
            'items'        => $prItemsByPr[$pid] ?? [],
        ];
    }
}

// ---- Data Profil & Riwayat Pemasok (untuk Modal) ----
$supplierStatsRows = $pdo->query(
    "SELECT s.id, s.supplier_code, s.company_name, s.address, s.phone, s.email, s.contact_person, s.is_active,
            COUNT(po.id) AS total_po_all,
            COALESCE(SUM(CASE WHEN po.status NOT IN ('ditolak', 'dibatalkan') THEN 1 ELSE 0 END), 0) AS total_po_valid,
            COALESCE(SUM(CASE WHEN po.status NOT IN ('ditolak', 'dibatalkan') THEN po.total_amount ELSE 0 END), 0) AS total_spend,
            MAX(po.po_date) AS last_po_date
     FROM suppliers s
     LEFT JOIN purchase_orders po ON po.supplier_id = s.id
     GROUP BY s.id
     ORDER BY s.company_name ASC"
)->fetchAll();

$supplierPoRows = $pdo->query(
    "SELECT po.id, po.po_no, po.po_date, po.total_amount, po.status, po.supplier_id,
            w.name AS warehouse_name
     FROM purchase_orders po
     JOIN warehouses w ON w.id = po.warehouse_id
     ORDER BY po.po_date DESC, po.id DESC"
)->fetchAll();

$poHistoryBySupplier = [];
foreach ($supplierPoRows as $spo) {
    $sid = (int) $spo['supplier_id'];
    $poHistoryBySupplier[$sid][] = [
        'id'             => (int) $spo['id'],
        'po_no'          => $spo['po_no'],
        'po_date'        => format_tanggal($spo['po_date']),
        'warehouse_name' => $spo['warehouse_name'],
        'total_amount'   => (float) $spo['total_amount'],
        'status'         => $spo['status'],
        'status_label'   => $statuses[$spo['status']] ?? ucfirst($spo['status']),
        'print_url'      => url('modules/pengadaan/po.php?print=' . (int) $spo['id']),
    ];
}

$supplierPanelData = [];
foreach ($supplierStatsRows as $st) {
    $sid = (int) $st['id'];
    $supplierPanelData[$sid] = [
        'id'             => $sid,
        'supplier_code'  => $st['supplier_code'],
        'company_name'   => $st['company_name'],
        'address'        => $st['address'],
        'phone'          => $st['phone'],
        'email'          => $st['email'] ?: '-',
        'contact_person' => $st['contact_person'],
        'is_active'      => (int) $st['is_active'] === 1,
        'total_po_valid' => (int) $st['total_po_valid'],
        'total_po_all'   => (int) $st['total_po_all'],
        'total_spend'    => (float) $st['total_spend'],
        'last_po_date'   => $st['last_po_date'] ? format_tanggal($st['last_po_date']) : '-',
        'history'        => $poHistoryBySupplier[$sid] ?? [],
    ];
}

// ---- Filter, Pencarian, dan Pagination Daftar PO ----
$q              = trim((string) ($_GET['q'] ?? ''));
$statusFilter   = (string) ($_GET['status'] ?? '');
$supplierFilter = (int) ($_GET['supplier_id'] ?? 0);
$openNewForm    = $canCreate && (($_GET['new'] ?? '') === '1');

$whereParts = ['1=1'];
$params     = [];

if ($statusFilter !== '' && array_key_exists($statusFilter, $statuses)) {
    $whereParts[] = 'po.status = ?';
    $params[]     = $statusFilter;
}
if ($supplierFilter > 0) {
    $whereParts[] = 'po.supplier_id = ?';
    $params[]     = $supplierFilter;
}
if ($q !== '') {
    $like         = '%' . $q . '%';
    $whereParts[] = '(po.po_no LIKE ? OR pr.pr_no LIKE ? OR s.company_name LIKE ? OR w.name LIKE ?)';
    $params[]     = $like;
    $params[]     = $like;
    $params[]     = $like;
    $params[]     = $like;
}

$whereSql = implode(' AND ', $whereParts);

$stmtCount = $pdo->prepare(
    "SELECT COUNT(*)
     FROM purchase_orders po
     LEFT JOIN purchase_requests pr ON pr.id = po.purchase_request_id
     JOIN suppliers s ON s.id = po.supplier_id
     JOIN warehouses w ON w.id = po.warehouse_id
     WHERE {$whereSql}"
);
$stmtCount->execute($params);
$total   = (int) $stmtCount->fetchColumn();
$perPage = 10;
$pages   = max(1, (int) ceil($total / $perPage));
$page    = min(max(1, (int) ($_GET['page'] ?? 1)), $pages);
$offset  = ($page - 1) * $perPage;

$stmtList = $pdo->prepare(
    "SELECT po.*,
            pr.pr_no,
            s.supplier_code, s.company_name AS supplier_name,
            w.name AS warehouse_name,
            u.name AS creator_name,
            a.name AS approver_name,
            COALESCE(agg.item_count, 0) AS item_count,
            COALESCE(agg.total_qty, 0) AS total_qty
     FROM purchase_orders po
     LEFT JOIN purchase_requests pr ON pr.id = po.purchase_request_id
     JOIN suppliers s ON s.id = po.supplier_id
     JOIN warehouses w ON w.id = po.warehouse_id
     JOIN users u ON u.id = po.created_by
     LEFT JOIN users a ON a.id = po.approved_by
     LEFT JOIN (
         SELECT purchase_order_id, COUNT(*) AS item_count, SUM(quantity) AS total_qty
         FROM purchase_order_details
         GROUP BY purchase_order_id
     ) agg ON agg.purchase_order_id = po.id
     WHERE {$whereSql}
     ORDER BY po.id DESC
     LIMIT {$perPage} OFFSET {$offset}"
);
$stmtList->execute($params);
$rows = $stmtList->fetchAll();

// Ambil detail barang untuk PO di halaman aktif (untuk Modal Detail PO)
$detailsByPo = [];
if ($rows) {
    $poIds = array_map(static fn(array $r): int => (int) $r['id'], $rows);
    $marks = implode(',', array_fill(0, count($poIds), '?'));
    $stmtDetails = $pdo->prepare(
        "SELECT d.purchase_order_id, d.quantity, d.received_quantity, d.unit_price, d.subtotal, d.notes,
                i.item_code, i.name AS item_name, um.name AS unit_name
         FROM purchase_order_details d
         JOIN items i ON i.id = d.item_id
         JOIN units_of_measure um ON um.id = i.unit_id
         WHERE d.purchase_order_id IN ({$marks})
         ORDER BY d.id ASC"
    );
    $stmtDetails->execute($poIds);
    foreach ($stmtDetails->fetchAll() as $d) {
        $detailsByPo[(int) $d['purchase_order_id']][] = [
            'item_code'         => $d['item_code'],
            'item_name'         => $d['item_name'],
            'unit_name'         => $d['unit_name'],
            'quantity'          => (int) $d['quantity'],
            'received_quantity' => (int) $d['received_quantity'],
            'unit_price'        => (float) $d['unit_price'],
            'subtotal'          => (float) $d['subtotal'],
            'notes'             => $d['notes'] ?? '',
        ];
    }
}

$poModalPayload = [];
foreach ($rows as $r) {
    $id = (int) $r['id'];
    $poModalPayload[$id] = [
        'id'              => $id,
        'po_no'           => $r['po_no'],
        'po_date'         => format_tanggal($r['po_date']),
        'expected_date'   => $r['expected_date'] ? format_tanggal($r['expected_date']) : '-',
        'pr_no'           => $r['pr_no'] ?: 'PO Langsung',
        'supplier_name'   => $r['supplier_name'] . ' (' . $r['supplier_code'] . ')',
        'warehouse_name'  => $r['warehouse_name'],
        'payment_terms'   => $r['payment_terms'] ?: '-',
        'status_label'    => $statuses[$r['status']] ?? ucfirst($r['status']),
        'creator_name'    => $r['creator_name'],
        'approver_name'   => $r['approver_name'] ?: '-',
        'approved_at'     => $r['approved_at'] ? format_tanggal($r['approved_at'], true) : '-',
        'reject_reason'   => $r['reject_reason'] ?: '',
        'notes'           => $r['notes'] ?: '-',
        'subtotal'        => (float) $r['subtotal'],
        'discount_amount' => (float) $r['discount_amount'],
        'tax_percent'     => (float) $r['tax_percent'],
        'tax_amount'      => (float) $r['tax_amount'],
        'total_amount'    => (float) $r['total_amount'],
        'print_url'       => url('modules/pengadaan/po.php?print=' . $id),
        'items'           => $detailsByPo[$id] ?? [],
    ];
}

// Preview nomor PO berikutnya
$poHead    = 'PO-' . date('Ym') . '-';
$stmtNext  = $pdo->prepare('SELECT po_no FROM purchase_orders WHERE po_no LIKE ? ORDER BY LENGTH(po_no) DESC, po_no DESC LIMIT 1');
$stmtNext->execute([$poHead . '%']);
$lastPoNo  = (string) $stmtNext->fetchColumn();
$nextSeq   = preg_match('/(\d+)$/', $lastPoNo, $m) ? ((int) $m[1]) + 1 : 1;
$poPreview = $poHead . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);

$pageTitle = 'Purchase Order (PO)';
require __DIR__ . '/../../layouts/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
        <h4 class="mb-1">Purchase Order (PO) &amp; Informasi Pemasok</h4>
        <p class="text-muted mb-0">Kelola surat pesanan pembelian ke pemasok, persetujuan, profil pemasok, dan cetak PO.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(url('modules/pengadaan/index.php')) ?>" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i>Ringkasan
        </a>
        <button type="button" class="btn btn-outline-primary" id="btnOpenSupplierPanel">
            <i class="bi bi-building me-1"></i>Profil &amp; Riwayat Pemasok
        </button>
        <?php if ($canCreate): ?>
            <button type="button" class="btn btn-primary" data-bs-toggle="collapse" data-bs-target="#collapseFormPo"
                    aria-expanded="<?= $openNewForm ? 'true' : 'false' ?>" aria-controls="collapseFormPo">
                <i class="bi bi-plus-lg me-1"></i>Buat PO Baru
            </button>
        <?php endif; ?>
    </div>
</div>

<?php if ($canCreate): ?>
<div class="collapse <?= $openNewForm ? 'show' : '' ?> mb-4" id="collapseFormPo">
    <div class="card border-primary-subtle">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <span><i class="bi bi-receipt me-2 text-primary"></i>Formulir Pembuatan Purchase Order</span>
            <span class="badge text-bg-light border">Perkiraan No. PO: <code><?= e($poPreview) ?></code></span>
        </div>
        <div class="card-body">
            <form method="post" action="<?= e(url('modules/pengadaan/po.php')) ?>" id="formCreatePo">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create">
                <input type="hidden" name="form_token" value="<?= e(bin2hex(random_bytes(16))) ?>">

                <div class="row g-3 mb-3">
                    <div class="col-md-3">
                        <label class="form-label">Nomor PO (Otomatis)</label>
                        <input type="text" class="form-control bg-light" value="<?= e($poPreview) ?>" readonly>
                        <div class="form-text">Digenerate otomatis &amp; unik saat disimpan.</div>
                    </div>
                    <div class="col-md-3">
                        <label for="po_date" class="form-label">Tanggal Pemesanan *</label>
                        <input type="date" id="po_date" name="po_date" class="form-control"
                               value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-md-3">
                        <label for="expected_date" class="form-label">Estimasi Kedatangan</label>
                        <input type="date" id="expected_date" name="expected_date" class="form-control" min="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-3">
                        <label for="payment_terms" class="form-label">Termin Pembayaran</label>
                        <input type="text" id="payment_terms" name="payment_terms" class="form-control"
                               maxlength="100" placeholder="Contoh: Net 30 / COD" value="Net 30">
                    </div>

                    <div class="col-md-4">
                        <label for="purchase_request_id" class="form-label">Referensi Purchase Request (Opsional)</label>
                        <select id="purchase_request_id" name="purchase_request_id" class="form-select">
                            <option value="">-- PO Langsung (Tanpa PR) --</option>
                            <?php foreach ($approvedPrs as $apr): ?>
                                <option value="<?= (int) $apr['id'] ?>">
                                    <?= e($apr['pr_no'] . ' - ' . $apr['unit_name'] . ' (' . format_tanggal($apr['pr_date']) . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Pilih PR berstatus Disetujui untuk mengisi barang otomatis.</div>
                    </div>

                    <div class="col-md-4">
                        <label for="supplier_id" class="form-label">Pemasok *</label>
                        <select id="supplier_id" name="supplier_id" class="form-select" required>
                            <option value="">-- Pilih Pemasok Aktif --</option>
                            <?php foreach ($activeSuppliers as $sup): ?>
                                <option value="<?= (int) $sup['id'] ?>">
                                    <?= e($sup['supplier_code'] . ' - ' . $sup['company_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label for="warehouse_id" class="form-label">Gudang Tujuan *</label>
                        <select id="warehouse_id" name="warehouse_id" class="form-select" required>
                            <option value="">-- Pilih Gudang Tujuan --</option>
                            <?php foreach ($warehouses as $w): ?>
                                <option value="<?= (int) $w['id'] ?>">
                                    <?= e($w['warehouse_code'] . ' - ' . $w['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="border rounded-3 p-3 bg-light-subtle mb-3">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                        <span class="fw-semibold"><i class="bi bi-box-seam me-1"></i>Rincian Barang Pesanan *</span>
                        <button type="button" class="btn btn-sm btn-outline-primary" id="btnAddPoItem">
                            <i class="bi bi-plus-lg me-1"></i>Tambah Baris Barang
                        </button>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-bordered bg-white align-middle mb-0" id="poItemsTable">
                            <thead>
                                <tr>
                                    <th style="min-width:250px;">Barang</th>
                                    <th style="width:110px;">Jumlah</th>
                                    <th style="width:170px;">Harga Satuan (Rp)</th>
                                    <th style="width:160px;" class="text-end">Subtotal</th>
                                    <th style="min-width:150px;">Catatan</th>
                                    <th style="width:54px;" class="text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="poItemsBody">
                                <tr class="po-item-row">
                                    <td>
                                        <select name="item_id[]" class="form-select form-select-sm po-item-select" required>
                                            <option value="">-- Pilih Barang --</option>
                                            <?php foreach ($items as $it): ?>
                                                <option value="<?= (int) $it['id'] ?>"
                                                        data-price="<?= e((string) $it['unit_price']) ?>">
                                                    <?= e($it['item_code'] . ' - ' . $it['name'] . ' (' . $it['unit_name'] . ')') ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td>
                                        <input type="number" name="quantity[]" class="form-control form-control-sm text-end po-qty"
                                               min="1" max="1000000" value="1" required>
                                    </td>
                                    <td>
                                        <input type="number" name="unit_price[]" class="form-control form-control-sm text-end po-price"
                                               min="0" step="0.01" value="0" required>
                                    </td>
                                    <td class="text-end text-nowrap fw-semibold po-row-subtotal">Rp 0</td>
                                    <td>
                                        <input type="text" name="item_notes[]" class="form-control form-control-sm po-item-note"
                                               maxlength="255" placeholder="Opsional">
                                    </td>
                                    <td class="text-center">
                                        <button type="button" class="btn btn-sm btn-outline-danger po-remove-row" title="Hapus baris">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="row g-3 mt-2 align-items-end">
                        <div class="col-md-5">
                            <label for="po_notes" class="form-label">Catatan PO</label>
                            <textarea id="po_notes" name="notes" class="form-control" rows="3" maxlength="2000"
                                      placeholder="Instruksi pengiriman, syarat kualitas, atau catatan tambahan..."></textarea>
                        </div>
                        <div class="col-md-7">
                            <div class="border rounded-3 bg-white p-3">
                                <div class="row g-2 align-items-center mb-2">
                                    <div class="col-6 text-muted">Subtotal Barang</div>
                                    <div class="col-6 text-end fw-semibold" id="poSubtotalText">Rp 0</div>
                                </div>
                                <div class="row g-2 align-items-center mb-2">
                                    <div class="col-6">
                                        <label for="discount_amount" class="col-form-label col-form-label-sm text-muted">Diskon (Rp)</label>
                                    </div>
                                    <div class="col-6">
                                        <input type="number" id="discount_amount" name="discount_amount"
                                               class="form-control form-control-sm text-end" min="0" step="0.01" value="0">
                                    </div>
                                </div>
                                <div class="row g-2 align-items-center mb-2">
                                    <div class="col-6">
                                        <label for="tax_percent" class="col-form-label col-form-label-sm text-muted">PPN (%)</label>
                                    </div>
                                    <div class="col-6">
                                        <div class="input-group input-group-sm">
                                            <input type="number" id="tax_percent" name="tax_percent"
                                                   class="form-control text-end" min="0" max="100" step="0.01" value="11">
                                            <button type="button" class="btn btn-outline-secondary tax-preset" data-tax="0">0%</button>
                                            <button type="button" class="btn btn-outline-secondary tax-preset" data-tax="11">11%</button>
                                        </div>
                                    </div>
                                </div>
                                <div class="row g-2 align-items-center mb-2">
                                    <div class="col-6 text-muted">Nominal Pajak</div>
                                    <div class="col-6 text-end fw-semibold" id="poTaxText">Rp 0</div>
                                </div>
                                <div class="row g-2 align-items-center border-top pt-2 mt-1">
                                    <div class="col-6 fw-bold">Total Akhir</div>
                                    <div class="col-6 text-end fw-bold fs-5 text-primary" id="poGrandTotalText">Rp 0</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="d-flex flex-wrap gap-2">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-save me-1"></i>Simpan Purchase Order
                    </button>
                    <button type="button" class="btn btn-light" data-bs-toggle="collapse" data-bs-target="#collapseFormPo">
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
        <span>Daftar Purchase Order <span class="badge text-bg-light ms-1"><?= number_format($total, 0, ',', '.') ?></span></span>
    </div>
    <div class="card-body border-bottom">
        <form method="get" action="<?= e(url('modules/pengadaan/po.php')) ?>" class="row g-2 align-items-center">
            <div class="col-md-4">
                <input type="text" name="q" class="form-control" value="<?= e($q) ?>"
                       placeholder="Cari no. PO, no. PR, pemasok, gudang...">
            </div>
            <div class="col-md-3">
                <select name="status" class="form-select">
                    <option value="">Semua Status</option>
                    <?php foreach ($statuses as $sKey => $sLabel): ?>
                        <option value="<?= e($sKey) ?>" <?= $statusFilter === $sKey ? 'selected' : '' ?>><?= e($sLabel) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <select name="supplier_id" class="form-select">
                    <option value="">Semua Pemasok</option>
                    <?php foreach ($suppliers as $sup): ?>
                        <option value="<?= (int) $sup['id'] ?>" <?= $supplierFilter === (int) $sup['id'] ? 'selected' : '' ?>>
                            <?= e($sup['company_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-outline-primary flex-grow-1">
                    <i class="bi bi-search me-1"></i>Filter
                </button>
                <?php if ($q !== '' || $statusFilter !== '' || $supplierFilter > 0): ?>
                    <a href="<?= e(url('modules/pengadaan/po.php')) ?>" class="btn btn-light">Reset</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>No. PO</th>
                    <th>Tanggal</th>
                    <th>Pemasok</th>
                    <th>Gudang Tujuan</th>
                    <th class="text-center">Item</th>
                    <th class="text-end">Total Biaya</th>
                    <th>Status</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr>
                    <td colspan="8" class="text-center text-muted py-4">Belum ada data Purchase Order yang sesuai.</td>
                </tr>
            <?php endif; ?>
            <?php foreach ($rows as $r): ?>
                <?php $poId = (int) $r['id']; ?>
                <tr>
                    <td class="text-nowrap">
                        <code><?= e($r['po_no']) ?></code>
                        <?php if (!empty($r['pr_no'])): ?>
                            <div class="small text-muted">Ref: <?= e($r['pr_no']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="text-nowrap">
                        <div><?= e(format_tanggal($r['po_date'])) ?></div>
                        <?php if (!empty($r['expected_date'])): ?>
                            <div class="small text-muted">Est: <?= e(format_tanggal($r['expected_date'])) ?></div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <button type="button" class="btn btn-link p-0 text-start text-decoration-none fw-semibold btn-supplier-profile"
                                data-supplier-id="<?= (int) $r['supplier_id'] ?>" title="Lihat Profil &amp; Riwayat Pemasok">
                            <?= e($r['supplier_name']) ?>
                        </button>
                        <div class="small text-muted"><?= e($r['supplier_code']) ?></div>
                    </td>
                    <td><?= e($r['warehouse_name']) ?></td>
                    <td class="text-center text-nowrap"><?= (int) $r['item_count'] ?> brg (<?= (int) $r['total_qty'] ?>)</td>
                    <td class="text-end text-nowrap">
                        <div class="fw-semibold"><?= e(format_rupiah($r['total_amount'])) ?></div>
                        <?php if ((float) $r['tax_percent'] > 0): ?>
                            <div class="small text-muted">Termasuk PPN <?= e(rtrim(rtrim(number_format((float) $r['tax_percent'], 2, '.', ''), '0'), '.')) ?>%</div>
                        <?php endif; ?>
                    </td>
                    <td class="text-nowrap">
                        <?= $statusBadge($r['status']) ?>
                        <?php if ($r['status'] === 'ditolak' && !empty($r['reject_reason'])): ?>
                            <div class="small text-danger mt-1"><?= e($r['reject_reason']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                            <button type="button" class="btn btn-sm btn-outline-primary btn-po-detail"
                                    data-po-id="<?= $poId ?>" title="Lihat Detail PO">
                                <i class="bi bi-eye"></i>
                            </button>

                            <a href="<?= e(url('modules/pengadaan/po.php?print=' . $poId)) ?>"
                               class="btn btn-sm btn-outline-secondary" title="Cetak Dokumen PO">
                                <i class="bi bi-printer"></i> Cetak
                            </a>

                            <?php if ($canApprove && $r['status'] === 'menunggu'): ?>
                                <form method="post" action="<?= e(url('modules/pengadaan/po.php')) ?>" class="d-inline"
                                      data-confirm="Setujui Purchase Order <?= e($r['po_no']) ?> untuk <?= e($r['supplier_name']) ?>?"
                                      data-confirm-title="Setujui Purchase Order?"
                                      data-confirm-ok="Ya, Setujui"
                                      data-confirm-variant="success">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="approve">
                                    <input type="hidden" name="po_id" value="<?= $poId ?>">
                                    <button type="submit" class="btn btn-sm btn-success" title="Setujui PO">
                                        <i class="bi bi-check-lg"></i> Setujui
                                    </button>
                                </form>

                                <button type="button" class="btn btn-sm btn-outline-danger btn-po-reject"
                                        data-po-id="<?= $poId ?>"
                                        data-po-no="<?= e($r['po_no']) ?>"
                                        title="Tolak PO">
                                    <i class="bi bi-x-lg"></i> Tolak
                                </button>
                            <?php endif; ?>

                            <?php if ($canCreate && $r['status'] === 'disetujui'): ?>
                                <form method="post" action="<?= e(url('modules/pengadaan/po.php')) ?>" class="d-inline"
                                      data-confirm="Tandai <?= e($r['po_no']) ?> sudah dikirim ke pemasok <?= e($r['supplier_name']) ?>?"
                                      data-confirm-title="Kirim ke Pemasok?"
                                      data-confirm-ok="Ya, Kirim"
                                      data-confirm-variant="primary">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="send_supplier">
                                    <input type="hidden" name="po_id" value="<?= $poId ?>">
                                    <button type="submit" class="btn btn-sm btn-primary" title="Kirim PO ke Pemasok">
                                        <i class="bi bi-send"></i> Kirim
                                    </button>
                                </form>
                            <?php endif; ?>

                            <?php if (($canCreate || $canApprove) && in_array($r['status'], ['draft', 'menunggu', 'disetujui'], true)): ?>
                                <form method="post" action="<?= e(url('modules/pengadaan/po.php')) ?>" class="d-inline"
                                      data-confirm="Purchase Order <?= e($r['po_no']) ?> akan dibatalkan."
                                      data-confirm-title="Batalkan Purchase Order?"
                                      data-confirm-ok="Batalkan PO"
                                      data-confirm-variant="warning">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="cancel">
                                    <input type="hidden" name="po_id" value="<?= $poId ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-warning" title="Batalkan PO">
                                        <i class="bi bi-slash-circle"></i>
                                    </button>
                                </form>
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
            <nav aria-label="Navigasi halaman Purchase Order">
                <ul class="pagination pagination-sm mb-0">
                    <?php
                    $buildPageUrl = static function (int $p): string {
                        return url('modules/pengadaan/po.php?' . http_build_query(array_merge($_GET, ['page' => $p])));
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

<!-- Modal Detail Purchase Order -->
<div class="modal fade" id="modalPoDetail" tabindex="-1" aria-labelledby="modalPoDetailLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalPoDetailLabel">Detail Purchase Order</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2 mb-3 small">
                    <div class="col-md-6">
                        <div><span class="text-muted">No. PO:</span> <code id="detPoNo">-</code></div>
                        <div><span class="text-muted">Tanggal PO:</span> <strong id="detPoDate">-</strong></div>
                        <div><span class="text-muted">Est. Kedatangan:</span> <strong id="detPoExpected">-</strong></div>
                        <div><span class="text-muted">Referensi PR:</span> <strong id="detPoPr">-</strong></div>
                        <div><span class="text-muted">Termin:</span> <strong id="detPoTerms">-</strong></div>
                    </div>
                    <div class="col-md-6">
                        <div><span class="text-muted">Pemasok:</span> <strong id="detPoSupplier">-</strong></div>
                        <div><span class="text-muted">Gudang Tujuan:</span> <strong id="detPoWarehouse">-</strong></div>
                        <div><span class="text-muted">Status:</span> <strong id="detPoStatus">-</strong></div>
                        <div><span class="text-muted">Dibuat oleh:</span> <strong id="detPoCreator">-</strong></div>
                        <div><span class="text-muted">Disetujui oleh:</span> <strong id="detPoApprover">-</strong> (<span id="detPoApprovedAt">-</span>)</div>
                    </div>
                    <div class="col-12 mt-2">
                        <div class="p-2 rounded bg-light border">
                            <span class="text-muted">Catatan:</span> <span id="detPoNotes">-</span>
                        </div>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Kode</th>
                                <th>Nama Barang</th>
                                <th class="text-end">Dipesan</th>
                                <th class="text-end">Diterima</th>
                                <th class="text-end">Harga Satuan</th>
                                <th class="text-end">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody id="detPoItemsBody"></tbody>
                        <tfoot>
                            <tr>
                                <th colspan="5" class="text-end">Subtotal</th>
                                <th class="text-end text-nowrap" id="detPoSubtotal">Rp 0</th>
                            </tr>
                            <tr>
                                <th colspan="5" class="text-end">Diskon</th>
                                <th class="text-end text-nowrap text-danger" id="detPoDiscount">Rp 0</th>
                            </tr>
                            <tr>
                                <th colspan="5" class="text-end" id="detPoTaxLabel">PPN</th>
                                <th class="text-end text-nowrap" id="detPoTax">Rp 0</th>
                            </tr>
                            <tr class="table-light">
                                <th colspan="5" class="text-end">Total Akhir</th>
                                <th class="text-end text-primary text-nowrap" id="detPoGrandTotal">Rp 0</th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <a href="#" id="detPoPrintBtn" class="btn btn-outline-secondary">
                    <i class="bi bi-printer me-1"></i>Cetak Dokumen PO
                </a>
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Profil & Riwayat Pemasok -->
<div class="modal fade" id="modalSupplierProfile" tabindex="-1" aria-labelledby="modalSupplierProfileLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalSupplierProfileLabel">
                    <i class="bi bi-building me-2 text-primary"></i>Profil &amp; Riwayat Pemasok
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 align-items-end mb-3">
                    <div class="col-md-6">
                        <label for="supplierProfileSelect" class="form-label">Pilih Pemasok</label>
                        <select id="supplierProfileSelect" class="form-select">
                            <?php foreach ($supplierStatsRows as $st): ?>
                                <option value="<?= (int) $st['id'] ?>">
                                    <?= e($st['supplier_code'] . ' - ' . $st['company_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6 text-md-end">
                        <span class="badge text-bg-light border" id="supStatusBadge">-</span>
                    </div>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-lg-7">
                        <div class="border rounded-3 p-3 h-100 bg-light-subtle">
                            <h6 class="mb-2" id="supCompanyName">-</h6>
                            <div class="small mb-1"><i class="bi bi-geo-alt me-2 text-muted"></i><span id="supAddress">-</span></div>
                            <div class="small mb-1"><i class="bi bi-telephone me-2 text-muted"></i><span id="supPhone">-</span></div>
                            <div class="small mb-1"><i class="bi bi-envelope me-2 text-muted"></i><span id="supEmail">-</span></div>
                            <div class="small"><i class="bi bi-person me-2 text-muted"></i>Kontak Person: <strong id="supPic">-</strong></div>
                        </div>
                    </div>
                    <div class="col-lg-5">
                        <div class="row g-2 h-100">
                            <div class="col-6">
                                <div class="border rounded-3 p-3 h-100">
                                    <div class="small text-muted">Total PO Aktif/Selesai</div>
                                    <div class="fs-4 fw-bold text-primary" id="supTotalPo">0</div>
                                    <div class="small text-muted" id="supTotalPoAll">0 total semua PO</div>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="border rounded-3 p-3 h-100">
                                    <div class="small text-muted">Total Nilai Pembelian</div>
                                    <div class="fs-5 fw-bold text-success" id="supTotalSpend">Rp 0</div>
                                    <div class="small text-muted">PO terakhir: <span id="supLastPo">-</span></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <h6 class="mb-2">Riwayat Purchase Order Pemasok</h6>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>No. PO</th>
                                <th>Tanggal</th>
                                <th>Gudang Tujuan</th>
                                <th class="text-end">Total Nilai</th>
                                <th>Status</th>
                                <th class="text-center">Dokumen</th>
                            </tr>
                        </thead>
                        <tbody id="supHistoryBody"></tbody>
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
<!-- Modal Tolak Purchase Order -->
<div class="modal fade" id="modalPoReject" tabindex="-1" aria-labelledby="modalPoRejectLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" action="<?= e(url('modules/pengadaan/po.php')) ?>" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reject">
            <input type="hidden" name="po_id" id="rejectPoId" value="">
            <div class="modal-header">
                <h5 class="modal-title" id="modalPoRejectLabel">Tolak Purchase Order</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">Anda akan menolak Purchase Order <code id="rejectPoNo"></code>.</p>
                <label for="rejectPoReasonInput" class="form-label">Alasan Penolakan *</label>
                <textarea id="rejectPoReasonInput" name="reject_reason" class="form-control" rows="3" maxlength="255"
                          placeholder="Tuliskan alasan penolakan PO ini..." required></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-danger">Tolak PO</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php
$jsonApprovedPr = json_encode($approvedPrMap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$jsonPoDetails  = json_encode($poModalPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$jsonSuppliers  = json_encode($supplierPanelData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

$pageScripts = <<<HTML
<script>
(function () {
    var approvedPrData = {$jsonApprovedPr};
    var poDetailsData = {$jsonPoDetails};
    var suppliersData = {$jsonSuppliers};

    function formatRupiah(num) {
        var val = Number(num) || 0;
        return 'Rp ' + val.toLocaleString('id-ID', { maximumFractionDigits: 2 });
    }

    // ---- Form Dinamis PO & Auto-fill dari PR Disetujui ----
    var tbody = document.getElementById('poItemsBody');
    var btnAdd = document.getElementById('btnAddPoItem');
    var prSelect = document.getElementById('purchase_request_id');
    var warehouseSelect = document.getElementById('warehouse_id');
    var taxInput = document.getElementById('tax_percent');
    var discInput = document.getElementById('discount_amount');
    var subtotalEl = document.getElementById('poSubtotalText');
    var taxEl = document.getElementById('poTaxText');
    var grandTotalEl = document.getElementById('poGrandTotalText');

    function recalcPoTotals() {
        if (!tbody || !subtotalEl || !taxEl || !grandTotalEl) return;
        var subtotal = 0;
        tbody.querySelectorAll('.po-item-row').forEach(function (row) {
            var qty = parseFloat(row.querySelector('.po-qty').value) || 0;
            var price = parseFloat(row.querySelector('.po-price').value) || 0;
            var lineSub = Math.max(0, qty) * Math.max(0, price);
            row.querySelector('.po-row-subtotal').textContent = formatRupiah(lineSub);
            subtotal += lineSub;
        });

        var disc = Math.max(0, parseFloat(discInput ? discInput.value : 0) || 0);
        var dpp = Math.max(0, subtotal - disc);
        var taxPct = Math.min(100, Math.max(0, parseFloat(taxInput ? taxInput.value : 0) || 0));
        var taxAmt = dpp * (taxPct / 100);
        var total = dpp + taxAmt;

        subtotalEl.textContent = formatRupiah(subtotal);
        taxEl.textContent = formatRupiah(taxAmt);
        grandTotalEl.textContent = formatRupiah(total);
    }

    function createPoRow(itemId, qty, price, note) {
        var template = tbody.firstElementChild;
        var row = template.cloneNode(true);
        row.querySelector('.po-item-select').value = itemId ? String(itemId) : '';
        row.querySelector('.po-qty').value = qty ? String(qty) : '1';
        row.querySelector('.po-price').value = (price !== undefined && price !== null) ? String(price) : '0';
        row.querySelector('.po-item-note').value = note || '';
        row.querySelector('.po-row-subtotal').textContent = 'Rp 0';
        return row;
    }

    if (tbody && btnAdd) {
        btnAdd.addEventListener('click', function () {
            tbody.appendChild(createPoRow('', 1, 0, ''));
            recalcPoTotals();
        });

        tbody.addEventListener('change', function (e) {
            if (e.target.classList.contains('po-item-select')) {
                var opt = e.target.options[e.target.selectedIndex];
                var row = e.target.closest('.po-item-row');
                var priceInput = row.querySelector('.po-price');
                if (opt && opt.value !== '') {
                    priceInput.value = opt.getAttribute('data-price') || '0';
                } else {
                    priceInput.value = '0';
                }
                recalcPoTotals();
            }
        });

        tbody.addEventListener('input', function (e) {
            if (e.target.classList.contains('po-qty') || e.target.classList.contains('po-price')) {
                recalcPoTotals();
            }
        });

        tbody.addEventListener('click', function (e) {
            var btn = e.target.closest('.po-remove-row');
            if (!btn) return;
            if (tbody.querySelectorAll('.po-item-row').length > 1) {
                btn.closest('.po-item-row').remove();
                recalcPoTotals();
            }
        });

        if (taxInput) taxInput.addEventListener('input', recalcPoTotals);
        if (discInput) discInput.addEventListener('input', recalcPoTotals);

        document.querySelectorAll('.tax-preset').forEach(function (btn) {
            btn.addEventListener('click', function () {
                if (taxInput) {
                    taxInput.value = btn.getAttribute('data-tax') || '0';
                    recalcPoTotals();
                }
            });
        });

        if (prSelect) {
            prSelect.addEventListener('change', function () {
                var prId = prSelect.value;
                if (!prId || !approvedPrData[prId]) {
                    return;
                }
                var pr = approvedPrData[prId];
                if (pr.warehouse_id && warehouseSelect) {
                    warehouseSelect.value = pr.warehouse_id;
                }
                if (pr.items && pr.items.length > 0) {
                    var template = tbody.firstElementChild.cloneNode(true);
                    tbody.innerHTML = '';
                    pr.items.forEach(function (it) {
                        var r = template.cloneNode(true);
                        r.querySelector('.po-item-select').value = String(it.item_id);
                        r.querySelector('.po-qty').value = String(it.quantity);
                        r.querySelector('.po-price').value = String(it.estimated_price);
                        r.querySelector('.po-item-note').value = it.notes || '';
                        tbody.appendChild(r);
                    });
                    recalcPoTotals();
                }
            });
        }
    }

    // ---- Modal Detail PO ----
    var detailModalEl = document.getElementById('modalPoDetail');
    var detailModal = detailModalEl ? new bootstrap.Modal(detailModalEl) : null;

    document.querySelectorAll('.btn-po-detail').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!detailModal) return;
            var data = poDetailsData[btn.getAttribute('data-po-id')];
            if (!data) return;

            document.getElementById('detPoNo').textContent = data.po_no;
            document.getElementById('detPoDate').textContent = data.po_date;
            document.getElementById('detPoExpected').textContent = data.expected_date;
            document.getElementById('detPoPr').textContent = data.pr_no;
            document.getElementById('detPoTerms').textContent = data.payment_terms;
            document.getElementById('detPoSupplier').textContent = data.supplier_name;
            document.getElementById('detPoWarehouse').textContent = data.warehouse_name;
            document.getElementById('detPoStatus').textContent = data.status_label;
            document.getElementById('detPoCreator').textContent = data.creator_name;
            document.getElementById('detPoApprover').textContent = data.approver_name;
            document.getElementById('detPoApprovedAt').textContent = data.approved_at;
            document.getElementById('detPoNotes').textContent = data.notes;
            document.getElementById('detPoPrintBtn').setAttribute('href', data.print_url);

            document.getElementById('detPoSubtotal').textContent = formatRupiah(data.subtotal);
            document.getElementById('detPoDiscount').textContent = '- ' + formatRupiah(data.discount_amount);
            document.getElementById('detPoTaxLabel').textContent = 'PPN (' + data.tax_percent + '%)';
            document.getElementById('detPoTax').textContent = formatRupiah(data.tax_amount);
            document.getElementById('detPoGrandTotal').textContent = formatRupiah(data.total_amount);

            var body = document.getElementById('detPoItemsBody');
            body.innerHTML = '';
            (data.items || []).forEach(function (it) {
                var tr = document.createElement('tr');
                var cells = [
                    { text: it.item_code, cls: 'text-nowrap' },
                    { text: it.item_name + (it.notes ? ' — ' + it.notes : ''), cls: '' },
                    { text: it.quantity + ' ' + it.unit_name, cls: 'text-end text-nowrap' },
                    { text: it.received_quantity + ' ' + it.unit_name, cls: 'text-end text-nowrap' },
                    { text: formatRupiah(it.unit_price), cls: 'text-end text-nowrap' },
                    { text: formatRupiah(it.subtotal), cls: 'text-end text-nowrap fw-semibold' }
                ];
                cells.forEach(function (c) {
                    var td = document.createElement('td');
                    td.className = c.cls;
                    td.textContent = c.text;
                    tr.appendChild(td);
                });
                body.appendChild(tr);
            });

            detailModal.show();
        });
    });

    // ---- Modal Profil & Riwayat Pemasok ----
    var supModalEl = document.getElementById('modalSupplierProfile');
    var supModal = supModalEl ? new bootstrap.Modal(supModalEl) : null;
    var supSelect = document.getElementById('supplierProfileSelect');

    function renderSupplierProfile(supplierId) {
        var s = suppliersData[supplierId];
        if (!s) return;
        if (supSelect) supSelect.value = String(supplierId);

        document.getElementById('supCompanyName').textContent = s.company_name + ' (' + s.supplier_code + ')';
        document.getElementById('supAddress').textContent = s.address;
        document.getElementById('supPhone').textContent = s.phone;
        document.getElementById('supEmail').textContent = s.email;
        document.getElementById('supPic').textContent = s.contact_person;
        document.getElementById('supTotalPo').textContent = String(s.total_po_valid);
        document.getElementById('supTotalPoAll').textContent = s.total_po_all + ' total semua PO';
        document.getElementById('supTotalSpend').textContent = formatRupiah(s.total_spend);
        document.getElementById('supLastPo').textContent = s.last_po_date;

        var badge = document.getElementById('supStatusBadge');
        badge.textContent = s.is_active ? 'Pemasok Aktif' : 'Nonaktif';
        badge.className = s.is_active ? 'badge text-bg-success' : 'badge text-bg-secondary';

        var histBody = document.getElementById('supHistoryBody');
        histBody.innerHTML = '';
        if (!s.history || s.history.length === 0) {
            var emptyTr = document.createElement('tr');
            var emptyTd = document.createElement('td');
            emptyTd.colSpan = 6;
            emptyTd.className = 'text-center text-muted py-3';
            emptyTd.textContent = 'Belum ada riwayat PO pada pemasok ini.';
            emptyTr.appendChild(emptyTd);
            histBody.appendChild(emptyTr);
            return;
        }

        s.history.forEach(function (h) {
            var tr = document.createElement('tr');
            var cells = [
                { text: h.po_no, cls: 'text-nowrap fw-semibold' },
                { text: h.po_date, cls: 'text-nowrap' },
                { text: h.warehouse_name, cls: '' },
                { text: formatRupiah(h.total_amount), cls: 'text-end text-nowrap fw-semibold' },
                { text: h.status_label, cls: 'text-nowrap' }
            ];
            cells.forEach(function (c) {
                var td = document.createElement('td');
                td.className = c.cls;
                td.textContent = c.text;
                tr.appendChild(td);
            });

            var actionTd = document.createElement('td');
            actionTd.className = 'text-center text-nowrap';
            var a = document.createElement('a');
            a.href = h.print_url;
            a.className = 'btn btn-sm btn-outline-secondary';
            a.textContent = 'Cetak';
            actionTd.appendChild(a);
            tr.appendChild(actionTd);

            histBody.appendChild(tr);
        });
    }

    if (supSelect) {
        supSelect.addEventListener('change', function () {
            renderSupplierProfile(supSelect.value);
        });
    }

    var btnOpenSup = document.getElementById('btnOpenSupplierPanel');
    if (btnOpenSup && supModal && supSelect) {
        btnOpenSup.addEventListener('click', function () {
            renderSupplierProfile(supSelect.value);
            supModal.show();
        });
    }

    document.querySelectorAll('.btn-supplier-profile').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!supModal) return;
            renderSupplierProfile(btn.getAttribute('data-supplier-id'));
            supModal.show();
        });
    });

    // ---- Modal Tolak PO ----
    var rejectModalEl = document.getElementById('modalPoReject');
    var rejectModal = rejectModalEl ? new bootstrap.Modal(rejectModalEl) : null;
    document.querySelectorAll('.btn-po-reject').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!rejectModal) return;
            document.getElementById('rejectPoId').value = btn.getAttribute('data-po-id') || '';
            document.getElementById('rejectPoNo').textContent = btn.getAttribute('data-po-no') || '';
            document.getElementById('rejectPoReasonInput').value = '';
            rejectModal.show();
        });
    });
})();
</script>
HTML;
require __DIR__ . '/../../layouts/footer.php';
?>
