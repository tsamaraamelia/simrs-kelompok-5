-- =====================================================================
-- 01_core_anggota1.sql  (milik Anggota 1)
-- Tabel inti: roles, users, audit_logs, notifications
-- Tabel `users` dipakai SEMUA modul (kolom created_by, approved_by, dll),
-- karena itu file ini harus diimport sebelum file 02-05.
-- Dokumentasi lengkap: docs/tabel-anggota1.md
-- =====================================================================
USE simrs_inventaris;

CREATE TABLE roles (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code        VARCHAR(30)  NOT NULL,
    name        VARCHAR(50)  NOT NULL,
    description VARCHAR(255) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_roles_code (code)
) ENGINE=InnoDB;

CREATE TABLE users (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name             VARCHAR(100) NOT NULL,
    username         VARCHAR(50)  NOT NULL,
    email            VARCHAR(100) NOT NULL,
    password_hash    VARCHAR(255) NOT NULL,
    role_id          INT UNSIGNED NOT NULL,
    -- Unit/ruangan yang dipimpin (untuk role Kepala Unit).
    -- Foreign key ke hospital_units ditambahkan di file 02 (tabel itu milik Anggota 2).
    hospital_unit_id INT UNSIGNED NULL,
    is_active        TINYINT(1)   NOT NULL DEFAULT 1,
    last_login_at    DATETIME     NULL,
    created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_username (username),
    UNIQUE KEY uq_users_email (email),
    KEY idx_users_role (role_id),
    CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE audit_logs (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     INT UNSIGNED NULL,
    action      VARCHAR(30)  NOT NULL,   -- create, update, delete, approve, reject, cancel, login, logout, export, ...
    module      VARCHAR(50)  NOT NULL,   -- nama folder modul: transaksi, pengadaan, aset, ...
    description VARCHAR(500) NOT NULL,
    ref_table   VARCHAR(64)  NULL,
    ref_id      INT UNSIGNED NULL,
    ip_address  VARCHAR(45)  NULL,
    user_agent  VARCHAR(255) NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_audit_user (user_id),
    KEY idx_audit_module (module),
    KEY idx_audit_created (created_at),
    CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE notifications (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id    INT UNSIGNED NOT NULL,
    type       VARCHAR(30)  NOT NULL,   -- stok_minimum, permintaan, kalibrasi, pengadaan, pemeliharaan, sistem
    title      VARCHAR(150) NOT NULL,
    message    VARCHAR(255) NOT NULL,
    link       VARCHAR(255) NULL,       -- path internal, mis. modules/transaksi/permintaan.php?id=5
    is_read    TINYINT(1)   NOT NULL DEFAULT 0,
    read_at    DATETIME     NULL,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_notif_user_read (user_id, is_read),
    CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users (id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- DATA AWAL
-- ---------------------------------------------------------------------
INSERT INTO roles (id, code, name, description) VALUES
(1, 'admin',             'Admin',             'Akses penuh, mengelola pengguna'),
(2, 'petugas_gudang',    'Petugas Gudang',    'Mengelola stok, barang masuk/keluar, mutasi, opname'),
(3, 'kepala_unit',       'Kepala Unit',       'Mengajukan dan menyetujui permintaan barang unitnya'),
(4, 'petugas_pengadaan', 'Petugas Pengadaan', 'Mengelola PR, PO, penerimaan, retur pembelian'),
(5, 'petugas_ipsrs',     'Petugas IPSRS',     'Mengelola aset, pemeliharaan, kalibrasi'),
(6, 'manajemen',         'Manajemen',         'Melihat laporan dan menyetujui pengadaan');

-- AKUN UJI COBA (HANYA UNTUK PENGEMBANGAN LOKAL)
-- admin      / admin123
-- akun lain  / password123
INSERT INTO users (name, username, email, password_hash, role_id) VALUES
('Administrator',      'admin',      'admin@simrs.test',      '$2y$10$l0IIOdvjYRo0FSiPus9mOetLSJLouJq3NrAWd5M12luoZIZ87oJZC', 1),
('Budi Petugas Gudang','gudang',     'gudang@simrs.test',     '$2y$10$s7ICsGhg/jJDw4vo3aoZK.3B82ZRlVlp4OyICQLlEJhbDWPyTbkzS', 2),
('Sari Kepala Unit',   'kepalaunit', 'kepalaunit@simrs.test', '$2y$10$s7ICsGhg/jJDw4vo3aoZK.3B82ZRlVlp4OyICQLlEJhbDWPyTbkzS', 3),
('Dedi Pengadaan',     'pengadaan',  'pengadaan@simrs.test',  '$2y$10$s7ICsGhg/jJDw4vo3aoZK.3B82ZRlVlp4OyICQLlEJhbDWPyTbkzS', 4),
('Rina IPSRS',         'ipsrs',      'ipsrs@simrs.test',      '$2y$10$s7ICsGhg/jJDw4vo3aoZK.3B82ZRlVlp4OyICQLlEJhbDWPyTbkzS', 5),
('Hendra Manajemen',   'manajemen',  'manajemen@simrs.test',  '$2y$10$s7ICsGhg/jJDw4vo3aoZK.3B82ZRlVlp4OyICQLlEJhbDWPyTbkzS', 6);
