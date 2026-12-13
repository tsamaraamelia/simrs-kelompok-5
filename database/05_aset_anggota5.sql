-- =====================================================================
-- 05_aset_anggota5.sql  (milik Anggota 5: Manajemen Aset & Laporan)
-- Tabel : asset_categories, assets, asset_transfers, maintenance_records, calibration_records
-- =====================================================================
-- Aturan:
--  * Semua primary key: id INT UNSIGNED NOT NULL AUTO_INCREMENT
--  * Semua foreign key: INT UNSIGNED (tipe HARUS sama persis dengan kolom yang dirujuk)
--  * Kolom pencatat user (created_by, approved_by, ...) -> REFERENCES users (id)
--  * Kolom nomor otomatis (transaction_no, po_no, ...) wajib UNIQUE
--  * ENGINE=InnoDB (wajib supaya foreign key dan database transaction berfungsi)
--  * Pakai CREATE TABLE biasa (database dibuat ulang lewat file 00)
--  * Hanya pemilik file yang mengedit file ini
-- Bergantung pada: users (01), hospital_units (02).
-- =====================================================================
USE simrs_inventaris;

-- 1. Tabel Kategori Aset
CREATE TABLE asset_categories (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(20) NOT NULL UNIQUE,
    name VARCHAR(100) NOT NULL,
    description TEXT NULL,
    requires_calibration TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabel Master Aset Tetap
CREATE TABLE assets (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    asset_code VARCHAR(30) NOT NULL UNIQUE,
    name VARCHAR(150) NOT NULL,
    category_id INT UNSIGNED NOT NULL,
    brand VARCHAR(100) NULL,
    model_type VARCHAR(100) NULL,
    serial_number VARCHAR(100) NULL,
    purchase_year YEAR NULL,
    acquisition_date DATE NULL,
    acquisition_price DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    funding_source VARCHAR(100) NULL,
    unit_id INT UNSIGNED NOT NULL,
    person_in_charge VARCHAR(100) NULL,
    condition_status ENUM('Baik', 'Rusak Ringan', 'Rusak Berat') NOT NULL DEFAULT 'Baik',
    usage_status ENUM('Aktif', 'Dalam Perbaikan', 'Tidak Dipakai', 'Dihapuskan') NOT NULL DEFAULT 'Aktif',
    requires_calibration TINYINT(1) NOT NULL DEFAULT 0,
    photo_path VARCHAR(255) NULL,
    notes TEXT NULL,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_assets_category FOREIGN KEY (category_id) REFERENCES asset_categories (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_assets_unit FOREIGN KEY (unit_id) REFERENCES hospital_units (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_assets_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabel Lokasi & Mutasi (Pemindahan) Aset
CREATE TABLE asset_transfers (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    transfer_no VARCHAR(30) NOT NULL UNIQUE,
    asset_id INT UNSIGNED NOT NULL,
    from_unit_id INT UNSIGNED NOT NULL,
    to_unit_id INT UNSIGNED NOT NULL,
    transfer_date DATE NOT NULL,
    previous_pic VARCHAR(100) NULL,
    new_pic VARCHAR(100) NULL,
    reason TEXT NULL,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_transfers_asset FOREIGN KEY (asset_id) REFERENCES assets (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_transfers_from_unit FOREIGN KEY (from_unit_id) REFERENCES hospital_units (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_transfers_to_unit FOREIGN KEY (to_unit_id) REFERENCES hospital_units (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_transfers_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tabel Pemeliharaan & Perbaikan Aset
CREATE TABLE maintenance_records (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    maintenance_no VARCHAR(30) NOT NULL UNIQUE,
    asset_id INT UNSIGNED NOT NULL,
    maintenance_type ENUM('Preventif', 'Korektif', 'Darurat') NOT NULL DEFAULT 'Preventif',
    scheduled_date DATE NULL,
    maintenance_date DATE NULL,
    technician_name VARCHAR(100) NULL,
    cost DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    inspection_result TEXT NULL,
    status ENUM('Terjadwal', 'Proses', 'Selesai', 'Batal') NOT NULL DEFAULT 'Terjadwal',
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_maintenance_asset FOREIGN KEY (asset_id) REFERENCES assets (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_maintenance_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Tabel Kalibrasi Alat Kesehatan
CREATE TABLE calibration_records (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    calibration_no VARCHAR(30) NOT NULL UNIQUE,
    asset_id INT UNSIGNED NOT NULL,
    last_calibration_date DATE NOT NULL,
    next_calibration_date DATE NOT NULL,
    provider_name VARCHAR(150) NOT NULL,
    certificate_no VARCHAR(100) NULL,
    calibration_result ENUM('Laik Pakai', 'Tidak Laik Pakai', 'Laik dengan Catatan') NOT NULL DEFAULT 'Laik Pakai',
    status ENUM('Aktif', 'Akan Jatuh Tempo', 'Kedaluwarsa') NOT NULL DEFAULT 'Aktif',
    notes TEXT NULL,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_calibration_asset FOREIGN KEY (asset_id) REFERENCES assets (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_calibration_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data Contoh Awal Kategori Aset
INSERT INTO asset_categories (code, name, description, requires_calibration) VALUES
('KAT-ALKES', 'Alat Kesehatan Medis', 'Peralatan medis diagnostik dan terapi pasien yang wajib kalibrasi berkala', 1),
('KAT-NONMED', 'Peralatan Non-Medis & Elektronik', 'Komputer, printer, AC, dan perangkat elektronik penunjang', 0),
('KAT-FURN', 'Furnitur & Mebel Rumah Sakit', 'Tempat tidur pasien, lemari instrumen, meja, dan kursi', 0);