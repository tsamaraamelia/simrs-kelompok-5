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
    CONSTRAINT fk_transfers_asset FOREIGN KEY (asset_id) REFERENCES assets (id) ON UPDATE CASCADE ON DELETE RESTRICT,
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
    CONSTRAINT fk_maintenance_asset FOREIGN KEY (asset_id) REFERENCES assets (id) ON UPDATE CASCADE ON DELETE RESTRICT,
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
    CONSTRAINT fk_calibration_asset FOREIGN KEY (asset_id) REFERENCES assets (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_calibration_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data Contoh Awal Kategori Aset
INSERT INTO asset_categories (code, name, description, requires_calibration) VALUES
('KAT-ALKES', 'Alat Kesehatan Medis', 'Peralatan medis diagnostik dan terapi pasien yang wajib kalibrasi berkala', 1),
('KAT-NONMED', 'Peralatan Non-Medis & Elektronik', 'Komputer, printer, AC, dan perangkat elektronik penunjang', 0),
('KAT-FURN', 'Furnitur & Mebel Rumah Sakit', 'Tempat tidur pasien, lemari instrumen, meja, dan kursi', 0);

-- Data aset awal lintas unit rumah sakit (dipakai untuk demo mutasi, pemeliharaan, dan kalibrasi)
INSERT INTO assets (
    id, asset_code, name, category_id, brand, model_type, serial_number,
    purchase_year, acquisition_date, acquisition_price, funding_source,
    unit_id, person_in_charge, condition_status, usage_status,
    requires_calibration, notes, created_by
) VALUES
(1, 'AST-00001', 'Tensimeter Digital Lengan', 1, 'Omron', 'HEM-7120', 'OMR-IGD-001',
 2025, '2025-02-10', 525000.00, 'Dana RS', 1, 'Ns. Sari Wulandari',
 'Baik', 'Aktif', 1, 'Alkes untuk triase dan tindakan IGD', 5),
(2, 'AST-00002', 'Termometer Infrared Non-Kontak', 1, 'Beurer', 'FT-90', 'BEU-IGD-002',
 2025, '2025-03-15', 410000.00, 'Dana RS', 1, 'Ns. Sari Wulandari',
 'Baik', 'Aktif', 1, 'Alkes pemeriksaan suhu pasien IGD', 5),
(3, 'AST-00003', 'Monitor Pasien Bedside', 1, 'Mindray', 'iMEC12', 'MDY-RI-003',
 2024, '2024-08-20', 18500000.00, 'APBD', 2, 'Ns. Dewi Lestari',
 'Baik', 'Aktif', 1, 'Monitor tanda vital ruang Rawat Inap Mawar', 5),
(4, 'AST-00004', 'USG Portable', 1, 'GE', 'Logiq V2', 'GE-IBS-004',
 2023, '2023-11-05', 420000000.00, 'Hibah', 3, 'dr. Hendra Wijaya',
 'Baik', 'Aktif', 1, 'USG penunjang tindakan Instalasi Bedah Sentral', 5),
(5, 'AST-00005', 'Laptop Administrasi Unit', 2, 'ASUS', 'VivoBook', 'ASN-POLI-005',
 2024, '2024-06-12', 9000000.00, 'Dana RS', 4, 'Ns. Ratna Kartika',
 'Baik', 'Aktif', 0, 'Perangkat administrasi Poliklinik Umum', 5),
(6, 'AST-00006', 'Tempat Tidur Pasien Manual', 3, 'Meditek', 'MTB-01', 'MTB-RI-006',
 2022, '2022-05-18', 4500000.00, 'Dana RS', 2, 'Ns. Dewi Lestari',
 'Baik', 'Aktif', 0, 'Tempat tidur pasien ruang Mawar', 5);

-- Catatan kalibrasi awal: satu kedaluwarsa, satu jatuh tempo, dan satu aktif
INSERT INTO calibration_records (
    calibration_no, asset_id, last_calibration_date, next_calibration_date,
    provider_name, certificate_no, calibration_result, status, notes, created_by
) VALUES
('KLB-20260001', 1, '2025-12-10', '2026-11-30', 'BPFK Jakarta', 'CERT-OMR-001',
 'Laik Pakai', 'Kedaluwarsa', 'Kalibrasi lama; jadwal ulang segera', 5),
('KLB-20260002', 3, '2026-08-15', DATE_ADD(CURDATE(), INTERVAL 20 DAY), 'BPFK Jakarta', 'CERT-MDY-003',
 'Laik dengan Catatan', 'Akan Jatuh Tempo', 'Terdapat catatan minor pada sensor', 5),
('KLB-20260003', 4, '2026-10-01', DATE_ADD(CURDATE(), INTERVAL 180 DAY), 'PT Kalibrasi Sehat', 'CERT-GE-004',
 'Laik Pakai', 'Aktif', 'Kalibrasi berkala tahunan', 5);