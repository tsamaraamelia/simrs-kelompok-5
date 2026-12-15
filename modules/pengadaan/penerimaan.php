<?php
/**
 * MODUL : Pengadaan & Pembelian — Penerimaan Pembelian
 * PEMILIK: Anggota 4
 * Integrasi stok: memanggil stok_catat() dari modules/transaksi/stok_functions.php
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_PENGADAAN, ROLE_PETUGAS_GUDANG]);
require_once __DIR__ . '/../transaksi/stok_functions.php';

$me         = current_user();
$canReceive = has_role([ROLE_PETUGAS_PENGADAAN, ROLE_PETUGAS_GUDANG]);

$receiptStatuses = [
    'diterima'   => 'Diterima',
    'draft'      => 'Draft',
    'dibatalkan' => 'Dibatalkan',
];

$poStatusLabels = [
    'disetujui'         => 'Disetujui',
    'dikirim'           => 'Dikirim',
    'diterima_sebagian' => 'Diterima Sebagian (Parsial)',
    'selesai'           => 'Selesai',
];

$receiptBadge = static function (string $status) use ($receiptStatuses): string {
    $map = [
        'diterima'   => 'text-bg-success',
        'draft'      => 'text-bg-secondary',
        'dibatalkan' => 'text-bg-danger',
    ];
    $label = $receiptStatuses[$status] ?? ucfirst($status);
    return '<span class="badge ' . ($map[$status] ?? 'text-bg-secondary') . '">' . e($label) . '</span>';
};

// ---- Proses Simpan Penerimaan Pembelian (POST) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create') {
        if (!$canReceive) {
            flash('danger', 'Role Anda tidak memiliki izin untuk mencatat penerimaan pembelian.');
            redirect('modules/pengadaan/penerimaan.php');
        }

        $selectedPoId = (int) ($_POST['purchase_order_id'] ?? 0);

        try {
            $formToken = (string) ($_POST['form_token'] ?? '');
            if (!preg_match('/^[a-f0-9]{32}$/', $formToken)) {
                throw new RuntimeException('Token formulir tidak valid atau kedaluwarsa. Muat ulang halaman.');
            }

            $receiptDate = trim((string) ($_POST['receipt_date'] ?? ''));
            $dtReceipt   = DateTime::createFromFormat('!Y-m-d', $receiptDate);
            if (!$dtReceipt || $dtReceipt->format('Y-m-d') !== $receiptDate || $receiptDate > date('Y-m-d')) {
                throw new RuntimeException('Tanggal penerimaan tidak valid atau melebihi hari ini.');
            }
            $receiptDateTime = $receiptDate . ' ' . date('H:i:s');

            $invoiceNo = trim((string) ($_POST['invoice_no'] ?? ''));
            if (mb_strlen($invoiceNo) > 50) {
                throw new RuntimeException('Nomor faktur pemasok maksimal 50 karakter.');
            }

            $deliveryNoteNo = trim((string) ($_POST['delivery_note_no'] ?? ''));
            if (mb_strlen($deliveryNoteNo) > 50) {
                throw new RuntimeException('Nomor surat jalan maksimal 50 karakter.');
            }

            $notes = trim((string) ($_POST['notes'] ?? ''));
            if (mb_strlen($notes) > 2000) {
                throw new RuntimeException('Catatan penerimaan maksimal 2000 karakter.');
            }

            if ($selectedPoId <= 0) {
                throw new RuntimeException('Pilih referensi Purchase Order terlebih dahulu.');
            }

            $rawPodIds   = (array) ($_POST['pod_id'] ?? []);
            $rawQtyGoods = (array) ($_POST['qty_good'] ?? []);
            $rawQtyBads  = (array) ($_POST['qty_bad'] ?? []);
            $rawBatches  = (array) ($_POST['batch_no'] ?? []);
            $rawExpiries = (array) ($_POST['expiry_date'] ?? []);
            $rawNotes    = (array) ($_POST['item_notes'] ?? []);

            $pdo->beginTransaction();

            // Kunci header PO agar tidak diproses bersamaan
            $stmtPoLock = $pdo->prepare(
                'SELECT po.*, s.company_name AS supplier_name, w.name AS warehouse_name
                 FROM purchase_orders po
                 JOIN suppliers s ON s.id = po.supplier_id
                 JOIN warehouses w ON w.id = po.warehouse_id
                 WHERE po.id = ?
                 FOR UPDATE'
            );
            $stmtPoLock->execute([$selectedPoId]);
            $po = $stmtPoLock->fetch();

            if (!$po) {
                throw new RuntimeException('Purchase Order tidak ditemukan.');
            }
            if (!in_array($po['status'], ['disetujui', 'dikirim', 'diterima_sebagian'], true)) {
                throw new RuntimeException("PO {$po['po_no']} berstatus {$po['status']} dan tidak siap untuk penerimaan.");
            }

            // Kunci seluruh baris detail PO
            $stmtPodLock = $pdo->prepare(
                'SELECT d.*, i.name AS item_name, i.has_expiry
                 FROM purchase_order_details d
                 JOIN items i ON i.id = d.item_id
                 WHERE d.purchase_order_id = ?
                 FOR UPDATE'
            );
            $stmtPodLock->execute([$selectedPoId]);
            $podMap = [];
            foreach ($stmtPodLock->fetchAll() as $pod) {
                $podMap[(int) $pod['id']] = $pod;
            }

            if (!$podMap) {
                throw new RuntimeException("PO {$po['po_no']} tidak memiliki rincian barang.");
            }

            $parsedLines   = [];
            $totalGoodAll  = 0;
            $totalBadAll   = 0;

            foreach ($rawPodIds as $idx => $rawPodId) {
                $podId = (int) $rawPodId;
                if (!isset($podMap[$podId])) {
                    throw new RuntimeException('Rincian barang PO tidak valid.');
                }
                if (isset($parsedLines[$podId])) {
                    throw new RuntimeException('Terdeteksi baris barang ganda pada form penerimaan.');
                }

                $pod       = $podMap[$podId];
                $remaining = max(0, (int) $pod['quantity'] - (int) $pod['received_quantity']);

                $qtyGood = filter_var($rawQtyGoods[$idx] ?? '0', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000000]]);
                $qtyBad  = filter_var($rawQtyBads[$idx] ?? '0', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000000]]);
                if ($qtyGood === false || $qtyBad === false) {
                    throw new RuntimeException('Jumlah diterima/rusak untuk "' . $pod['item_name'] . '" tidak valid.');
                }

                if (($qtyGood + $qtyBad) === 0) {
                    continue;
                }
                if ($remaining === 0) {
                    throw new RuntimeException('Barang "' . $pod['item_name'] . '" sudah diterima penuh sebelumnya.');
                }
                if (($qtyGood + $qtyBad) > $remaining) {
                    throw new RuntimeException(
                        'Total jumlah baik + kurang/rusak untuk "' . $pod['item_name'] . '" (' . ($qtyGood + $qtyBad) . ') melebihi sisa PO (' . $remaining . ').'
                    );
                }

                $batchNo = trim((string) ($rawBatches[$idx] ?? ''));
                if (mb_strlen($batchNo) > 50) {
                    throw new RuntimeException('Nomor batch untuk "' . $pod['item_name'] . '" maksimal 50 karakter.');
                }

                $expiryRaw  = trim((string) ($rawExpiries[$idx] ?? ''));
                $expiryDate = null;
                if ($expiryRaw !== '') {
                    $dtExp = DateTime::createFromFormat('!Y-m-d', $expiryRaw);
                    if (!$dtExp || $dtExp->format('Y-m-d') !== $expiryRaw) {
                        throw new RuntimeException('Tanggal kedaluwarsa untuk "' . $pod['item_name'] . '" tidak valid.');
                    }
                    $expiryDate = $expiryRaw;
                }

                $itemNote = trim((string) ($rawNotes[$idx] ?? ''));
                if (mb_strlen($itemNote) > 255) {
                    throw new RuntimeException('Catatan baris barang maksimal 255 karakter.');
                }

                $totalGoodAll += $qtyGood;
                $totalBadAll  += $qtyBad;

                $parsedLines[$podId] = [
                    'pod'         => $pod,
                    'qty_good'    => $qtyGood,
                    'qty_bad'     => $qtyBad,
                    'batch_no'    => $batchNo !== '' ? $batchNo : null,
                    'expiry_date' => $expiryDate,
                    'notes'       => $itemNote !== '' ? $itemNote : null,
                ];
            }

            if (($totalGoodAll + $totalBadAll) === 0) {
                throw new RuntimeException('Masukkan minimal satu jumlah barang yang diterima (baik atau kurang/rusak).');
            }

            $receiptNo = generate_number('PNR', 'purchase_receipts', 'receipt_no');

            $stmtInsReceipt = $pdo->prepare(
                "INSERT INTO purchase_receipts
                 (receipt_no, receipt_date, purchase_order_id, supplier_id, warehouse_id,
                  delivery_note_no, invoice_no, notes, status, received_by, created_by, form_token)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'diterima', ?, ?, ?)"
            );
            $stmtInsReceipt->execute([
                $receiptNo,
                $receiptDateTime,
                (int) $po['id'],
                (int) $po['supplier_id'],
                (int) $po['warehouse_id'],
                $deliveryNoteNo !== '' ? $deliveryNoteNo : null,
                $invoiceNo !== '' ? $invoiceNo : null,
                $notes !== '' ? $notes : null,
                (int) $me['id'],
                (int) $me['id'],
                $formToken,
            ]);
            $receiptId = (int) $pdo->lastInsertId();

            $stmtInsDetail = $pdo->prepare(
                'INSERT INTO purchase_receipt_details
                 (purchase_receipt_id, purchase_order_detail_id, item_id, quantity_received, unit_price,
                  batch_no, expiry_date, item_condition, stock_transaction_id, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmtUpdPod = $pdo->prepare(
                'UPDATE purchase_order_details SET received_quantity = received_quantity + ? WHERE id = ?'
            );

            $stockTrxCount = 0;

            foreach ($parsedLines as $podId => $line) {
                $pod    = $line['pod'];
                $itemId = (int) $pod['item_id'];
                $price  = (float) $pod['unit_price'];

                // 1) Barang kondisi BAIK -> masuk stok gudang & kartu stok (stock_transactions)
                if ($line['qty_good'] > 0) {
                    $trxNotes = "Penerimaan {$receiptNo} ({$po['po_no']})";
                    if ($line['notes']) {
                        $trxNotes .= ' - ' . $line['notes'];
                    }

                    $trx = stok_catat('barang_masuk', 'BM', $itemId, (int) $po['warehouse_id'], $line['qty_good'], [
                        'transaction_date' => $receiptDateTime,
                        'unit_price'       => $price,
                        'source'           => $po['supplier_name'],
                        'invoice_no'       => $invoiceNo !== '' ? $invoiceNo : null,
                        'batch_no'         => $line['batch_no'],
                        'expiry_date'      => $line['expiry_date'],
                        'notes'            => mb_substr($trxNotes, 0, 255),
                        'ref_type'         => 'purchase_receipt',
                        'ref_id'           => $receiptId,
                    ]);

                    $stmtInsDetail->execute([
                        $receiptId,
                        $podId,
                        $itemId,
                        $line['qty_good'],
                        $price,
                        $line['batch_no'],
                        $line['expiry_date'],
                        'baik',
                        $trx['id'],
                        $line['notes'],
                    ]);

                    $stmtUpdPod->execute([$line['qty_good'], $podId]);
                    $stockTrxCount++;
                }

                // 2) Barang KURANG / RUSAK -> dicatat sebagai detail rusak, TIDAK menambah stok
                if ($line['qty_bad'] > 0) {
                    $badNote = 'Kurang/Rusak saat penerimaan';
                    if ($line['notes']) {
                        $badNote .= ': ' . $line['notes'];
                    }

                    $stmtInsDetail->execute([
                        $receiptId,
                        $podId,
                        $itemId,
                        $line['qty_bad'],
                        $price,
                        $line['batch_no'],
                        $line['expiry_date'],
                        'rusak',
                        null,
                        mb_substr($badNote, 0, 255),
                    ]);
                }
            }

            // Perbarui status PO otomatis: 'selesai' jika semua item terpenuhi, atau 'diterima_sebagian' (parsial)
            $stmtRemain = $pdo->prepare(
                'SELECT COUNT(*) FROM purchase_order_details WHERE purchase_order_id = ? AND received_quantity < quantity'
            );
            $stmtRemain->execute([(int) $po['id']]);
            $unfulfilledCount = (int) $stmtRemain->fetchColumn();

            $stmtTotalRec = $pdo->prepare(
                'SELECT COALESCE(SUM(received_quantity), 0) FROM purchase_order_details WHERE purchase_order_id = ?'
            );
            $stmtTotalRec->execute([(int) $po['id']]);
            $sumReceived = (int) $stmtTotalRec->fetchColumn();

            $newPoStatus = $po['status'];
            if ($unfulfilledCount === 0) {
                $newPoStatus = 'selesai';
            } elseif ($sumReceived > 0) {
                $newPoStatus = 'diterima_sebagian';
            }

            if ($newPoStatus !== $po['status']) {
                $pdo->prepare('UPDATE purchase_orders SET status = ? WHERE id = ?')->execute([$newPoStatus, (int) $po['id']]);
            }

            log_activity(
                'create',
                'pengadaan',
                "Mencatat penerimaan {$receiptNo} untuk {$po['po_no']} ({$totalGoodAll} baik masuk stok, {$totalBadAll} kurang/rusak)",
                'purchase_receipts',
                $receiptId
            );

            $pdo->commit();

            $msg = "Penerimaan {$receiptNo} tersimpan.";
            if ($stockTrxCount > 0) {
                $msg .= " {$totalGoodAll} unit kondisi baik ditambahkan ke stok {$po['warehouse_name']} ({$stockTrxCount} transaksi kartu stok).";
            }
            if ($totalBadAll > 0) {
                $msg .= " {$totalBadAll} unit kurang/rusak dicatat tanpa menambah stok.";
            }
            flash('success', $msg);
            redirect('modules/pengadaan/penerimaan.php');
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ((int) ($ex->errorInfo[1] ?? 0) === 1062 && str_contains($ex->getMessage(), 'uq_pnr_token')) {
                flash('warning', 'Penerimaan pembelian ini sudah tersimpan sebelumnya.');
                redirect('modules/pengadaan/penerimaan.php');
            }
            error_log('Receipt create error: ' . $ex->getMessage());
            flash('danger', 'Gagal menyimpan penerimaan pembelian. Silakan coba lagi.');
            redirect('modules/pengadaan/penerimaan.php?new=1' . ($selectedPoId > 0 ? '&po_id=' . $selectedPoId : ''));
        } catch (RuntimeException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash('danger', $ex->getMessage());
            redirect('modules/pengadaan/penerimaan.php?new=1' . ($selectedPoId > 0 ? '&po_id=' . $selectedPoId : ''));
        }
    }
}

// ---- Data PO Siap Diterima untuk Form ----
$receivablePos = $pdo->query(
    "SELECT po.id, po.po_no, po.po_date, po.status, po.supplier_id, po.warehouse_id,
            s.company_name AS supplier_name, w.warehouse_code, w.name AS warehouse_name
     FROM purchase_orders po
     JOIN suppliers s ON s.id = po.supplier_id
     JOIN warehouses w ON w.id = po.warehouse_id
     WHERE po.status IN ('disetujui', 'dikirim', 'diterima_sebagian')
     ORDER BY po.id DESC"
)->fetchAll();

$receivablePoMap = [];
if ($receivablePos) {
    $poIds = array_map(static fn(array $r): int => (int) $r['id'], $receivablePos);
    $marks = implode(',', array_fill(0, count($poIds), '?'));
    $stmtPoItems = $pdo->prepare(
        "SELECT d.id AS pod_id, d.purchase_order_id, d.item_id, d.quantity, d.received_quantity, d.unit_price,
                i.item_code, i.name AS item_name, i.has_expiry, um.name AS unit_name
         FROM purchase_order_details d
         JOIN items i ON i.id = d.item_id
         JOIN units_of_measure um ON um.id = i.unit_id
         WHERE d.purchase_order_id IN ({$marks})
           AND d.received_quantity < d.quantity
         ORDER BY d.id ASC"
    );
    $stmtPoItems->execute($poIds);
    $itemsByPo = [];
    foreach ($stmtPoItems->fetchAll() as $d) {
        $remaining = max(0, (int) $d['quantity'] - (int) $d['received_quantity']);
        $itemsByPo[(int) $d['purchase_order_id']][] = [
            'pod_id'            => (int) $d['pod_id'],
            'item_id'           => (int) $d['item_id'],
            'item_code'         => $d['item_code'],
            'item_name'         => $d['item_name'],
            'unit_name'         => $d['unit_name'],
            'has_expiry'        => (int) $d['has_expiry'] === 1,
            'quantity'          => (int) $d['quantity'],
            'received_quantity' => (int) $d['received_quantity'],
            'remaining'         => $remaining,
            'unit_price'        => (float) $d['unit_price'],
        ];
    }

    foreach ($receivablePos as $po) {
        $pid = (int) $po['id'];
        $receivablePoMap[$pid] = [
            'id'             => $pid,
            'po_no'          => $po['po_no'],
            'po_date'        => format_tanggal($po['po_date']),
            'status'         => $po['status'],
            'status_label'   => $poStatusLabels[$po['status']] ?? ucfirst($po['status']),
            'supplier_name'  => $po['supplier_name'],
            'warehouse_id'   => (int) $po['warehouse_id'],
            'warehouse_text' => $po['warehouse_code'] . ' - ' . $po['warehouse_name'],
            'items'          => $itemsByPo[$pid] ?? [],
        ];
    }
}

// ---- Filter, Pencarian, dan Pagination Riwayat Penerimaan ----
$q            = trim((string) ($_GET['q'] ?? ''));
$statusFilter = (string) ($_GET['status'] ?? '');
$preselectPo  = (int) ($_GET['po_id'] ?? 0);
$openNewForm  = $canReceive && (($_GET['new'] ?? '') === '1' || $preselectPo > 0);

$whereParts = ['1=1'];
$params     = [];

if ($statusFilter !== '' && array_key_exists($statusFilter, $receiptStatuses)) {
    $whereParts[] = 'pr.status = ?';
    $params[]     = $statusFilter;
}
if ($q !== '') {
    $like         = '%' . $q . '%';
    $whereParts[] = '(pr.receipt_no LIKE ? OR po.po_no LIKE ? OR pr.invoice_no LIKE ? OR pr.delivery_note_no LIKE ? OR s.company_name LIKE ? OR w.name LIKE ?)';
    array_push($params, $like, $like, $like, $like, $like, $like);
}

$whereSql = implode(' AND ', $whereParts);

$stmtCount = $pdo->prepare(
    "SELECT COUNT(*)
     FROM purchase_receipts pr
     JOIN purchase_orders po ON po.id = pr.purchase_order_id
     JOIN suppliers s ON s.id = pr.supplier_id
     JOIN warehouses w ON w.id = pr.warehouse_id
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
            po.po_no, po.status AS po_status,
            s.company_name AS supplier_name,
            w.name AS warehouse_name,
            u.name AS receiver_name,
            COALESCE(agg.qty_good, 0) AS qty_good,
            COALESCE(agg.qty_bad, 0) AS qty_bad,
            COALESCE(agg.line_count, 0) AS line_count
     FROM purchase_receipts pr
     JOIN purchase_orders po ON po.id = pr.purchase_order_id
     JOIN suppliers s ON s.id = pr.supplier_id
     JOIN warehouses w ON w.id = pr.warehouse_id
     JOIN users u ON u.id = pr.received_by
     LEFT JOIN (
         SELECT purchase_receipt_id,
                COUNT(*) AS line_count,
                SUM(CASE WHEN item_condition = 'baik' THEN quantity_received ELSE 0 END) AS qty_good,
                SUM(CASE WHEN item_condition <> 'baik' THEN quantity_received ELSE 0 END) AS qty_bad
         FROM purchase_receipt_details
         GROUP BY purchase_receipt_id
     ) agg ON agg.purchase_receipt_id = pr.id
     WHERE {$whereSql}
     ORDER BY pr.id DESC
     LIMIT {$perPage} OFFSET {$offset}"
);
$stmtList->execute($params);
$rows = $stmtList->fetchAll();

// Ambil rincian penerimaan untuk modal detail
$detailsByReceipt = [];
if ($rows) {
    $recIds = array_map(static fn(array $r): int => (int) $r['id'], $rows);
    $marks  = implode(',', array_fill(0, count($recIds), '?'));
    $stmtDetails = $pdo->prepare(
        "SELECT d.*, i.item_code, i.name AS item_name, um.name AS unit_name,
                st.transaction_no AS stock_trx_no
         FROM purchase_receipt_details d
         JOIN items i ON i.id = d.item_id
         JOIN units_of_measure um ON um.id = i.unit_id
         LEFT JOIN stock_transactions st ON st.id = d.stock_transaction_id
         WHERE d.purchase_receipt_id IN ({$marks})
         ORDER BY d.id ASC"
    );
    $stmtDetails->execute($recIds);
    foreach ($stmtDetails->fetchAll() as $d) {
        $detailsByReceipt[(int) $d['purchase_receipt_id']][] = [
            'item_code'      => $d['item_code'],
            'item_name'      => $d['item_name'],
            'unit_name'      => $d['unit_name'],
            'condition'      => $d['item_condition'],
            'quantity'       => (int) $d['quantity_received'],
            'unit_price'     => (float) $d['unit_price'],
            'batch_no'       => $d['batch_no'] ?: '-',
            'expiry_date'    => $d['expiry_date'] ? format_tanggal($d['expiry_date']) : '-',
            'stock_trx_no'   => $d['stock_trx_no'] ?: '-',
            'notes'          => $d['notes'] ?: '-',
        ];
    }
}

$receiptModalPayload = [];
foreach ($rows as $r) {
    $id = (int) $r['id'];
    $receiptModalPayload[$id] = [
        'receipt_no'       => $r['receipt_no'],
        'receipt_date'     => format_tanggal($r['receipt_date'], true),
        'po_no'            => $r['po_no'],
        'supplier_name'    => $r['supplier_name'],
        'warehouse_name'   => $r['warehouse_name'],
        'invoice_no'       => $r['invoice_no'] ?: '-',
        'delivery_note_no' => $r['delivery_note_no'] ?: '-',
        'receiver_name'    => $r['receiver_name'],
        'status_label'     => $receiptStatuses[$r['status']] ?? ucfirst($r['status']),
        'notes'            => $r['notes'] ?: '-',
        'qty_good'         => (int) $r['qty_good'],
        'qty_bad'          => (int) $r['qty_bad'],
        'items'            => $detailsByReceipt[$id] ?? [],
    ];
}

// Preview nomor penerimaan berikutnya
$pnrHead    = 'PNR-' . date('Ym') . '-';
$stmtNext   = $pdo->prepare('SELECT receipt_no FROM purchase_receipts WHERE receipt_no LIKE ? ORDER BY LENGTH(receipt_no) DESC, receipt_no DESC LIMIT 1');
$stmtNext->execute([$pnrHead . '%']);
$lastPnrNo  = (string) $stmtNext->fetchColumn();
$nextSeq    = preg_match('/(\d+)$/', $lastPnrNo, $m) ? ((int) $m[1]) + 1 : 1;
$pnrPreview = $pnrHead . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);

$pageTitle = 'Penerimaan Pembelian';
require __DIR__ . '/../../layouts/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
        <h4 class="mb-1">Penerimaan Pembelian</h4>
        <p class="text-muted mb-0">Catat kedatangan barang berdasarkan PO, perbarui stok gudang otomatis, dan pantau riwayat penerimaan.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(url('modules/pengadaan/index.php')) ?>" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i>Ringkasan
        </a>
        <?php if ($canReceive): ?>
            <button type="button" class="btn btn-primary" data-bs-toggle="collapse" data-bs-target="#collapseFormReceipt"
                    aria-expanded="<?= $openNewForm ? 'true' : 'false' ?>" aria-controls="collapseFormReceipt">
                <i class="bi bi-box-arrow-in-down me-1"></i>Catat Penerimaan
            </button>
        <?php endif; ?>
    </div>
</div>

<?php if ($canReceive): ?>
<div class="collapse <?= $openNewForm ? 'show' : '' ?> mb-4" id="collapseFormReceipt">
    <div class="card border-primary-subtle">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <span><i class="bi bi-truck me-2 text-primary"></i>Formulir Penerimaan Pembelian</span>
            <span class="badge text-bg-light border">Perkiraan No. Penerimaan: <code><?= e($pnrPreview) ?></code></span>
        </div>
        <div class="card-body">
            <?php if (!$receivablePos): ?>
                <div class="alert alert-info mb-0">
                    <i class="bi bi-info-circle me-1"></i>
                    Saat ini belum ada Purchase Order berstatus <strong>Disetujui</strong>, <strong>Dikirim</strong>, atau <strong>Diterima Sebagian</strong> yang siap diterima.
                </div>
            <?php else: ?>
                <form method="post" action="<?= e(url('modules/pengadaan/penerimaan.php')) ?>" id="formCreateReceipt">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="create">
                    <input type="hidden" name="form_token" value="<?= e(bin2hex(random_bytes(16))) ?>">

                    <div class="row g-3 mb-3">
                        <div class="col-md-3">
                            <label class="form-label">Nomor Penerimaan (Otomatis)</label>
                            <input type="text" class="form-control bg-light" value="<?= e($pnrPreview) ?>" readonly>
                        </div>
                        <div class="col-md-5">
                            <label for="purchase_order_id" class="form-label">Referensi Purchase Order *</label>
                            <select id="purchase_order_id" name="purchase_order_id" class="form-select" required>
                                <option value="">-- Pilih PO Siap Diterima --</option>
                                <?php foreach ($receivablePos as $rpo): ?>
                                    <option value="<?= (int) $rpo['id'] ?>" <?= $preselectPo === (int) $rpo['id'] ? 'selected' : '' ?>>
                                        <?= e($rpo['po_no'] . ' - ' . $rpo['supplier_name'] . ' (' . ($poStatusLabels[$rpo['status']] ?? $rpo['status']) . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="receipt_date" class="form-label">Tanggal Penerimaan *</label>
                            <input type="date" id="receipt_date" name="receipt_date" class="form-control"
                                   value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Gudang Penerima (Sesuai PO)</label>
                            <input type="text" id="receiptWarehouseDisplay" class="form-control bg-light"
                                   value="-" placeholder="Otomatis mengikuti gudang tujuan PO" readonly>
                        </div>
                        <div class="col-md-4">
                            <label for="invoice_no" class="form-label">Nomor Faktur Pemasok</label>
                            <input type="text" id="invoice_no" name="invoice_no" class="form-control"
                                   maxlength="50" placeholder="Contoh: INV-2026-001">
                        </div>
                        <div class="col-md-4">
                            <label for="delivery_note_no" class="form-label">Nomor Surat Jalan (Opsional)</label>
                            <input type="text" id="delivery_note_no" name="delivery_note_no" class="form-control"
                                   maxlength="50" placeholder="Contoh: SJ-2026-001">
                        </div>

                        <div class="col-12">
                            <label for="receipt_notes" class="form-label">Catatan Penerimaan</label>
                            <textarea id="receipt_notes" name="notes" class="form-control" rows="2" maxlength="2000"
                                      placeholder="Catatan kondisi pengiriman, kelengkapan dokumen, atau informasi tambahan..."></textarea>
                        </div>
                    </div>

                    <div class="border rounded-3 p-3 bg-light-subtle mb-3">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                            <span class="fw-semibold"><i class="bi bi-list-check me-1"></i>Daftar Barang pada PO</span>
                            <span class="small text-muted">Hanya <strong>Jumlah Diterima (Baik)</strong> yang ditambahkan ke stok gudang &amp; kartu stok.</span>
                        </div>

                        <div id="receiptEmptyNotice" class="text-center text-muted py-4">
                            Pilih referensi PO di atas untuk menampilkan daftar barang dan sisa pesanan yang belum diterima.
                        </div>

                        <div class="table-responsive d-none" id="receiptItemsWrap">
                            <table class="table table-bordered bg-white align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th style="min-width:210px;">Barang</th>
                                        <th class="text-end" style="width:90px;">Dipesan</th>
                                        <th class="text-end" style="width:90px;">Sisa</th>
                                        <th style="width:125px;">Diterima (Baik)</th>
                                        <th style="width:130px;">Kurang / Rusak</th>
                                        <th style="width:135px;">No. Batch</th>
                                        <th style="width:145px;">Kedaluwarsa</th>
                                        <th style="min-width:140px;">Catatan</th>
                                    </tr>
                                </thead>
                                <tbody id="receiptItemsBody"></tbody>
                            </table>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-primary" id="btnSubmitReceipt" disabled>
                            <i class="bi bi-check2-circle me-1"></i>Simpan Penerimaan &amp; Update Stok
                        </button>
                        <button type="button" class="btn btn-light" data-bs-toggle="collapse" data-bs-target="#collapseFormReceipt">
                            Tutup
                        </button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header d-flex flex-wrap align-items-center gap-2">
        <span>Riwayat Penerimaan Pembelian <span class="badge text-bg-light ms-1"><?= number_format($total, 0, ',', '.') ?></span></span>
    </div>
    <div class="card-body border-bottom">
        <form method="get" action="<?= e(url('modules/pengadaan/penerimaan.php')) ?>" class="row g-2 align-items-center">
            <div class="col-md-5">
                <input type="text" name="q" class="form-control" value="<?= e($q) ?>"
                       placeholder="Cari no. penerimaan, no. PO, faktur, pemasok, gudang...">
            </div>
            <div class="col-md-4">
                <select name="status" class="form-select">
                    <option value="">Semua Status</option>
                    <?php foreach ($receiptStatuses as $sKey => $sLabel): ?>
                        <option value="<?= e($sKey) ?>" <?= $statusFilter === $sKey ? 'selected' : '' ?>><?= e($sLabel) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-outline-primary flex-grow-1">
                    <i class="bi bi-search me-1"></i>Filter
                </button>
                <?php if ($q !== '' || $statusFilter !== ''): ?>
                    <a href="<?= e(url('modules/pengadaan/penerimaan.php')) ?>" class="btn btn-light">Reset</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>No. Penerimaan</th>
                    <th>Tanggal</th>
                    <th>Ref. PO</th>
                    <th>Pemasok</th>
                    <th>Gudang</th>
                    <th>No. Faktur</th>
                    <th class="text-center">Baik / Rusak</th>
                    <th>Penerima</th>
                    <th>Status</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr>
                    <td colspan="10" class="text-center text-muted py-4">Belum ada data penerimaan pembelian.</td>
                </tr>
            <?php endif; ?>
            <?php foreach ($rows as $r): ?>
                <?php $recId = (int) $r['id']; ?>
                <tr>
                    <td class="text-nowrap"><code><?= e($r['receipt_no']) ?></code></td>
                    <td class="text-nowrap"><?= e(format_tanggal($r['receipt_date'], true)) ?></td>
                    <td class="text-nowrap">
                        <code><?= e($r['po_no']) ?></code>
                    </td>
                    <td><?= e($r['supplier_name']) ?></td>
                    <td><?= e($r['warehouse_name']) ?></td>
                    <td class="text-nowrap"><?= e($r['invoice_no'] ?: '-') ?></td>
                    <td class="text-center text-nowrap">
                        <span class="badge text-bg-success-subtle text-success border border-success-subtle"><?= (int) $r['qty_good'] ?> baik</span>
                        <?php if ((int) $r['qty_bad'] > 0): ?>
                            <span class="badge text-bg-danger-subtle text-danger border border-danger-subtle"><?= (int) $r['qty_bad'] ?> rusak</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-nowrap"><?= e($r['receiver_name']) ?></td>
                    <td class="text-nowrap"><?= $receiptBadge($r['status']) ?></td>
                    <td class="text-end text-nowrap">
                        <button type="button" class="btn btn-sm btn-outline-primary btn-receipt-detail"
                                data-receipt-id="<?= $recId ?>" title="Lihat Detail Penerimaan">
                            <i class="bi bi-eye me-1"></i>Detail
                        </button>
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
            <nav aria-label="Navigasi halaman Penerimaan Pembelian">
                <ul class="pagination pagination-sm mb-0">
                    <?php
                    $buildPageUrl = static function (int $p): string {
                        return url('modules/pengadaan/penerimaan.php?' . http_build_query(array_merge($_GET, ['page' => $p])));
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

<!-- Modal Detail Penerimaan Pembelian -->
<div class="modal fade" id="modalReceiptDetail" tabindex="-1" aria-labelledby="modalReceiptDetailLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalReceiptDetailLabel">Detail Penerimaan Pembelian</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2 mb-3 small">
                    <div class="col-md-6">
                        <div><span class="text-muted">No. Penerimaan:</span> <code id="detRecNo">-</code></div>
                        <div><span class="text-muted">Tanggal Penerimaan:</span> <strong id="detRecDate">-</strong></div>
                        <div><span class="text-muted">Referensi PO:</span> <code id="detRecPo">-</code></div>
                        <div><span class="text-muted">Pemasok:</span> <strong id="detRecSupplier">-</strong></div>
                    </div>
                    <div class="col-md-6">
                        <div><span class="text-muted">Gudang Penerima:</span> <strong id="detRecWarehouse">-</strong></div>
                        <div><span class="text-muted">No. Faktur:</span> <strong id="detRecInvoice">-</strong></div>
                        <div><span class="text-muted">No. Surat Jalan:</span> <strong id="detRecDelivery">-</strong></div>
                        <div><span class="text-muted">Diterima Oleh:</span> <strong id="detRecReceiver">-</strong> (<span id="detRecStatus">-</span>)</div>
                    </div>
                    <div class="col-12 mt-2">
                        <div class="p-2 rounded bg-light border">
                            <span class="text-muted">Catatan:</span> <span id="detRecNotes">-</span>
                        </div>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Kode</th>
                                <th>Nama Barang</th>
                                <th>Kondisi</th>
                                <th class="text-end">Jumlah</th>
                                <th class="text-end">Harga Satuan</th>
                                <th>No. Batch</th>
                                <th>Kedaluwarsa</th>
                                <th>Ref. Kartu Stok</th>
                                <th>Catatan</th>
                            </tr>
                        </thead>
                        <tbody id="detRecItemsBody"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<?php
$jsonPoMap   = json_encode($receivablePoMap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$jsonRecData = json_encode($receiptModalPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

$pageScripts = <<<HTML
<script>
(function () {
    var receivablePos = {$jsonPoMap};
    var receiptData = {$jsonRecData};

    function formatRupiah(num) {
        var val = Number(num) || 0;
        return 'Rp ' + val.toLocaleString('id-ID', { maximumFractionDigits: 2 });
    }

    // ---- Form Penerimaan Berdasarkan PO ----
    var poSelect = document.getElementById('purchase_order_id');
    var whDisplay = document.getElementById('receiptWarehouseDisplay');
    var emptyNotice = document.getElementById('receiptEmptyNotice');
    var itemsWrap = document.getElementById('receiptItemsWrap');
    var itemsBody = document.getElementById('receiptItemsBody');
    var btnSubmit = document.getElementById('btnSubmitReceipt');

    function renderPoItems(poId) {
        if (!itemsBody || !emptyNotice || !itemsWrap || !btnSubmit) return;
        itemsBody.innerHTML = '';

        var po = receivablePos[poId];
        if (!po) {
            if (whDisplay) whDisplay.value = '-';
            emptyNotice.classList.remove('d-none');
            itemsWrap.classList.add('d-none');
            btnSubmit.disabled = true;
            return;
        }

        if (whDisplay) whDisplay.value = po.warehouse_text;

        if (!po.items || po.items.length === 0) {
            emptyNotice.textContent = 'Seluruh barang pada PO ini sudah diterima penuh.';
            emptyNotice.classList.remove('d-none');
            itemsWrap.classList.add('d-none');
            btnSubmit.disabled = true;
            return;
        }

        emptyNotice.classList.add('d-none');
        itemsWrap.classList.remove('d-none');
        btnSubmit.disabled = false;

        po.items.forEach(function (it) {
            var tr = document.createElement('tr');

            // 1. Barang
            var tdItem = document.createElement('td');
            var hidPod = document.createElement('input');
            hidPod.type = 'hidden';
            hidPod.name = 'pod_id[]';
            hidPod.value = String(it.pod_id);
            tdItem.appendChild(hidPod);

            var nameDiv = document.createElement('div');
            nameDiv.className = 'fw-semibold';
            nameDiv.textContent = it.item_name;
            tdItem.appendChild(nameDiv);

            var metaDiv = document.createElement('div');
            metaDiv.className = 'small text-muted';
            metaDiv.textContent = it.item_code + ' • ' + it.unit_name + (it.has_expiry ? ' • Memiliki kedaluwarsa' : '');
            tdItem.appendChild(metaDiv);
            tr.appendChild(tdItem);

            // 2. Dipesan
            var tdOrd = document.createElement('td');
            tdOrd.className = 'text-end text-nowrap';
            tdOrd.textContent = it.quantity + ' ' + it.unit_name;
            tr.appendChild(tdOrd);

            // 3. Sisa
            var tdRem = document.createElement('td');
            tdRem.className = 'text-end text-nowrap fw-semibold text-primary';
            tdRem.textContent = it.remaining + ' ' + it.unit_name;
            tr.appendChild(tdRem);

            // 4. Diterima (Baik)
            var tdGood = document.createElement('td');
            var inGood = document.createElement('input');
            inGood.type = 'number';
            inGood.name = 'qty_good[]';
            inGood.className = 'form-control form-control-sm text-end';
            inGood.min = '0';
            inGood.max = String(it.remaining);
            inGood.value = String(it.remaining);
            inGood.required = true;
            tdGood.appendChild(inGood);
            tr.appendChild(tdGood);

            // 5. Kurang / Rusak
            var tdBad = document.createElement('td');
            var inBad = document.createElement('input');
            inBad.type = 'number';
            inBad.name = 'qty_bad[]';
            inBad.className = 'form-control form-control-sm text-end';
            inBad.min = '0';
            inBad.max = String(it.remaining);
            inBad.value = '0';
            inBad.required = true;
            tdBad.appendChild(inBad);
            tr.appendChild(tdBad);

            // 6. Batch
            var tdBatch = document.createElement('td');
            var inBatch = document.createElement('input');
            inBatch.type = 'text';
            inBatch.name = 'batch_no[]';
            inBatch.className = 'form-control form-control-sm';
            inBatch.maxLength = 50;
            inBatch.placeholder = 'Opsional';
            tdBatch.appendChild(inBatch);
            tr.appendChild(tdBatch);

            // 7. Expiry
            var tdExp = document.createElement('td');
            var inExp = document.createElement('input');
            inExp.type = 'date';
            inExp.name = 'expiry_date[]';
            inExp.className = 'form-control form-control-sm';
            if (!it.has_expiry) {
                inExp.title = 'Opsional (barang tidak memiliki kedaluwarsa)';
            }
            tdExp.appendChild(inExp);
            tr.appendChild(tdExp);

            // 8. Catatan
            var tdNote = document.createElement('td');
            var inNote = document.createElement('input');
            inNote.type = 'text';
            inNote.name = 'item_notes[]';
            inNote.className = 'form-control form-control-sm';
            inNote.maxLength = 255;
            inNote.placeholder = 'Opsional';
            tdNote.appendChild(inNote);
            tr.appendChild(tdNote);

            itemsBody.appendChild(tr);
        });
    }

    if (poSelect) {
        poSelect.addEventListener('change', function () {
            renderPoItems(poSelect.value);
        });
        if (poSelect.value) {
            renderPoItems(poSelect.value);
        }
    }

    // ---- Modal Detail Penerimaan ----
    var detailModalEl = document.getElementById('modalReceiptDetail');
    var detailModal = detailModalEl ? new bootstrap.Modal(detailModalEl) : null;

    document.querySelectorAll('.btn-receipt-detail').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!detailModal) return;
            var data = receiptData[btn.getAttribute('data-receipt-id')];
            if (!data) return;

            document.getElementById('detRecNo').textContent = data.receipt_no;
            document.getElementById('detRecDate').textContent = data.receipt_date;
            document.getElementById('detRecPo').textContent = data.po_no;
            document.getElementById('detRecSupplier').textContent = data.supplier_name;
            document.getElementById('detRecWarehouse').textContent = data.warehouse_name;
            document.getElementById('detRecInvoice').textContent = data.invoice_no;
            document.getElementById('detRecDelivery').textContent = data.delivery_note_no;
            document.getElementById('detRecReceiver').textContent = data.receiver_name;
            document.getElementById('detRecStatus').textContent = data.status_label;
            document.getElementById('detRecNotes').textContent = data.notes;

            var body = document.getElementById('detRecItemsBody');
            body.innerHTML = '';

            if (!data.items || data.items.length === 0) {
                var emptyTr = document.createElement('tr');
                var emptyTd = document.createElement('td');
                emptyTd.colSpan = 9;
                emptyTd.className = 'text-center text-muted py-3';
                emptyTd.textContent = 'Tidak ada rincian barang.';
                emptyTr.appendChild(emptyTd);
                body.appendChild(emptyTr);
            } else {
                data.items.forEach(function (it) {
                    var tr = document.createElement('tr');
                    var condLabel = it.condition === 'baik' ? 'Baik' : (it.condition === 'rusak' ? 'Kurang / Rusak' : 'Tidak Sesuai');

                    var cells = [
                        { text: it.item_code, cls: 'text-nowrap' },
                        { text: it.item_name, cls: '' },
                        { text: condLabel, cls: 'text-nowrap fw-semibold ' + (it.condition === 'baik' ? 'text-success' : 'text-danger') },
                        { text: it.quantity + ' ' + it.unit_name, cls: 'text-end text-nowrap fw-semibold' },
                        { text: formatRupiah(it.unit_price), cls: 'text-end text-nowrap' },
                        { text: it.batch_no, cls: 'text-nowrap' },
                        { text: it.expiry_date, cls: 'text-nowrap' },
                        { text: it.stock_trx_no, cls: 'text-nowrap' },
                        { text: it.notes, cls: 'small text-muted' }
                    ];
                    cells.forEach(function (c) {
                        var td = document.createElement('td');
                        td.className = c.cls;
                        td.textContent = c.text;
                        tr.appendChild(td);
                    });
                    body.appendChild(tr);
                });
            }

            detailModal.show();
        });
    });
})();
</script>
HTML;
require __DIR__ . '/../../layouts/footer.php';
?>
