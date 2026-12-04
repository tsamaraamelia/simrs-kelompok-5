<?php
/**
 * Fungsi bantu khusus modul Manajemen Pengguna (Anggota 1).
 * Hanya dipakai di folder modules/users, bukan fungsi bersama.
 */
defined('APP_NAME') || exit;

/** Semua role untuk pilihan dropdown. */
function users_get_roles(): array
{
    global $pdo;
    return $pdo->query('SELECT id, code, name FROM roles ORDER BY id')->fetchAll();
}

/**
 * Daftar unit/ruangan untuk Kepala Unit.
 * Tabel hospital_units milik Anggota 2. Selama tabel itu belum ada, fungsi ini
 * mengembalikan array kosong dan pilihan unit tidak ditampilkan di form.
 * Nama kolom dideteksi otomatis. Setelah Anggota 2 memfinalkan tabelnya,
 * cukup pastikan salah satu nama kolom di bawah cocok.
 */
function users_get_hospital_units(): array
{
    global $pdo;

    $exists = $pdo->query("SHOW TABLES LIKE 'hospital_units'")->fetchColumn();
    if (!$exists) {
        return [];
    }

    $columns = array_column($pdo->query('SHOW COLUMNS FROM hospital_units')->fetchAll(), 'Field');
    $nameCol = current(array_intersect(['unit_name', 'name', 'nama_unit', 'nama'], $columns));
    $codeCol = current(array_intersect(['unit_code', 'code', 'kode_unit', 'kode'], $columns));
    if (!$nameCol) {
        return [];
    }

    $select = $codeCol ? "CONCAT({$codeCol}, ' - ', {$nameCol})" : $nameCol;
    return $pdo->query("SELECT id, {$select} AS label FROM hospital_units ORDER BY {$nameCol}")->fetchAll();
}

/** Jumlah admin aktif selain user tertentu (untuk mencegah sistem tanpa admin). */
function users_count_other_active_admins(int $exceptUserId): int
{
    global $pdo;
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id
         WHERE r.code = ? AND u.is_active = 1 AND u.id <> ?"
    );
    $stmt->execute([ROLE_ADMIN, $exceptUserId]);
    return (int) $stmt->fetchColumn();
}

function users_find(int $id): ?array
{
    global $pdo;
    $stmt = $pdo->prepare(
        'SELECT u.*, r.code AS role_code, r.name AS role_name
         FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?'
    );
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}
