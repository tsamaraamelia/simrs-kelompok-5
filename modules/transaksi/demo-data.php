<?php
/**
 * Pengisi DATA DEMO (Anggota 3): tambahan unit/poli + transaksi barang masuk & keluar.
 * Hanya bisa dijalankan dari terminal:  C:\xampp\php\php.exe modules/transaksi/demo-data.php
 * Tambahkan kata "ulang" di akhir perintah untuk membuat ulang transaksi demo.
 * Stok saat ini tidak berubah (setiap barang masuk demo dikeluarkan lagi).
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/stok_functions.php';

$admin = (int) $pdo->query("SELECT id FROM users WHERE username = 'admin'")->fetchColumn();
if (!$admin) { exit("User admin tidak ditemukan. Import dulu database/01 dan 02.\n"); }
$_SESSION['user_id'] = $admin;
mt_srand(2026); // angka acak yang selalu sama di semua laptop

/* ---------- 1. Unit / poli ---------- */
$units = ['Poliklinik Anak', 'Poliklinik Penyakit Dalam', 'Poliklinik Kandungan', 'Poliklinik Gigi', 'Poliklinik Mata',
    'Poliklinik THT', 'Poliklinik Jantung', 'Poliklinik Saraf', 'Poliklinik Bedah', 'Poliklinik Kulit dan Kelamin',
    'Poliklinik Paru', 'Poliklinik Orthopedi', 'Intensive Care Unit (ICU)', 'Instalasi Radiologi',
    'Instalasi Farmasi', 'Rawat Inap Melati', 'Rawat Inap Anggrek'];

$pdo->beginTransaction();
$find = $pdo->prepare('SELECT COUNT(*) FROM hospital_units WHERE unit_name = ?');
$add  = $pdo->prepare('INSERT INTO hospital_units (unit_code, unit_name, room_name, person_in_charge, location, is_active, created_by) VALUES (?,?,?,?,?,1,?)');
$newUnits = 0;
foreach ($units as $name) {
    $find->execute([$name]);
    if ($find->fetchColumn()) { continue; }
    $add->execute([generate_number('UNT', 'hospital_units', 'unit_code', false), $name, 'Ruang ' . $name, 'PJ ' . $name . ' (demo)', 'Gedung A (demo)', $admin]);
    $newUnits++;
}
$pdo->commit();
echo "Unit baru ditambahkan: {$newUnits}\n";

/* ---------- 2. Transaksi barang masuk & keluar ---------- */
if (($argv[1] ?? '') === 'ulang') {
    // Hanya baris demo yang dihapus; data asli tidak disentuh, stok tidak berubah (jumlah demo saling meniadakan)
    if ($pdo->query("SELECT COUNT(*) FROM stock_transactions r JOIN stock_transactions d ON d.id = r.reversal_of WHERE d.notes LIKE '[demo]%'")->fetchColumn()) {
        exit("Ada transaksi demo yang sudah dibatalkan, jadi tidak bisa dibuat ulang.\n");
    }
    echo 'Transaksi demo lama dihapus: ' . $pdo->exec("DELETE FROM stock_transactions WHERE notes LIKE '[demo]%'") . " baris.\n";
}
if ($pdo->query("SELECT COUNT(*) FROM stock_transactions WHERE notes LIKE '[demo]%'")->fetchColumn()) {
    exit("Transaksi demo sudah ada, tidak ditambah lagi.\n");
}

$unitIds   = $pdo->query('SELECT id FROM hospital_units WHERE is_active = 1')->fetchAll(PDO::FETCH_COLUMN);
$suppliers = $pdo->query('SELECT company_name FROM suppliers WHERE is_active = 1')->fetchAll(PDO::FETCH_COLUMN) ?: ['Pemasok Demo'];
$pairs     = $pdo->query('SELECT s.item_id, s.warehouse_id, i.unit_price, i.has_expiry, i.expiry_date, i.max_stock
    FROM stock s JOIN items i ON i.id = s.item_id WHERE i.is_active = 1 ORDER BY s.item_id, s.warehouse_id')->fetchAll();
if (!$pairs || !$unitIds) { exit("Data stok atau unit masih kosong. Import dulu database/02.\n"); }

// Semua tanggal demo dibuat SEBELUM transaksi asli pertama
$first = $pdo->query('SELECT MIN(transaction_date) FROM stock_transactions')->fetchColumn();
$end   = strtotime(min(date('Y-m-d'), $first ? substr($first, 0, 10) : date('Y-m-d')) . ' -1 day');
$start = strtotime(date('Y-m-01', strtotime('-5 months')));

$events = [];
$span = intdiv(strtotime(date('Y-m-d', $end)) - $start, 86400); // hari terakhir data demo
foreach ($pairs as $p) {
    $phase = mt_rand(0, 12); // supaya tiap barang jatuh di hari berbeda dan grafiknya merata
    for ($d = $phase; $d < $span; $d += 13) { // satu siklus: masuk, lalu keluar dua kali
        $qty = mt_rand(2, max(3, intdiv((int) $p['max_stock'], 6)));
        $out = intdiv($qty, 2) ?: 1;
        $events[] = [$start + 86400 * $d + 3600 * mt_rand(8, 11), 'barang_masuk', 'BM', $qty, $p];
        $events[] = [$start + 86400 * min($span, $d + mt_rand(1, 4)) + 3600 * mt_rand(13, 14), 'barang_keluar', 'BK', $out, $p];
        $events[] = [$start + 86400 * min($span, $d + mt_rand(5, 8)) + 3600 * mt_rand(15, 16), 'barang_keluar', 'BK', $qty - $out, $p];
    }
}
usort($events, fn($a, $b) => $a[0] <=> $b[0]);

$pdo->beginTransaction();
// Saldo sebelum transaksi asli pertama, per barang + gudang
$opening = [];
$q = $pdo->prepare('SELECT quantity FROM stock WHERE item_id = ? AND warehouse_id = ?');
$r = $pdo->prepare('SELECT transaction_type, quantity FROM stock_transactions WHERE item_id = ? AND warehouse_id = ?');
foreach ($pairs as $p) {
    $q->execute([$p['item_id'], $p['warehouse_id']]);
    $bal = (int) $q->fetchColumn();
    $r->execute([$p['item_id'], $p['warehouse_id']]);
    foreach ($r->fetchAll() as $t) { $bal -= STOK_ARAH[$t['transaction_type']] * (int) $t['quantity']; }
    $opening[$p['item_id'] . '-' . $p['warehouse_id']] = max(0, $bal);
}

$counter = [];
$fix = $pdo->prepare('UPDATE stock_transactions SET balance_after = ?, transaction_no = ?, created_at = ? WHERE id = ?');
$total = 0;
foreach ($events as [$time, $type, $prefix, $qty, $p]) {
    if ($qty < 1) { continue; }
    $date = date('Y-m-d H:i:s', $time);
    $data = ['transaction_date' => $date, 'unit_price' => $p['unit_price'], 'notes' => '[demo] Data contoh'];
    if ($type === 'barang_masuk') {
        $data += ['source' => $suppliers[array_rand($suppliers)], 'invoice_no' => 'INV-DEMO-' . str_pad((string) ++$total, 4, '0', STR_PAD_LEFT)];
        if ($p['has_expiry']) { $data += ['batch_no' => 'BATCH-DEMO-' . date('ym', $time), 'expiry_date' => $p['expiry_date']]; }
    } else {
        $data += ['hospital_unit_id' => $unitIds[array_rand($unitIds)]];
    }
    $trx = stok_catat($type, $prefix, (int) $p['item_id'], (int) $p['warehouse_id'], $qty, $data);

    $key = $p['item_id'] . '-' . $p['warehouse_id'];
    $opening[$key] += STOK_ARAH[$type] * $qty;
    // Nomor dokumen mengikuti bulan transaksinya
    $no = $trx['no'];
    if (date('Ym', $time) !== date('Ym')) {
        $head = $prefix . '-' . date('Ym', $time) . '-';
        $counter[$head] = ($counter[$head] ?? 0) + 1;
        $no = $head . str_pad((string) $counter[$head], 4, '0', STR_PAD_LEFT);
    }
    $fix->execute([$opening[$key], $no, $date, $trx['id']]);
}
$pdo->commit();
echo "Selesai. Transaksi demo masuk & keluar: " . count($events) . " baris.\n";
