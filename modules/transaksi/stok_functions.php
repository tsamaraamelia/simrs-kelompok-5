<?php
/**
 * SATU-SATUNYA pintu untuk mengubah stock.quantity (Anggota 3).
 * Dipakai juga oleh Anggota 4 saat penerimaan pembelian.
 *
 * Contoh (penerimaan pembelian):
 *   require_once __DIR__ . '/../transaksi/stok_functions.php';
 *   $pdo->beginTransaction();
 *   $trx = stok_catat('barang_masuk', 'BM', $itemId, $warehouseId, $qty, [
 *       'source' => $namaPemasok, 'unit_price' => $harga, 'ref_type' => 'purchase_receipt', 'ref_id' => $receiptId,
 *   ]);
 *   $pdo->commit();
 *   // $trx = ['id' => ..., 'no' => 'BM-202612-0001', 'balance' => ...]
 */
defined('APP_NAME') || exit;

/** Jenis transaksi => arah perubahan stok. */
const STOK_ARAH = [
    'barang_masuk'  => 1,  'barang_keluar' => -1,
    'mutasi_masuk'  => 1,  'mutasi_keluar' => -1,
    'masuk'         => 1,  'keluar'        => -1,   // koreksi: pembatalan / stok opname
];

/**
 * Ubah stok dan catat di kartu stok. WAJIB dipanggil di dalam $pdo->beginTransaction().
 * $qty selalu positif. Melempar RuntimeException (pesan aman ditampilkan) jika stok tidak cukup.
 */
function stok_catat(string $type, string $prefix, int $itemId, int $warehouseId, int $qty, array $data = []): array
{
    global $pdo;
    if (!$pdo->inTransaction()) {
        throw new LogicException('stok_catat() harus dipanggil di dalam database transaction.');
    }
    if (!isset(STOK_ARAH[$type]) || $qty < 1) {
        throw new InvalidArgumentException('Jenis transaksi atau jumlah tidak valid.');
    }

    // Pastikan baris stok ada, lalu kunci sampai commit supaya dua petugas tidak saling menimpa
    $pdo->prepare('INSERT INTO stock (item_id, warehouse_id, quantity) VALUES (?, ?, 0)
                   ON DUPLICATE KEY UPDATE quantity = quantity')
        ->execute([$itemId, $warehouseId]);
    $stmt = $pdo->prepare('SELECT quantity FROM stock WHERE item_id = ? AND warehouse_id = ? FOR UPDATE');
    $stmt->execute([$itemId, $warehouseId]);
    $current = (int) $stmt->fetchColumn();

    $balance = $current + STOK_ARAH[$type] * $qty;
    if ($balance < 0) {
        throw new RuntimeException("Stok tidak cukup. Tersedia {$current}, dibutuhkan {$qty}.");
    }
    $pdo->prepare('UPDATE stock SET quantity = ? WHERE item_id = ? AND warehouse_id = ?')
        ->execute([$balance, $itemId, $warehouseId]);

    $no = generate_number($prefix, 'stock_transactions', 'transaction_no');
    $row = array_merge([
        'transaction_no'   => $no,
        'transaction_type' => $type,
        'transaction_date' => date('Y-m-d H:i:s'),
        'item_id'          => $itemId,
        'warehouse_id'     => $warehouseId,
        'quantity'         => $qty,
        'balance_after'    => $balance,
        'created_by'       => (int) $_SESSION['user_id'],
    ], array_intersect_key($data, array_flip([
        'transaction_date', 'unit_price', 'source', 'hospital_unit_id', 'invoice_no', 'batch_no',
        'expiry_date', 'proof_file', 'notes', 'ref_type', 'ref_id', 'reversal_of', 'form_token',
    ])));

    $columns = implode(', ', array_keys($row));
    $marks   = implode(', ', array_fill(0, count($row), '?'));
    $pdo->prepare("INSERT INTO stock_transactions ({$columns}) VALUES ({$marks})")->execute(array_values($row));

    return ['id' => (int) $pdo->lastInsertId(), 'no' => $no, 'balance' => $balance];
}

/**
 * Batalkan barang masuk dengan baris pembalik (data asli tetap ada).
 * WAJIB di dalam database transaction.
 */
function stok_batalkan_masuk(int $id, string $reason): array
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM stock_transactions WHERE id = ? AND transaction_type = 'barang_masuk' FOR UPDATE");
    $stmt->execute([$id]);
    $trx = $stmt->fetch();
    if (!$trx) {
        throw new RuntimeException('Transaksi tidak ditemukan.');
    }
    if ($trx['ref_type'] !== null) {
        throw new RuntimeException('Transaksi ini berasal dari modul lain, batalkan dari modul asalnya.');
    }
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM stock_transactions WHERE reversal_of = ?');
    $stmt->execute([$id]);
    if ($stmt->fetchColumn()) {
        throw new RuntimeException('Transaksi ini sudah dibatalkan.');
    }

    $result = stok_catat('keluar', 'BTL', (int) $trx['item_id'], (int) $trx['warehouse_id'], (int) $trx['quantity'], [
        'unit_price'  => $trx['unit_price'],
        'notes'       => mb_substr('Batal ' . $trx['transaction_no'] . ': ' . $reason, 0, 255),
        'ref_type'    => 'reversal',
        'ref_id'      => $id,
        'reversal_of' => $id,
    ]);
    return $result + ['original' => $trx];
}

/** Batalkan satu baris barang keluar: stok dikembalikan lewat baris pembalik. WAJIB di dalam transaction. */
function stok_batalkan_keluar(int $id, string $reason): array
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM stock_transactions WHERE id = ? AND transaction_type = 'barang_keluar' FOR UPDATE");
    $stmt->execute([$id]);
    $trx = $stmt->fetch();
    if (!$trx) {
        throw new RuntimeException('Transaksi tidak ditemukan.');
    }
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM stock_transactions WHERE reversal_of = ?');
    $stmt->execute([$id]);
    if ($stmt->fetchColumn()) {
        throw new RuntimeException('Transaksi ini sudah dibatalkan.');
    }
    $result = stok_catat('masuk', 'BTL', (int) $trx['item_id'], (int) $trx['warehouse_id'], (int) $trx['quantity'], [
        'unit_price'  => $trx['unit_price'],
        'notes'       => mb_substr('Batal ' . $trx['transaction_no'] . ': ' . $reason, 0, 255),
        'ref_type'    => 'reversal',
        'ref_id'      => $id,
        'reversal_of' => $id,
    ]);
    return $result + ['original' => $trx];
}
