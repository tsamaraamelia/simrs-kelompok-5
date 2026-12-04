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
