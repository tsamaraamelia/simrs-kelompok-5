<?php
/** Fungsi bantu bersama halaman-halaman Transaksi Logistik (Anggota 3). */
defined('APP_NAME') || exit;
require_once __DIR__ . '/../master-data/_helpers.php';
require_once __DIR__ . '/stok_functions.php';

function trx_badge(string $status): string
{
    $map = [
        'menunggu' => 'text-bg-warning', 'disetujui' => 'text-bg-info', 'diproses' => 'text-bg-primary',
        'dikirim' => 'text-bg-primary', 'selesai' => 'text-bg-success', 'diterima' => 'text-bg-success',
        'ditolak' => 'text-bg-danger', 'dibatalkan' => 'text-bg-secondary',
    ];
    return '<span class="badge ' . ($map[$status] ?? 'text-bg-secondary') . '">' . e(ucfirst($status)) . '</span>';
}

/**
 * Jalankan $work di dalam database transaction. Jika gagal, semua dibatalkan dan
 * pesannya ditampilkan. Mengembalikan true jika berhasil.
 */
function trx_run(callable $work): bool
{
    global $pdo;
    try {
        $pdo->beginTransaction();
        $work();
        $pdo->commit();
        return true;
    } catch (Exception $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        if ($ex instanceof PDOException && md_is_duplicate_error($ex) && str_contains($ex->getMessage(), '_token')) {
            flash('warning', 'Data ini sudah tersimpan sebelumnya.');
        } else {
            error_log($ex->getMessage());
            flash('danger', $ex instanceof PDOException ? 'Gagal menyimpan. Silakan coba lagi.' : $ex->getMessage());
        }
        return false;
    }
}

/** Ambil satu baris header dan kunci sampai commit, sekaligus pastikan statusnya sesuai. */
function trx_lock(string $table, int $id, string $status): array
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM {$table} WHERE id = ? FOR UPDATE"); // $table selalu dari kode
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row || $row['status'] !== $status) {
        throw new RuntimeException('Status data sudah berubah. Muat ulang halaman.');
    }
    return $row;
}

function trx_date(string $value): string
{
    $d = DateTime::createFromFormat('!Y-m-d', $value);
    if (!$d || $d->format('Y-m-d') !== $value || $value > date('Y-m-d')) {
        throw new RuntimeException('Tanggal tidak valid atau melewati hari ini.');
    }
    return $value;
}

function trx_qty($value): int
{
    $qty = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]]);
    if ($qty === false) {
        throw new RuntimeException('Jumlah harus bilangan bulat 1 sampai 1.000.000.');
    }
    return $qty;
}

function trx_text(string $key, int $max, bool $required = false, string $label = ''): string
{
    $value = trim((string) ($_POST[$key] ?? ''));
    if (($required && $value === '') || mb_strlen($value) > $max) {
        throw new RuntimeException(($label ?: $key) . " wajib diisi dengan benar (maks. {$max} karakter).");
    }
    return $value;
}

function trx_token(): string
{
    $t = (string) ($_POST['form_token'] ?? '');
    if (!preg_match('/^[a-f0-9]{32}$/', $t)) {
        throw new RuntimeException('Formulir kedaluwarsa. Muat ulang halaman.');
    }
    return $t;
}

function trx_row(string $sql, array $params, string $error): array
{
    global $pdo;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    if (!$row) {
        throw new RuntimeException($error);
    }
    return $row;
}

function trx_all(string $sql, array $params = []): array
{
    global $pdo;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/** Baca baris barang (item_id[] & qty[]) dari form. Mengembalikan [item_id => jumlah]. */
function trx_item_rows(): array
{
    $ids  = (array) ($_POST['item_id'] ?? []);
    $qtys = (array) ($_POST['qty'] ?? []);
    $rows = [];
    foreach ($ids as $i => $id) {
        if ($id === '') { continue; }
        $item = trx_row('SELECT id FROM items WHERE id = ? AND is_active = 1', [(int) $id], 'Barang tidak valid.');
        if (isset($rows[$item['id']])) {
            throw new RuntimeException('Barang yang sama dipilih lebih dari sekali.');
        }
        $rows[$item['id']] = trx_qty($qtys[$i] ?? '');
    }
    if (!$rows) {
        throw new RuntimeException('Pilih minimal satu barang.');
    }
    return $rows;
}

/** Tampilkan input beberapa barang sekaligus. Kembalikan script untuk $pageScripts. */
function trx_item_inputs(): string
{
    $items = md_get_items(true);
    ?>
    <div class="col-12">
        <label class="form-label">Barang &amp; jumlah *</label>
        <div id="item-rows">
            <div class="row g-2 mb-2 item-row">
                <div class="col-8 col-md-9">
                    <select name="item_id[]" class="form-select" required>
                        <option value="">Pilih barang</option>
                        <?php foreach ($items as $it): ?>
                            <option value="<?= (int) $it['id'] ?>"><?= e($it['item_code'] . ' - ' . $it['name'] . ' (' . $it['unit_name'] . ')') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-3 col-md-2"><input type="number" name="qty[]" class="form-control" min="1" max="1000000" placeholder="Jumlah" required></div>
                <div class="col-1"><button type="button" class="btn btn-outline-danger remove-row" title="Hapus baris"><i class="bi bi-x-lg"></i></button></div>
            </div>
        </div>
        <button type="button" class="btn btn-sm btn-outline-primary" id="add-row"><i class="bi bi-plus-lg me-1"></i>Tambah barang</button>
    </div>
    <?php
    return <<<'JS'
<script>
(function () {
    var box = document.getElementById('item-rows');
    document.getElementById('add-row').addEventListener('click', function () {
        var row = box.firstElementChild.cloneNode(true);
        row.querySelector('select').value = '';
        row.querySelector('input').value = '';
        box.appendChild(row);
    });
    box.addEventListener('click', function (e) {
        var btn = e.target.closest('.remove-row');
        if (btn && box.children.length > 1) btn.closest('.item-row').remove();
    });
})();
</script>
JS;
}

/** LIMIT/OFFSET + penghitung halaman untuk daftar. */
function trx_paginate(string $from, array $params, int $perPage = 10): array
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT COUNT(*) {$from}");
    $stmt->execute($params);
    $total = (int) $stmt->fetchColumn();
    $pages = max(1, (int) ceil($total / $perPage));
    $page  = min(max(1, (int) ($_GET['page'] ?? 1)), $pages);
    return [$page, $pages, $total, " LIMIT {$perPage} OFFSET " . (($page - 1) * $perPage)];
}

function trx_page_url(string $file): callable
{
    return static function (int $p) use ($file): string {
        return url("modules/transaksi/{$file}?" . http_build_query(array_merge($_GET, ['page' => $p])));
    };
}

function trx_print_style(): void
{
    echo '<style>@media print { body * { visibility: hidden; } #bukti, #bukti * { visibility: visible; }'
        . ' #bukti { position: absolute; left: 0; top: 0; width: 100%; border: 0; box-shadow: none; } }</style>';
}
