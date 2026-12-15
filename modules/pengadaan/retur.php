<?php
/**
 * MODUL : Pengadaan & Pembelian — Retur Pembelian
 * PEMILIK: Anggota 4
 * Integrasi stok: memanggil stok_catat() dari modules/transaksi/stok_functions.php
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_PENGADAAN, ROLE_MANAJEMEN]);
require_once __DIR__ . '/../transaksi/stok_functions.php';

$me         = current_user();
$canCreate  = has_role([ROLE_PETUGAS_PENGADAAN]);
$canApprove = has_role([ROLE_MANAJEMEN]);

$statuses = [
    'menunggu'            => 'Menunggu',
    'disetujui'           => 'Disetujui',
    'dikirim_ke_supplier' => 'Dikirim ke Pemasok',
    'selesai'             => 'Selesai',
    'ditolak'             => 'Ditolak',
    'dibatalkan'          => 'Dibatalkan',
];

$resolutions = [
    'tukar_barang'   => 'Tukar Barang Baru',
    'potong_tagihan' => 'Potong Tagihan / Nota Kredit',
    'refund'         => 'Pengembalian Dana (Refund)',
];

$statusBadge = static function (string $status) use ($statuses): string {
    $map = [
        'menunggu'            => 'text-bg-warning',
        'disetujui'           => 'text-bg-info',
        'dikirim_ke_supplier' => 'text-bg-primary',
        'selesai'             => 'text-bg-success',
        'ditolak'             => 'text-bg-danger',
        'dibatalkan'          => 'text-bg-secondary',
    ];
    $label = $statuses[$status] ?? ucfirst(str_replace('_', ' ', $status));
    return '<span class="badge ' . ($map[$status] ?? 'text-bg-secondary') . '">' . e($label) . '</span>';
};

// ---- Proses Aksi POST (Create / Approve / Reject / Send / Complete / Cancel) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create') {
        if (!$canCreate) {
            flash('danger', 'Role Anda tidak memiliki izin untuk mengajukan retur pembelian.');
            redirect('modules/pengadaan/retur.php');
        }

        $selectedReceiptId = (int) ($_POST['purchase_receipt_id'] ?? 0);

        try {
            $formToken = (string) ($_POST['form_token'] ?? '');
            if (!preg_match('/^[a-f0-9]{32}$/', $formToken)) {
                throw new RuntimeException('Token formulir tidak valid atau kedaluwarsa. Muat ulang halaman.');
            }

            $returnDate = trim((string) ($_POST['return_date'] ?? ''));
            $dtRet      = DateTime::createFromFormat('!Y-m-d', $returnDate);
            if (!$dtRet || $dtRet->format('Y-m-d') !== $returnDate || $returnDate > date('Y-m-d')) {
                throw new RuntimeException('Tanggal retur tidak valid atau melebihi hari ini.');
            }

            $resolution = (string) ($_POST['resolution'] ?? 'tukar_barang');
            if (!array_key_exists($resolution, $resolutions)) {
                throw new RuntimeException('Jenis penyelesaian retur tidak valid.');
            }

            $reason = trim((string) ($_POST['reason'] ?? ''));
            if ($reason === '' || mb_strlen($reason) > 255) {
                throw new RuntimeException('Alasan retur wajib diisi (maks. 255 karakter).');
            }

            $notes = trim((string) ($_POST['notes'] ?? ''));
            if (mb_strlen($notes) > 2000) {
                throw new RuntimeException('Catatan tambahan maksimal 2000 karakter.');
            }

            if ($selectedReceiptId <= 0) {
                throw new RuntimeException('Pilih referensi Penerimaan Pembelian atau Purchase Order terlebih dahulu.');
            }

            $rawPrdIds     = (array) ($_POST['prd_id'] ?? []);
            $rawQtys       = (array) ($_POST['return_qty'] ?? []);
            $rawLineReason = (array) ($_POST['item_reason'] ?? []);

            $pdo->beginTransaction();

            $stmtRecLock = $pdo->prepare(
                "SELECT pr.*, s.company_name AS supplier_name, w.name AS warehouse_name, po.po_no
                 FROM purchase_receipts pr
                 JOIN suppliers s ON s.id = pr.supplier_id
                 JOIN warehouses w ON w.id = pr.warehouse_id
                 JOIN purchase_orders po ON po.id = pr.purchase_order_id
                 WHERE pr.id = ?
                 FOR UPDATE"
            );
            $stmtRecLock->execute([$selectedReceiptId]);
            $receipt = $stmtRecLock->fetch();

            if (!$receipt || $receipt['status'] !== 'diterima') {
                throw new RuntimeException('Referensi Penerimaan Pembelian tidak ditemukan atau belum berstatus Diterima.');
            }

            $stmtPrdLock = $pdo->prepare(
                "SELECT d.*, i.name AS item_name, i.item_code,
                        COALESCE((
                            SELECT SUM(rd.quantity)
                            FROM purchase_return_details rd
                            JOIN purchase_returns rt ON rt.id = rd.purchase_return_id
                            WHERE rd.purchase_receipt_detail_id = d.id
                              AND rt.status NOT IN ('ditolak', 'dibatalkan')
                        ), 0) AS already_returned
                 FROM purchase_receipt_details d
                 JOIN items i ON i.id = d.item_id
                 WHERE d.purchase_receipt_id = ?
                 FOR UPDATE"
            );
            $stmtPrdLock->execute([$selectedReceiptId]);
            $prdMap = [];
            foreach ($stmtPrdLock->fetchAll() as $prd) {
                $prdMap[(int) $prd['id']] = $prd;
            }

            if (!$prdMap) {
                throw new RuntimeException('Penerimaan pembelian ini tidak memiliki rincian barang.');
            }

            $stmtStockCheck = $pdo->prepare(
                'SELECT COALESCE(quantity, 0) FROM stock WHERE item_id = ? AND warehouse_id = ? FOR UPDATE'
            );

            $parsedLines = [];
            $totalAmount = 0.00;

            foreach ($rawPrdIds as $idx => $rawPrdId) {
                $prdId = (int) $rawPrdId;
                if (!isset($prdMap[$prdId])) {
                    throw new RuntimeException('Baris detail penerimaan tidak valid.');
                }
                if (isset($parsedLines[$prdId])) {
                    throw new RuntimeException('Terdeteksi baris barang ganda pada form retur.');
                }

                $qty = filter_var($rawQtys[$idx] ?? '0', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000000]]);
                if ($qty === false) {
                    throw new RuntimeException('Jumlah retur tidak valid.');
                }
                if ($qty === 0) {
                    continue;
                }

                $prd       = $prdMap[$prdId];
                $availRet  = max(0, (int) $prd['quantity_received'] - (int) $prd['already_returned']);
                if ($qty > $availRet) {
                    throw new RuntimeException(
                        'Jumlah retur "' . $prd['item_name'] . '" (' . $qty . ') melebihi sisa yang dapat diretur (' . $availRet . ').'
                    );
                }

                // Jika barang berasal dari penerimaan kondisi baik (sudah masuk stok gudang), pastikan stok gudang mencukupi
                if ($prd['item_condition'] === 'baik') {
                    $stmtStockCheck->execute([(int) $prd['item_id'], (int) $receipt['warehouse_id']]);
                    $curStock = (int) ($stmtStockCheck->fetchColumn() ?: 0);
                    if ($qty > $curStock) {
                        throw new RuntimeException(
                            'Stok "' . $prd['item_name'] . '" di ' . $receipt['warehouse_name'] . " tidak mencukupi untuk retur (tersedia {$curStock}, diminta {$qty})."
                        );
                    }
                }

                $lineReason = trim((string) ($rawLineReason[$idx] ?? ''));
                if (mb_strlen($lineReason) > 255) {
                    throw new RuntimeException('Alasan per barang maksimal 255 karakter.');
                }

                $unitPrice    = (float) $prd['unit_price'];
                $lineSubtotal = round($qty * $unitPrice, 2);
                $totalAmount += $lineSubtotal;

                $parsedLines[$prdId] = [
                    'prd'         => $prd,
                    'quantity'    => $qty,
                    'unit_price'  => $unitPrice,
                    'subtotal'    => $lineSubtotal,
                    'line_reason' => $lineReason !== '' ? $lineReason : null,
                ];
            }

            if (!$parsedLines) {
                throw new RuntimeException('Masukkan jumlah retur minimal pada satu barang.');
            }

            $returnNo = generate_number('RTR', 'purchase_returns', 'return_no');

            $stmtInsRet = $pdo->prepare(
                "INSERT INTO purchase_returns
                 (return_no, return_date, purchase_receipt_id, purchase_order_id, supplier_id, warehouse_id,
                  reason, resolution, total_amount, status, notes, form_token, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'menunggu', ?, ?, ?)"
            );
            $stmtInsRet->execute([
                $returnNo,
                $returnDate,
                (int) $receipt['id'],
                (int) $receipt['purchase_order_id'],
                (int) $receipt['supplier_id'],
                (int) $receipt['warehouse_id'],
                $reason,
                $resolution,
                round($totalAmount, 2),
                $notes !== '' ? $notes : null,
                $formToken,
                (int) $me['id'],
            ]);
            $newRetId = (int) $pdo->lastInsertId();

            $stmtInsDet = $pdo->prepare(
                'INSERT INTO purchase_return_details
                 (purchase_return_id, purchase_receipt_detail_id, item_id, quantity, unit_price, subtotal, batch_no, reason, stock_transaction_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, NULL)'
            );
            foreach ($parsedLines as $prdId => $line) {
                $prd = $line['prd'];
                $stmtInsDet->execute([
                    $newRetId,
                    $prdId,
                    (int) $prd['item_id'],
                    $line['quantity'],
                    $line['unit_price'],
                    $line['subtotal'],
                    $prd['batch_no'] ?: null,
                    $line['line_reason'],
                ]);
            }

            log_activity(
                'create',
                'pengadaan',
                "Mengajukan Retur Pembelian {$returnNo} atas {$receipt['receipt_no']} ({$receipt['supplier_name']})",
                'purchase_returns',
                $newRetId
            );
            notify_role(
                ROLE_MANAJEMEN,
                'pengadaan',
                'Retur pembelian menunggu persetujuan',
                "{$returnNo} ke {$receipt['supplier_name']} menunggu persetujuan.",
                'modules/pengadaan/retur.php?status=menunggu'
            );

            $pdo->commit();
            flash('success', "Pengajuan retur {$returnNo} berhasil disimpan dan menunggu persetujuan.");
            redirect('modules/pengadaan/retur.php');
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ((int) ($ex->errorInfo[1] ?? 0) === 1062 && str_contains($ex->getMessage(), 'uq_rtr_token')) {
                flash('warning', 'Pengajuan retur pembelian ini sudah tersimpan sebelumnya.');
                redirect('modules/pengadaan/retur.php');
            }
            error_log('Return create error: ' . $ex->getMessage());
            flash('danger', 'Gagal menyimpan pengajuan retur. Silakan coba lagi.');
            redirect('modules/pengadaan/retur.php?new=1' . ($selectedReceiptId > 0 ? '&receipt_id=' . $selectedReceiptId : ''));
        } catch (RuntimeException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash('danger', $ex->getMessage());
            redirect('modules/pengadaan/retur.php?new=1' . ($selectedReceiptId > 0 ? '&receipt_id=' . $selectedReceiptId : ''));
        }
    } elseif (in_array($action, ['approve', 'reject', 'send_supplier', 'complete', 'cancel'], true)) {
        $retId    = (int) ($_POST['return_id'] ?? 0);
        $lowCheck = [];

        try {
            if ($retId <= 0) {
                throw new RuntimeException('Data retur pembelian tidak valid.');
            }

            $pdo->beginTransaction();

            $stmtLock = $pdo->prepare(
                "SELECT rt.*, s.company_name AS supplier_name, w.name AS warehouse_name, pr.receipt_no
                 FROM purchase_returns rt
                 JOIN suppliers s ON s.id = rt.supplier_id
                 JOIN warehouses w ON w.id = rt.warehouse_id
                 JOIN purchase_receipts pr ON pr.id = rt.purchase_receipt_id
                 WHERE rt.id = ?
                 FOR UPDATE"
            );
            $stmtLock->execute([$retId]);
            $ret = $stmtLock->fetch();
            if (!$ret) {
                throw new RuntimeException('Data retur pembelian tidak ditemukan.');
            }

            $retNo = $ret['return_no'];

            if ($action === 'approve') {
                if (!$canApprove) {
                    throw new RuntimeException('Role Anda tidak memiliki izin untuk menyetujui retur pembelian.');
                }
                if ($ret['status'] !== 'menunggu') {
                    throw new RuntimeException("Status retur {$retNo} sudah berubah dan tidak dapat disetujui ulang.");
                }

                $stmtRetDet = $pdo->prepare(
                    "SELECT rd.*, i.name AS item_name, prd.item_condition, prd.stock_transaction_id AS receipt_stock_trx_id
                     FROM purchase_return_details rd
                     JOIN items i ON i.id = rd.item_id
                     LEFT JOIN purchase_receipt_details prd ON prd.id = rd.purchase_receipt_detail_id
                     WHERE rd.purchase_return_id = ?
                     ORDER BY rd.id ASC
                     FOR UPDATE"
                );
                $stmtRetDet->execute([$retId]);
                $detRows = $stmtRetDet->fetchAll();

                $stmtUpdDetTrx = $pdo->prepare(
                    'UPDATE purchase_return_details SET stock_transaction_id = ? WHERE id = ?'
                );

                $deductedCount = 0;
                foreach ($detRows as $d) {
                    // Hanya barang yang masuk stok gudang (kondisi 'baik' saat penerimaan) yang mengurangi tabel stock & dicatat di Kartu Stok
                    $wasAddedToStock = ($d['item_condition'] === 'baik' || $d['receipt_stock_trx_id'] !== null);
                    if (!$wasAddedToStock) {
                        continue;
                    }

                    try {
                        $trx = stok_catat('keluar', 'RTR', (int) $d['item_id'], (int) $ret['warehouse_id'], (int) $d['quantity'], [
                            'transaction_date' => date('Y-m-d H:i:s'),
                            'unit_price'       => (float) $d['unit_price'],
                            'source'           => $ret['supplier_name'],
                            'batch_no'         => $d['batch_no'] ?: null,
                            'notes'            => mb_substr("Retur {$retNo} ({$ret['receipt_no']}): " . ($d['reason'] ?: $ret['reason']), 0, 255),
                            'ref_type'         => 'purchase_return',
                            'ref_id'           => $retId,
                        ]);
                    } catch (RuntimeException $ex) {
                        throw new RuntimeException($d['item_name'] . ' di ' . $ret['warehouse_name'] . ': ' . $ex->getMessage());
                    }

                    $stmtUpdDetTrx->execute([$trx['id'], (int) $d['id']]);
                    $lowCheck[] = [(int) $d['item_id'], (int) $ret['warehouse_id']];
                    $deductedCount++;
                }

                $pdo->prepare(
                    "UPDATE purchase_returns
                     SET status = 'disetujui', approved_by = ?, approved_at = NOW()
                     WHERE id = ?"
                )->execute([(int) $me['id'], $retId]);

                log_activity(
                    'approve',
                    'pengadaan',
                    "Menyetujui retur {$retNo} ({$deductedCount} baris mengurangi stok {$ret['warehouse_name']})",
                    'purchase_returns',
                    $retId
                );
                notify_user(
                    (int) $ret['created_by'],
                    'pengadaan',
                    'Retur pembelian disetujui',
                    "{$retNo} telah disetujui" . ($deductedCount > 0 ? ' dan stok gudang telah diperbarui.' : '.'),
                    'modules/pengadaan/retur.php?q=' . urlencode($retNo)
                );

                flash(
                    'success',
                    "Retur {$retNo} disetujui." . ($deductedCount > 0 ? " {$deductedCount} mutasi pengurangan stok dicatat ke Kartu Stok." : '')
                );
            } elseif ($action === 'reject') {
                if (!$canApprove) {
                    throw new RuntimeException('Role Anda tidak memiliki izin untuk menolak retur pembelian.');
                }
                if ($ret['status'] !== 'menunggu') {
                    throw new RuntimeException("Status retur {$retNo} sudah berubah dan tidak dapat ditolak.");
                }
                $rejectNote = trim((string) ($_POST['reject_reason'] ?? ''));
                if ($rejectNote === '' || mb_strlen($rejectNote) > 255) {
                    throw new RuntimeException('Alasan penolakan wajib diisi (maks. 255 karakter).');
                }
                $newNotes = trim(($ret['notes'] ? $ret['notes'] . "\n" : '') . 'Ditolak: ' . $rejectNote);

                $pdo->prepare(
                    "UPDATE purchase_returns
                     SET status = 'ditolak', approved_by = ?, approved_at = NOW(), notes = ?
                     WHERE id = ?"
                )->execute([(int) $me['id'], $newNotes, $retId]);

                log_activity('reject', 'pengadaan', "Menolak retur {$retNo}: {$rejectNote}", 'purchase_returns', $retId);
                notify_user(
                    (int) $ret['created_by'],
                    'pengadaan',
                    'Retur pembelian ditolak',
                    "{$retNo} ditolak: {$rejectNote}",
                    'modules/pengadaan/retur.php?q=' . urlencode($retNo)
                );
                flash('warning', "Retur {$retNo} telah ditolak.");
            } elseif ($action === 'send_supplier') {
                if (!$canCreate) {
                    throw new RuntimeException('Role Anda tidak memiliki izin memperbarui pengiriman retur.');
                }
                if ($ret['status'] !== 'disetujui') {
                    throw new RuntimeException("Hanya retur berstatus Disetujui yang dapat dikirim ke pemasok.");
                }
                $pdo->prepare("UPDATE purchase_returns SET status = 'dikirim_ke_supplier' WHERE id = ?")->execute([$retId]);
                log_activity('update', 'pengadaan', "Mengirim barang retur {$retNo} ke pemasok", 'purchase_returns', $retId);
                flash('success', "Status {$retNo} diperbarui menjadi Dikirim ke Pemasok.");
            } elseif ($action === 'complete') {
                if (!$canCreate) {
                    throw new RuntimeException('Role Anda tidak memiliki izin menyelesaikan retur.');
                }
                if (!in_array($ret['status'], ['disetujui', 'dikirim_ke_supplier'], true)) {
                    throw new RuntimeException("Retur {$retNo} belum disetujui atau sudah selesai.");
                }
                $pdo->prepare("UPDATE purchase_returns SET status = 'selesai' WHERE id = ?")->execute([$retId]);
                log_activity('update', 'pengadaan', "Menyelesaikan proses retur {$retNo}", 'purchase_returns', $retId);
                flash('success', "Retur {$retNo} ditandai Selesai.");
            } elseif ($action === 'cancel') {
                if (!($canCreate || $canApprove)) {
                    throw new RuntimeException('Role Anda tidak memiliki izin membatalkan retur.');
                }
                if ($ret['status'] !== 'menunggu') {
                    throw new RuntimeException("Hanya retur berstatus Menunggu yang dapat dibatalkan.");
                }
                $pdo->prepare("UPDATE purchase_returns SET status = 'dibatalkan' WHERE id = ?")->execute([$retId]);
                log_activity('cancel', 'pengadaan', "Membatalkan pengajuan retur {$retNo}", 'purchase_returns', $retId);
                flash('warning', "Pengajuan retur {$retNo} dibatalkan.");
            }

            $pdo->commit();

            foreach ($lowCheck as [$itemId, $whId]) {
                notify_low_stock($itemId, $whId);
            }
        } catch (Exception $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Return action error: ' . $ex->getMessage());
            flash('danger', $ex instanceof PDOException ? 'Gagal memproses retur pembelian.' : $ex->getMessage());
        }

        redirect('modules/pengadaan/retur.php');
    }
}

// ---- Data Referensi Penerimaan & PO untuk Form Retur ----
$receiptRefs = $pdo->query(
    "SELECT pr.id, pr.receipt_no, pr.receipt_date, pr.purchase_order_id, pr.supplier_id, pr.warehouse_id,
            po.po_no, s.company_name AS supplier_name, s.supplier_code,
            w.name AS warehouse_name, w.warehouse_code
     FROM purchase_receipts pr
     JOIN purchase_orders po ON po.id = pr.purchase_order_id
     JOIN suppliers s ON s.id = pr.supplier_id
     JOIN warehouses w ON w.id = pr.warehouse_id
     WHERE pr.status = 'diterima'
     ORDER BY pr.id DESC"
)->fetchAll();

$poRefOptions = [];
foreach ($receiptRefs as $rr) {
    $pid = (int) $rr['purchase_order_id'];
    if (!isset($poRefOptions[$pid])) {
        $poRefOptions[$pid] = [
            'po_id'         => $pid,
            'po_no'         => $rr['po_no'],
            'supplier_name' => $rr['supplier_name'],
            'receipt_ids'   => [],
        ];
    }
    $poRefOptions[$pid]['receipt_ids'][] = (int) $rr['id'];
}

$receiptRefMap = [];
if ($receiptRefs) {
    $recIds = array_map(static fn(array $r): int => (int) $r['id'], $receiptRefs);
    $marks  = implode(',', array_fill(0, count($recIds), '?'));
    $stmtPrd = $pdo->prepare(
        "SELECT d.id AS prd_id, d.purchase_receipt_id, d.item_id, d.quantity_received, d.unit_price,
                d.batch_no, d.item_condition, d.stock_transaction_id,
                i.item_code, i.name AS item_name, um.name AS unit_name,
                COALESCE(st.quantity, 0) AS warehouse_stock,
                COALESCE((
                    SELECT SUM(rd.quantity)
                    FROM purchase_return_details rd
                    JOIN purchase_returns rt ON rt.id = rd.purchase_return_id
                    WHERE rd.purchase_receipt_detail_id = d.id
                      AND rt.status NOT IN ('ditolak', 'dibatalkan')
                ), 0) AS already_returned
         FROM purchase_receipt_details d
         JOIN purchase_receipts pr ON pr.id = d.purchase_receipt_id
         JOIN items i ON i.id = d.item_id
         JOIN units_of_measure um ON um.id = i.unit_id
         LEFT JOIN stock st ON st.item_id = d.item_id AND st.warehouse_id = pr.warehouse_id
         WHERE d.purchase_receipt_id IN ({$marks})
         ORDER BY d.id ASC"
    );
    $stmtPrd->execute($recIds);
    $itemsByRec = [];
    foreach ($stmtPrd->fetchAll() as $d) {
        $availReturn = max(0, (int) $d['quantity_received'] - (int) $d['already_returned']);
        $whStock     = (int) $d['warehouse_stock'];
        $isGoodStock = ($d['item_condition'] === 'baik' || $d['stock_transaction_id'] !== null);
        $maxReturn   = $isGoodStock ? min($availReturn, max(0, $whStock)) : $availReturn;

        $itemsByRec[(int) $d['purchase_receipt_id']][] = [
            'prd_id'            => (int) $d['prd_id'],
            'item_id'           => (int) $d['item_id'],
            'item_code'         => $d['item_code'],
            'item_name'         => $d['item_name'],
            'unit_name'         => $d['unit_name'],
            'item_condition'    => $d['item_condition'],
            'is_good_stock'     => $isGoodStock,
            'batch_no'          => $d['batch_no'] ?: '-',
            'quantity_received' => (int) $d['quantity_received'],
            'already_returned'  => (int) $d['already_returned'],
            'avail_return'      => $availReturn,
            'warehouse_stock'   => $whStock,
            'max_return'        => $maxReturn,
            'unit_price'        => (float) $d['unit_price'],
        ];
    }

    foreach ($receiptRefs as $rr) {
        $rid = (int) $rr['id'];
        $receiptRefMap[$rid] = [
            'id'             => $rid,
            'receipt_no'     => $rr['receipt_no'],
            'po_id'          => (int) $rr['purchase_order_id'],
            'po_no'          => $rr['po_no'],
            'supplier_text'  => $rr['supplier_code'] . ' - ' . $rr['supplier_name'],
            'warehouse_text' => $rr['warehouse_code'] . ' - ' . $rr['warehouse_name'],
            'items'          => $itemsByRec[$rid] ?? [],
        ];
    }
}

// ---- Filter, Pencarian, dan Pagination Daftar Retur ----
$q            = trim((string) ($_GET['q'] ?? ''));
$statusFilter = (string) ($_GET['status'] ?? '');
$preselectRec = (int) ($_GET['receipt_id'] ?? 0);
$openNewForm  = $canCreate && (($_GET['new'] ?? '') === '1' || $preselectRec > 0);

$whereParts = ['1=1'];
$params     = [];

if ($statusFilter !== '' && array_key_exists($statusFilter, $statuses)) {
    $whereParts[] = 'rt.status = ?';
    $params[]     = $statusFilter;
}
if ($q !== '') {
    $like         = '%' . $q . '%';
    $whereParts[] = '(rt.return_no LIKE ? OR pr.receipt_no LIKE ? OR po.po_no LIKE ? OR s.company_name LIKE ? OR rt.reason LIKE ?)';
    array_push($params, $like, $like, $like, $like, $like);
}

$whereSql = implode(' AND ', $whereParts);

$stmtCount = $pdo->prepare(
    "SELECT COUNT(*)
     FROM purchase_returns rt
     JOIN purchase_receipts pr ON pr.id = rt.purchase_receipt_id
     LEFT JOIN purchase_orders po ON po.id = rt.purchase_order_id
     JOIN suppliers s ON s.id = rt.supplier_id
     WHERE {$whereSql}"
);
$stmtCount->execute($params);
$total   = (int) $stmtCount->fetchColumn();
$perPage = 10;
$pages   = max(1, (int) ceil($total / $perPage));
$page    = min(max(1, (int) ($_GET['page'] ?? 1)), $pages);
$offset  = ($page - 1) * $perPage;

$stmtList = $pdo->prepare(
    "SELECT rt.*,
            pr.receipt_no,
            po.po_no,
            s.company_name AS supplier_name,
            w.name AS warehouse_name,
            u.name AS creator_name,
            a.name AS approver_name,
            COALESCE(agg.item_count, 0) AS item_count,
            COALESCE(agg.total_qty, 0) AS total_qty
     FROM purchase_returns rt
     JOIN purchase_receipts pr ON pr.id = rt.purchase_receipt_id
     LEFT JOIN purchase_orders po ON po.id = rt.purchase_order_id
     JOIN suppliers s ON s.id = rt.supplier_id
     JOIN warehouses w ON w.id = rt.warehouse_id
     JOIN users u ON u.id = rt.created_by
     LEFT JOIN users a ON a.id = rt.approved_by
     LEFT JOIN (
         SELECT purchase_return_id, COUNT(*) AS item_count, SUM(quantity) AS total_qty
         FROM purchase_return_details
         GROUP BY purchase_return_id
     ) agg ON agg.purchase_return_id = rt.id
     WHERE {$whereSql}
     ORDER BY rt.id DESC
     LIMIT {$perPage} OFFSET {$offset}"
);
$stmtList->execute($params);
$rows = $stmtList->fetchAll();

// Ambil rincian retur untuk Modal Detail
$detailsByReturn = [];
if ($rows) {
    $retIds = array_map(static fn(array $r): int => (int) $r['id'], $rows);
    $marks  = implode(',', array_fill(0, count($retIds), '?'));
    $stmtDet = $pdo->prepare(
        "SELECT d.*, i.item_code, i.name AS item_name, um.name AS unit_name,
                prd.item_condition AS receipt_condition,
                st.transaction_no AS stock_trx_no
         FROM purchase_return_details d
         JOIN items i ON i.id = d.item_id
         JOIN units_of_measure um ON um.id = i.unit_id
         LEFT JOIN purchase_receipt_details prd ON prd.id = d.purchase_receipt_detail_id
         LEFT JOIN stock_transactions st ON st.id = d.stock_transaction_id
         WHERE d.purchase_return_id IN ({$marks})
         ORDER BY d.id ASC"
    );
    $stmtDet->execute($retIds);
    foreach ($stmtDet->fetchAll() as $d) {
        $detailsByReturn[(int) $d['purchase_return_id']][] = [
            'item_code'         => $d['item_code'],
            'item_name'         => $d['item_name'],
            'unit_name'         => $d['unit_name'],
            'receipt_condition' => $d['receipt_condition'] ?: 'baik',
            'quantity'          => (int) $d['quantity'],
            'unit_price'        => (float) $d['unit_price'],
            'subtotal'          => (float) $d['subtotal'],
            'batch_no'          => $d['batch_no'] ?: '-',
            'reason'            => $d['reason'] ?: '-',
            'stock_trx_no'      => $d['stock_trx_no'] ?: '-',
        ];
    }
}

$returnModalPayload = [];
foreach ($rows as $r) {
    $id = (int) $r['id'];
    $returnModalPayload[$id] = [
        'return_no'     => $r['return_no'],
        'return_date'   => format_tanggal($r['return_date']),
        'receipt_no'    => $r['receipt_no'],
        'po_no'         => $r['po_no'] ?: '-',
        'supplier_name' => $r['supplier_name'],
        'warehouse'     => $r['warehouse_name'],
        'resolution'    => $resolutions[$r['resolution']] ?? ucfirst($r['resolution']),
        'reason'        => $r['reason'],
        'notes'         => $r['notes'] ?: '-',
        'status_label'  => $statuses[$r['status']] ?? ucfirst($r['status']),
        'creator_name'  => $r['creator_name'],
        'approver_name' => $r['approver_name'] ?: '-',
        'approved_at'   => $r['approved_at'] ? format_tanggal($r['approved_at'], true) : '-',
        'total_amount'  => (float) $r['total_amount'],
        'items'         => $detailsByReturn[$id] ?? [],
    ];
}

// Preview nomor retur berikutnya
$rtrHead    = 'RTR-' . date('Ym') . '-';
$stmtNext   = $pdo->prepare('SELECT return_no FROM purchase_returns WHERE return_no LIKE ? ORDER BY LENGTH(return_no) DESC, return_no DESC LIMIT 1');
$stmtNext->execute([$rtrHead . '%']);
$lastRtrNo  = (string) $stmtNext->fetchColumn();
$nextSeq    = preg_match('/(\d+)$/', $lastRtrNo, $m) ? ((int) $m[1]) + 1 : 1;
$rtrPreview = $rtrHead . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);

$pageTitle = 'Retur Pembelian';
require __DIR__ . '/../../layouts/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
        <h4 class="mb-1">Retur Pembelian</h4>
        <p class="text-muted mb-0">Pengajuan pengembalian barang pembelian ke pemasok beserta pembaruan stok gudang.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(url('modules/pengadaan/index.php')) ?>" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i>Ringkasan
        </a>
        <?php if ($canCreate): ?>
            <button type="button" class="btn btn-primary" data-bs-toggle="collapse" data-bs-target="#collapseFormReturn"
                    aria-expanded="<?= $openNewForm ? 'true' : 'false' ?>" aria-controls="collapseFormReturn">
                <i class="bi bi-arrow-return-left me-1"></i>Ajukan Retur
            </button>
        <?php endif; ?>
    </div>
</div>

<?php if ($canCreate): ?>
<div class="collapse <?= $openNewForm ? 'show' : '' ?> mb-4" id="collapseFormReturn">
    <div class="card border-primary-subtle">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <span><i class="bi bi-arrow-counterclockwise me-2 text-primary"></i>Formulir Pengajuan Retur Pembelian</span>
            <span class="badge text-bg-light border">Perkiraan No. Retur: <code><?= e($rtrPreview) ?></code></span>
        </div>
        <div class="card-body">
            <?php if (!$receiptRefs): ?>
                <div class="alert alert-info mb-0">
                    <i class="bi bi-info-circle me-1"></i>
                    Belum ada data Penerimaan Pembelian yang berstatus <strong>Diterima</strong> sebagai dasar retur.
                </div>
            <?php else: ?>
                <form method="post" action="<?= e(url('modules/pengadaan/retur.php')) ?>" id="formCreateReturn">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="create">
                    <input type="hidden" name="form_token" value="<?= e(bin2hex(random_bytes(16))) ?>">

                    <div class="row g-3 mb-3">
                        <div class="col-md-3">
                            <label class="form-label">Nomor Retur (Otomatis)</label>
                            <input type="text" class="form-control bg-light" value="<?= e($rtrPreview) ?>" readonly>
                        </div>
                        <div class="col-md-3">
                            <label for="return_date" class="form-label">Tanggal Retur *</label>
                            <input type="date" id="return_date" name="return_date" class="form-control"
                                   value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label for="poFilterSelect" class="form-label">Cari Berdasarkan PO (Opsional)</label>
                            <select id="poFilterSelect" class="form-select">
                                <option value="">-- Semua PO --</option>
                                <?php foreach ($poRefOptions as $poOpt): ?>
                                    <option value="<?= (int) $poOpt['po_id'] ?>">
                                        <?= e($poOpt['po_no'] . ' - ' . $poOpt['supplier_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="resolution" class="form-label">Penyelesaian Retur *</label>
                            <select id="resolution" name="resolution" class="form-select" required>
                                <?php foreach ($resolutions as $rKey => $rLabel): ?>
                                    <option value="<?= e($rKey) ?>"><?= e($rLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label for="purchase_receipt_id" class="form-label">Referensi Penerimaan Pembelian *</label>
                            <select id="purchase_receipt_id" name="purchase_receipt_id" class="form-select" required>
                                <option value="">-- Pilih Penerimaan Pembelian --</option>
                                <?php foreach ($receiptRefs as $rr): ?>
                                    <option value="<?= (int) $rr['id'] ?>"
                                            data-po-id="<?= (int) $rr['purchase_order_id'] ?>"
                                            <?= $preselectRec === (int) $rr['id'] ? 'selected' : '' ?>>
                                        <?= e($rr['receipt_no'] . ' | Ref: ' . $rr['po_no'] . ' | ' . $rr['supplier_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label">Pemasok (Otomatis)</label>
                            <input type="text" id="returnSupplierDisplay" class="form-control bg-light" value="-" readonly>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Gudang Terkait (Otomatis)</label>
                            <input type="text" id="returnWarehouseDisplay" class="form-control bg-light" value="-" readonly>
                        </div>

                        <div class="col-md-6">
                            <label for="return_reason" class="form-label">Alasan Retur *</label>
                            <input type="text" id="return_reason" name="reason" class="form-control" maxlength="255"
                                   placeholder="Contoh: Kemasan rusak, kedaluwarsa dekat, atau barang tidak sesuai pesanan" required>
                        </div>
                        <div class="col-md-6">
                            <label for="return_notes" class="form-label">Catatan Tambahan</label>
                            <input type="text" id="return_notes" name="notes" class="form-control" maxlength="2000"
                                   placeholder="Opsional: nomor berita acara atau instruksi pengambilan pemasok">
                        </div>
                    </div>

                    <div class="border rounded-3 p-3 bg-light-subtle mb-3">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                            <span class="fw-semibold"><i class="bi bi-box-seam me-1"></i>Daftar Barang yang Dapat Diretur</span>
                            <span class="small text-muted">Saat disetujui, retur atas barang kondisi <strong>Baik</strong> otomatis mengurangi stok gudang &amp; tercatat di Kartu Stok.</span>
                        </div>

                        <div id="returnEmptyNotice" class="text-center text-muted py-4">
                            Pilih referensi Penerimaan Pembelian di atas untuk menampilkan barang beserta jumlah yang tersedia untuk diretur.
                        </div>

                        <div class="table-responsive d-none" id="returnItemsWrap">
                            <table class="table table-bordered bg-white align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th style="min-width:210px;">Barang &amp; Batch</th>
                                        <th class="text-center" style="width:95px;">Kondisi</th>
                                        <th class="text-end" style="width:110px;">Tersedia Retur</th>
                                        <th class="text-end" style="width:105px;">Stok Gudang</th>
                                        <th style="width:120px;">Jml Retur</th>
                                        <th class="text-end" style="width:130px;">Harga Satuan</th>
                                        <th class="text-end" style="width:140px;">Subtotal Retur</th>
                                        <th style="min-width:150px;">Alasan Item</th>
                                    </tr>
                                </thead>
                                <tbody id="returnItemsBody"></tbody>
                                <tfoot>
                                    <tr class="table-light">
                                        <th colspan="6" class="text-end">Total Nilai Retur</th>
                                        <th class="text-end text-primary fs-6 text-nowrap" id="returnGrandTotal">Rp 0</th>
                                        <th></th>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-primary" id="btnSubmitReturn" disabled>
                            <i class="bi bi-send me-1"></i>Simpan Pengajuan Retur
                        </button>
                        <button type="button" class="btn btn-light" data-bs-toggle="collapse" data-bs-target="#collapseFormReturn">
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
        <span>Riwayat Retur Pembelian <span class="badge text-bg-light ms-1"><?= number_format($total, 0, ',', '.') ?></span></span>
    </div>
    <div class="card-body border-bottom">
        <form method="get" action="<?= e(url('modules/pengadaan/retur.php')) ?>" class="row g-2 align-items-center">
            <div class="col-md-5">
                <input type="text" name="q" class="form-control" value="<?= e($q) ?>"
                       placeholder="Cari no. retur, no. penerimaan, no. PO, pemasok, alasan...">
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
                    <a href="<?= e(url('modules/pengadaan/retur.php')) ?>" class="btn btn-light">Reset</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>No. Retur</th>
                    <th>Tanggal</th>
                    <th>Ref. Penerimaan / PO</th>
                    <th>Pemasok</th>
                    <th>Gudang</th>
                    <th>Alasan Retur</th>
                    <th class="text-center">Item</th>
                    <th class="text-end">Nilai Retur</th>
                    <th>Status</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr>
                    <td colspan="10" class="text-center text-muted py-4">Belum ada data retur pembelian.</td>
                </tr>
            <?php endif; ?>
            <?php foreach ($rows as $r): ?>
                <?php
                    $retId = (int) $r['id'];
                    $shortReason = mb_strlen((string) $r['reason']) > 55
                        ? mb_substr((string) $r['reason'], 0, 55) . '...'
                        : (string) $r['reason'];
                ?>
                <tr>
                    <td class="text-nowrap"><code><?= e($r['return_no']) ?></code></td>
                    <td class="text-nowrap"><?= e(format_tanggal($r['return_date'])) ?></td>
                    <td class="text-nowrap">
                        <div><code><?= e($r['receipt_no']) ?></code></div>
                        <?php if (!empty($r['po_no'])): ?>
                            <div class="small text-muted">PO: <?= e($r['po_no']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td><?= e($r['supplier_name']) ?></td>
                    <td><?= e($r['warehouse_name']) ?></td>
                    <td><?= e($shortReason) ?></td>
                    <td class="text-center text-nowrap"><?= (int) $r['item_count'] ?> brg (<?= (int) $r['total_qty'] ?>)</td>
                    <td class="text-end text-nowrap fw-semibold"><?= e(format_rupiah($r['total_amount'])) ?></td>
                    <td class="text-nowrap"><?= $statusBadge($r['status']) ?></td>
                    <td class="text-end text-nowrap">
                        <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                            <button type="button" class="btn btn-sm btn-outline-primary btn-return-detail"
                                    data-return-id="<?= $retId ?>" title="Lihat Detail Retur">
                                <i class="bi bi-eye"></i> Detail
                            </button>

                            <?php if ($canApprove && $r['status'] === 'menunggu'): ?>
                                <form method="post" action="<?= e(url('modules/pengadaan/retur.php')) ?>" class="d-inline"
                                      data-confirm="Setujui retur <?= e($r['return_no']) ?>? Barang yang berasal dari stok gudang akan otomatis dikurangi di Kartu Stok."
                                      data-confirm-title="Setujui Retur Pembelian?"
                                      data-confirm-ok="Ya, Setujui"
                                      data-confirm-variant="success">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="approve">
                                    <input type="hidden" name="return_id" value="<?= $retId ?>">
                                    <button type="submit" class="btn btn-sm btn-success" title="Setujui Retur">
                                        <i class="bi bi-check-lg"></i> Setujui
                                    </button>
                                </form>

                                <button type="button" class="btn btn-sm btn-outline-danger btn-return-reject"
                                        data-return-id="<?= $retId ?>"
                                        data-return-no="<?= e($r['return_no']) ?>"
                                        title="Tolak Retur">
                                    <i class="bi bi-x-lg"></i> Tolak
                                </button>
                            <?php endif; ?>

                            <?php if ($canCreate && $r['status'] === 'disetujui'): ?>
                                <form method="post" action="<?= e(url('modules/pengadaan/retur.php')) ?>" class="d-inline"
                                      data-confirm="Tandai retur <?= e($r['return_no']) ?> sudah dikirim ke pemasok <?= e($r['supplier_name']) ?>?"
                                      data-confirm-title="Kirim Retur ke Pemasok?"
                                      data-confirm-ok="Ya, Kirim"
                                      data-confirm-variant="primary">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="send_supplier">
                                    <input type="hidden" name="return_id" value="<?= $retId ?>">
                                    <button type="submit" class="btn btn-sm btn-primary" title="Kirim ke Pemasok">
                                        <i class="bi bi-send"></i> Kirim
                                    </button>
                                </form>
                            <?php endif; ?>

                            <?php if ($canCreate && in_array($r['status'], ['disetujui', 'dikirim_ke_supplier'], true)): ?>
                                <form method="post" action="<?= e(url('modules/pengadaan/retur.php')) ?>" class="d-inline"
                                      data-confirm="Tandai retur <?= e($r['return_no']) ?> telah selesai diproses oleh pemasok?"
                                      data-confirm-title="Selesaikan Retur?"
                                      data-confirm-ok="Selesai"
                                      data-confirm-variant="success">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="complete">
                                    <input type="hidden" name="return_id" value="<?= $retId ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-success" title="Selesaikan Retur">
                                        <i class="bi bi-check2-all"></i> Selesai
                                    </button>
                                </form>
                            <?php endif; ?>

                            <?php if (($canCreate || $canApprove) && $r['status'] === 'menunggu'): ?>
                                <form method="post" action="<?= e(url('modules/pengadaan/retur.php')) ?>" class="d-inline"
                                      data-confirm="Pengajuan retur <?= e($r['return_no']) ?> akan dibatalkan."
                                      data-confirm-title="Batalkan Retur?"
                                      data-confirm-ok="Batalkan"
                                      data-confirm-variant="warning">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="cancel">
                                    <input type="hidden" name="return_id" value="<?= $retId ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-warning" title="Batalkan Retur">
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
            <nav aria-label="Navigasi halaman Retur Pembelian">
                <ul class="pagination pagination-sm mb-0">
                    <?php
                    $buildPageUrl = static function (int $p): string {
                        return url('modules/pengadaan/retur.php?' . http_build_query(array_merge($_GET, ['page' => $p])));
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

<!-- Modal Detail Retur Pembelian -->
<div class="modal fade" id="modalReturnDetail" tabindex="-1" aria-labelledby="modalReturnDetailLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalReturnDetailLabel">Detail Retur Pembelian</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2 mb-3 small">
                    <div class="col-md-6">
                        <div><span class="text-muted">No. Retur:</span> <code id="detRetNo">-</code></div>
                        <div><span class="text-muted">Tanggal Retur:</span> <strong id="detRetDate">-</strong></div>
                        <div><span class="text-muted">Ref. Penerimaan:</span> <code id="detRetReceipt">-</code> (PO: <code id="detRetPo">-</code>)</div>
                        <div><span class="text-muted">Pemasok:</span> <strong id="detRetSupplier">-</strong></div>
                    </div>
                    <div class="col-md-6">
                        <div><span class="text-muted">Gudang Terkait:</span> <strong id="detRetWarehouse">-</strong></div>
                        <div><span class="text-muted">Penyelesaian:</span> <strong id="detRetResolution">-</strong></div>
                        <div><span class="text-muted">Status:</span> <strong id="detRetStatus">-</strong></div>
                        <div><span class="text-muted">Diajukan oleh:</span> <strong id="detRetCreator">-</strong> &middot; Diproses: <strong id="detRetApprover">-</strong> (<span id="detRetApprovedAt">-</span>)</div>
                    </div>
                    <div class="col-12 mt-2">
                        <div class="p-2 rounded bg-light border">
                            <div><span class="text-muted">Alasan Retur:</span> <strong id="detRetReason">-</strong></div>
                            <div class="mt-1"><span class="text-muted">Catatan:</span> <span id="detRetNotes">-</span></div>
                        </div>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Kode</th>
                                <th>Nama Barang</th>
                                <th>Kondisi Asal</th>
                                <th class="text-end">Jumlah</th>
                                <th class="text-end">Harga Satuan</th>
                                <th class="text-end">Subtotal</th>
                                <th>No. Batch</th>
                                <th>Ref. Kartu Stok</th>
                                <th>Alasan Item</th>
                            </tr>
                        </thead>
                        <tbody id="detRetItemsBody"></tbody>
                        <tfoot>
                            <tr class="table-light">
                                <th colspan="5" class="text-end">Total Nilai Retur</th>
                                <th class="text-end text-primary text-nowrap" id="detRetGrandTotal">Rp 0</th>
                                <th colspan="3"></th>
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
<!-- Modal Tolak Retur Pembelian -->
<div class="modal fade" id="modalReturnReject" tabindex="-1" aria-labelledby="modalReturnRejectLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" action="<?= e(url('modules/pengadaan/retur.php')) ?>" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reject">
            <input type="hidden" name="return_id" id="rejectReturnId" value="">
            <div class="modal-header">
                <h5 class="modal-title" id="modalReturnRejectLabel">Tolak Retur Pembelian</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">Anda akan menolak pengajuan retur <code id="rejectReturnNo"></code>.</p>
                <label for="rejectReturnReasonInput" class="form-label">Alasan Penolakan *</label>
                <textarea id="rejectReturnReasonInput" name="reject_reason" class="form-control" rows="3" maxlength="255"
                          placeholder="Tuliskan alasan penolakan retur pembelian ini..." required></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-danger">Tolak Retur</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php
$jsonReceipts = json_encode($receiptRefMap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$jsonReturns  = json_encode($returnModalPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

$pageScripts = <<<HTML
<script>
(function () {
    var receiptsMap = {$jsonReceipts};
    var returnsData = {$jsonReturns};

    function formatRupiah(num) {
        var val = Number(num) || 0;
        return 'Rp ' + val.toLocaleString('id-ID', { maximumFractionDigits: 2 });
    }

    var poFilter = document.getElementById('poFilterSelect');
    var recSelect = document.getElementById('purchase_receipt_id');
    var supDisplay = document.getElementById('returnSupplierDisplay');
    var whDisplay = document.getElementById('returnWarehouseDisplay');
    var emptyNotice = document.getElementById('returnEmptyNotice');
    var itemsWrap = document.getElementById('returnItemsWrap');
    var itemsBody = document.getElementById('returnItemsBody');
    var grandTotalEl = document.getElementById('returnGrandTotal');
    var btnSubmit = document.getElementById('btnSubmitReturn');

    function recalcReturnTotal() {
        if (!itemsBody || !grandTotalEl) return;
        var total = 0;
        itemsBody.querySelectorAll('tr').forEach(function (tr) {
            var qtyInput = tr.querySelector('.ret-qty');
            var price = parseFloat(tr.getAttribute('data-price')) || 0;
            var qty = Math.max(0, parseFloat(qtyInput ? qtyInput.value : 0) || 0);
            var sub = qty * price;
            var subCell = tr.querySelector('.ret-sub');
            if (subCell) subCell.textContent = formatRupiah(sub);
            total += sub;
        });
        grandTotalEl.textContent = formatRupiah(total);
    }

    function renderReceiptItems(recId) {
        if (!itemsBody || !emptyNotice || !itemsWrap || !btnSubmit) return;
        itemsBody.innerHTML = '';

        var rec = receiptsMap[recId];
        if (!rec) {
            if (supDisplay) supDisplay.value = '-';
            if (whDisplay) whDisplay.value = '-';
            emptyNotice.textContent = 'Pilih referensi Penerimaan Pembelian di atas untuk menampilkan barang beserta jumlah yang tersedia untuk diretur.';
            emptyNotice.classList.remove('d-none');
            itemsWrap.classList.add('d-none');
            btnSubmit.disabled = true;
            recalcReturnTotal();
            return;
        }

        if (supDisplay) supDisplay.value = rec.supplier_text;
        if (whDisplay) whDisplay.value = rec.warehouse_text;

        if (!rec.items || rec.items.length === 0) {
            emptyNotice.textContent = 'Tidak ada rincian barang pada penerimaan ini.';
            emptyNotice.classList.remove('d-none');
            itemsWrap.classList.add('d-none');
            btnSubmit.disabled = true;
            return;
        }

        emptyNotice.classList.add('d-none');
        itemsWrap.classList.remove('d-none');

        var hasReturnable = false;

        rec.items.forEach(function (it) {
            if (it.max_return > 0) hasReturnable = true;

            var tr = document.createElement('tr');
            tr.setAttribute('data-price', String(it.unit_price));

            // 1. Barang & Batch
            var tdItem = document.createElement('td');
            var hidPrd = document.createElement('input');
            hidPrd.type = 'hidden';
            hidPrd.name = 'prd_id[]';
            hidPrd.value = String(it.prd_id);
            tdItem.appendChild(hidPrd);

            var nameDiv = document.createElement('div');
            nameDiv.className = 'fw-semibold';
            nameDiv.textContent = it.item_name;
            tdItem.appendChild(nameDiv);

            var metaDiv = document.createElement('div');
            metaDiv.className = 'small text-muted';
            metaDiv.textContent = it.item_code + ' • Batch: ' + it.batch_no;
            tdItem.appendChild(metaDiv);
            tr.appendChild(tdItem);

            // 2. Kondisi penerimaan
            var tdCond = document.createElement('td');
            tdCond.className = 'text-center text-nowrap';
            var condSpan = document.createElement('span');
            condSpan.className = 'badge ' + (it.item_condition === 'baik' ? 'text-bg-success-subtle text-success border border-success-subtle' : 'text-bg-danger-subtle text-danger border border-danger-subtle');
            condSpan.textContent = it.item_condition === 'baik' ? 'Baik (Stok)' : 'Rusak';
            tdCond.appendChild(condSpan);
            tr.appendChild(tdCond);

            // 3. Tersedia untuk retur
            var tdAvail = document.createElement('td');
            tdAvail.className = 'text-end text-nowrap';
            tdAvail.textContent = it.avail_return + ' / ' + it.quantity_received + ' ' + it.unit_name;
            tr.appendChild(tdAvail);

            // 4. Stok Gudang Saat Ini
            var tdStock = document.createElement('td');
            tdStock.className = 'text-end text-nowrap';
            tdStock.textContent = it.is_good_stock ? (it.warehouse_stock + ' ' + it.unit_name) : 'Non-stok';
            tr.appendChild(tdStock);

            // 5. Jumlah Retur
            var tdQty = document.createElement('td');
            var inQty = document.createElement('input');
            inQty.type = 'number';
            inQty.name = 'return_qty[]';
            inQty.className = 'form-control form-control-sm text-end ret-qty';
            inQty.min = '0';
            inQty.max = String(it.max_return);
            inQty.value = '0';
            if (it.max_return <= 0) {
                inQty.readOnly = true;
            }
            tdQty.appendChild(inQty);
            tr.appendChild(tdQty);

            // 6. Harga Satuan
            var tdPrice = document.createElement('td');
            tdPrice.className = 'text-end text-nowrap';
            tdPrice.textContent = formatRupiah(it.unit_price);
            tr.appendChild(tdPrice);

            // 7. Subtotal Retur
            var tdSub = document.createElement('td');
            tdSub.className = 'text-end text-nowrap fw-semibold ret-sub';
            tdSub.textContent = 'Rp 0';
            tr.appendChild(tdSub);

            // 8. Alasan Item
            var tdReason = document.createElement('td');
            var inReason = document.createElement('input');
            inReason.type = 'text';
            inReason.name = 'item_reason[]';
            inReason.className = 'form-control form-control-sm';
            inReason.maxLength = 255;
            inReason.placeholder = 'Opsional';
            tdReason.appendChild(inReason);
            tr.appendChild(tdReason);

            itemsBody.appendChild(tr);
        });

        btnSubmit.disabled = !hasReturnable;
        recalcReturnTotal();
    }

    if (poFilter && recSelect) {
        poFilter.addEventListener('change', function () {
            var poId = poFilter.value;
            var firstMatch = '';
            Array.from(recSelect.options).forEach(function (opt) {
                if (!opt.value) return;
                var match = (!poId || opt.getAttribute('data-po-id') === poId);
                opt.hidden = !match;
                if (match && !firstMatch) firstMatch = opt.value;
            });
            if (poId && firstMatch) {
                recSelect.value = firstMatch;
            } else if (!poId) {
                recSelect.value = '';
            } else {
                recSelect.value = '';
            }
            renderReceiptItems(recSelect.value);
        });
    }

    if (recSelect) {
        recSelect.addEventListener('change', function () {
            renderReceiptItems(recSelect.value);
        });
        if (itemsBody) {
            itemsBody.addEventListener('input', function (e) {
                if (e.target.classList.contains('ret-qty')) {
                    recalcReturnTotal();
                }
            });
        }
        if (recSelect.value) {
            renderReceiptItems(recSelect.value);
        }
    }

    // ---- Modal Detail Retur ----
    var detailModalEl = document.getElementById('modalReturnDetail');
    var detailModal = detailModalEl ? new bootstrap.Modal(detailModalEl) : null;

    document.querySelectorAll('.btn-return-detail').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!detailModal) return;
            var data = returnsData[btn.getAttribute('data-return-id')];
            if (!data) return;

            document.getElementById('detRetNo').textContent = data.return_no;
            document.getElementById('detRetDate').textContent = data.return_date;
            document.getElementById('detRetReceipt').textContent = data.receipt_no;
            document.getElementById('detRetPo').textContent = data.po_no;
            document.getElementById('detRetSupplier').textContent = data.supplier_name;
            document.getElementById('detRetWarehouse').textContent = data.warehouse;
            document.getElementById('detRetResolution').textContent = data.resolution;
            document.getElementById('detRetStatus').textContent = data.status_label;
            document.getElementById('detRetCreator').textContent = data.creator_name;
            document.getElementById('detRetApprover').textContent = data.approver_name;
            document.getElementById('detRetApprovedAt').textContent = data.approved_at;
            document.getElementById('detRetReason').textContent = data.reason;
            document.getElementById('detRetNotes').textContent = data.notes;
            document.getElementById('detRetGrandTotal').textContent = formatRupiah(data.total_amount);

            var body = document.getElementById('detRetItemsBody');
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
                    var condLabel = it.receipt_condition === 'baik' ? 'Baik (Stok)' : 'Rusak';
                    var cells = [
                        { text: it.item_code, cls: 'text-nowrap' },
                        { text: it.item_name, cls: '' },
                        { text: condLabel, cls: 'text-nowrap' },
                        { text: it.quantity + ' ' + it.unit_name, cls: 'text-end text-nowrap fw-semibold' },
                        { text: formatRupiah(it.unit_price), cls: 'text-end text-nowrap' },
                        { text: formatRupiah(it.subtotal), cls: 'text-end text-nowrap fw-semibold' },
                        { text: it.batch_no, cls: 'text-nowrap' },
                        { text: it.stock_trx_no, cls: 'text-nowrap' },
                        { text: it.reason, cls: 'small text-muted' }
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

    // ---- Modal Tolak Retur ----
    var rejectModalEl = document.getElementById('modalReturnReject');
    var rejectModal = rejectModalEl ? new bootstrap.Modal(rejectModalEl) : null;
    document.querySelectorAll('.btn-return-reject').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!rejectModal) return;
            document.getElementById('rejectReturnId').value = btn.getAttribute('data-return-id') || '';
            document.getElementById('rejectReturnNo').textContent = btn.getAttribute('data-return-no') || '';
            document.getElementById('rejectReturnReasonInput').value = '';
            rejectModal.show();
        });
    });
})();
</script>
HTML;
require __DIR__ . '/../../layouts/footer.php';
?>
