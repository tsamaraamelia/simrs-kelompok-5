<?php
/**
 * FUNGSI BANTU BERSAMA (milik Anggota 1)
 * ------------------------------------------------------------------
 * Semua anggota memakai fungsi-fungsi ini supaya perilaku aplikasi seragam.
 * Mau menambah/mengubah fungsi di sini? Buat Pull Request dan minta review
 * Anggota 1, karena perubahan di file ini berdampak ke semua modul.
 */

/** Escape output HTML. Pakai SETIAP kali menampilkan data dari database/user. */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/** Membuat URL absolut dari path relatif proyek. Contoh: url('modules/transaksi/barang-masuk.php') */
function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

/* ---------------------------------------------------------------
 * Pesan flash (muncul sekali setelah redirect)
 * ------------------------------------------------------------- */

/** $type: success | danger | warning | info */
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function get_flashes(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

/* ---------------------------------------------------------------
 * CSRF: wajib di setiap form POST
 *   Di form   : <?= csrf_field() ?>
 *   Di proses : verify_csrf();
 * ------------------------------------------------------------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? $_GET['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(419);
        exit('Permintaan tidak valid (token CSRF). Muat ulang halaman lalu coba lagi.');
    }
}

/* ---------------------------------------------------------------
 * AUDIT LOG
 * Panggil setiap ada aksi penting: tambah, ubah, hapus, setujui, tolak, batalkan.
 *   log_activity('create', 'transaksi', 'Barang masuk BM-202612-0001', 'stock_transactions', $id);
 * ------------------------------------------------------------- */

function log_activity(string $action, string $module, string $description, ?string $refTable = null, $refId = null): void
{
    global $pdo;
    $stmt = $pdo->prepare(
        'INSERT INTO audit_logs (user_id, action, module, description, ref_table, ref_id, ip_address, user_agent)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $_SESSION['user_id'] ?? null,
        $action,
        $module,
        $description,
        $refTable,
        $refId,
        $_SERVER['REMOTE_ADDR'] ?? null,
        substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255),
    ]);
}

/* ---------------------------------------------------------------
 * NOTIFIKASI
 * Kirim ke satu user:
 *   notify_user($userId, 'permintaan', 'Permintaan baru', 'Unit IGD meminta 10 box masker', 'modules/transaksi/permintaan-detail.php?id=5');
 * Kirim ke semua user aktif dengan role tertentu:
 *   notify_role(ROLE_PETUGAS_GUDANG, 'stok_minimum', 'Stok menipis', 'Masker bedah tersisa 5 box', 'modules/gudang/stok.php');
 * Tipe yang disepakati: stok_minimum, permintaan, kalibrasi, pengadaan, pemeliharaan, sistem
 * ------------------------------------------------------------- */

function notify_user(int $userId, string $type, string $title, string $message, ?string $link = null): void
{
    global $pdo;
    $stmt = $pdo->prepare('INSERT INTO notifications (user_id, type, title, message, link) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$userId, $type, $title, $message, $link]);
}

function notify_role(string $roleCode, string $type, string $title, string $message, ?string $link = null): void
{
    global $pdo;
    $stmt = $pdo->prepare(
        'INSERT INTO notifications (user_id, type, title, message, link)
         SELECT u.id, ?, ?, ?, ? FROM users u
         JOIN roles r ON r.id = u.role_id
         WHERE r.code = ? AND u.is_active = 1'
    );
    $stmt->execute([$type, $title, $message, $link, $roleCode]);
}

/* ---------------------------------------------------------------
 * PENOMORAN OTOMATIS
 * Nomor transaksi (reset tiap bulan)  -> PREFIX-YYYYMM-0001
 *   $no = generate_number('BM', 'stock_transactions', 'transaction_no');
 * Kode master (tidak reset)           -> PREFIX-00001
 *   $kode = generate_number('BRG', 'items', 'item_code', false);
 * Syarat: kolom tujuan harus UNIQUE di database, supaya tidak ada nomor ganda.
 * Panggil di dalam $pdo->beginTransaction() agar baris terakhir terkunci (FOR UPDATE).
 * Daftar prefix yang disepakati ada di README bagian "Konvensi".
 * ------------------------------------------------------------- */

function generate_number(string $prefix, string $table, string $column, bool $monthly = true): string
{
    global $pdo;
    if (!preg_match('/^[a-z_]+$/', $table) || !preg_match('/^[a-z_]+$/', $column) || !preg_match('/^[A-Z]+$/', $prefix)) {
        throw new InvalidArgumentException('Prefix/nama tabel/kolom tidak valid.');
    }
    $head   = $monthly ? $prefix . '-' . date('Ym') . '-' : $prefix . '-';
    $digits = $monthly ? 4 : 5;

    $stmt = $pdo->prepare("SELECT {$column} FROM {$table} WHERE {$column} LIKE ? ORDER BY LENGTH({$column}) DESC, {$column} DESC LIMIT 1 FOR UPDATE");
    $stmt->execute([$head . '%']);
    $last = (string) $stmt->fetchColumn();

    $next = preg_match('/(\d+)$/', $last, $m) ? ((int) $m[1]) + 1 : 1;
    return $head . str_pad((string) $next, $digits, '0', STR_PAD_LEFT);
}

/* ---------------------------------------------------------------
 * Format tampilan
 * ------------------------------------------------------------- */

function format_rupiah($amount): string
{
    return 'Rp ' . number_format((float) $amount, 0, ',', '.');
}

function format_tanggal(?string $date, bool $withTime = false): string
{
    if (!$date) {
        return '-';
    }
    $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $ts = strtotime($date);
    $out = date('j', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
    return $withTime ? $out . ' ' . date('H:i', $ts) : $out;
}

/* ---------------------------------------------------------------
 * STOK MINIMUM
 * Aturan sama dengan modul Gudang (Anggota 2, md_stock_status):
 * stok satu barang di satu gudang dianggap perlu restock jika
 * quantity <= 0 (habis) atau quantity <= min_stock (menipis, min_stock > 0).
 *
 * Pakai konstanta ini di query yang memakai alias s = stock dan i = items:
 *   "... WHERE " . LOW_STOCK_SQL
 *
 * Anggota 3: panggil SETELAH transaksi yang mengurangi stok
 * (barang keluar, mutasi, stok opname), di luar/after commit:
 *   notify_low_stock($itemId, $warehouseId);
 * Penerima: semua Petugas Gudang aktif. Notifikasi untuk barang & gudang
 * yang sama dikirim paling banyak sekali per 24 jam per pengguna.
 * ------------------------------------------------------------- */

const LOW_STOCK_SQL = '(s.quantity <= 0 OR (i.min_stock > 0 AND s.quantity <= i.min_stock))';

function notify_low_stock(int $itemId, int $warehouseId): int
{
    return sync_low_stock_notifications($itemId, $warehouseId);
}

/**
 * Kirim notifikasi untuk semua stok yang perlu restock (atau satu barang+gudang saja).
 * Mengembalikan jumlah notifikasi baru yang dibuat.
 */
function sync_low_stock_notifications(?int $itemId = null, ?int $warehouseId = null): int
{
    global $pdo;

    // Tabel stok milik Anggota 2 belum diimport -> tidak ada yang dicek
    if (!table_exists('stock')) {
        return 0;
    }

    $sql = 'SELECT s.item_id, s.warehouse_id, s.quantity, i.item_code, i.name AS item_name, i.min_stock,
                   w.name AS warehouse_name, u.name AS unit_name
            FROM stock s
            JOIN items i ON i.id = s.item_id
            JOIN warehouses w ON w.id = s.warehouse_id
            LEFT JOIN units_of_measure u ON u.id = i.unit_id
            WHERE i.is_active = 1 AND w.is_active = 1 AND ' . LOW_STOCK_SQL;
    $params = [];
    if ($itemId !== null && $warehouseId !== null) {
        $sql .= ' AND s.item_id = ? AND s.warehouse_id = ?';
        $params = [$itemId, $warehouseId];
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $insert = $pdo->prepare(
        "INSERT INTO notifications (user_id, type, title, message, link)
         SELECT u.id, 'stok_minimum', ?, ?, ?
         FROM users u JOIN roles r ON r.id = u.role_id
         WHERE r.code = ? AND u.is_active = 1
           AND NOT EXISTS (
               SELECT 1 FROM notifications n
               WHERE n.user_id = u.id AND n.type = 'stok_minimum' AND n.link = ?
                 AND n.created_at >= NOW() - INTERVAL 1 DAY
           )"
    );

    $created = 0;
    foreach ($stmt->fetchAll() as $row) {
        $qty   = (int) $row['quantity'];
        $title = $qty <= 0 ? 'Stok habis' : 'Stok menipis';
        $msg   = sprintf(
            '%s di %s tersisa %d %s (minimum %d).',
            $row['item_name'], $row['warehouse_name'], max(0, $qty), $row['unit_name'] ?? '', (int) $row['min_stock']
        );
        $link = 'modules/gudang/stok.php?' . http_build_query([
            'state' => 'menipis', 'q' => $row['item_code'], 'warehouse_id' => $row['warehouse_id'],
        ]);
        $insert->execute([$title, mb_substr($msg, 0, 255), $link, ROLE_PETUGAS_GUDANG, $link]);
        $created += $insert->rowCount();
    }
    return $created;
}

/** true jika tabel ada di database (dipakai dashboard selama modul anggota lain belum lengkap) */
function table_exists(string $table): bool
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
    $stmt->execute([$table]);
    return (bool) $stmt->fetchColumn();
}