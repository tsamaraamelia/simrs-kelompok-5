-- =====================================================================
-- 02_master_data_anggota2.sql  (milik Anggota 2: Master Data & Gudang)
-- Tabel : categories, units_of_measure, items, warehouses,
--         hospital_units, suppliers, stock
-- =====================================================================
-- Ringkasan integrasi untuk Anggota lain:
--  * Anggota 1 (Dashboard & Users):
--      - items.is_active (1 = aktif, 0 = nonaktif)
--      - items.min_stock, items.max_stock, stock.quantity
--      - hospital_units.unit_code, hospital_units.unit_name
--      - FK users.hospital_unit_id -> hospital_units.id diaktifkan di bawah
--  * Anggota 3 (Transaksi Logistik):
--      - Merujuk items(id), warehouses(id), hospital_units(id)
--      - Kolom stock.quantity HANYA diubah oleh proses transaksi Anggota 3
--      - UNIQUE (item_id, warehouse_id) di tabel stock (bisa INSERT ... ON DUPLICATE KEY UPDATE)
--  * Anggota 4 (Pengadaan & Pembelian):
--      - Merujuk suppliers(id), items(id), warehouses(id), hospital_units(id)
--  * Anggota 5 (Aset & Laporan):
--      - Merujuk items(id), categories(id), warehouses(id), hospital_units(id), stock
-- =====================================================================
USE simrs_inventaris;

-- ---------------------------------------------------------------------
-- 1. MASTER KATEGORI (categories)
-- ---------------------------------------------------------------------
CREATE TABLE categories (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    category_code VARCHAR(20)  NOT NULL,
    name          VARCHAR(100) NOT NULL,
    description   TEXT         NULL,
    created_by    INT UNSIGNED NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_categories_code (category_code),
    UNIQUE KEY uq_categories_name (name),
    KEY idx_categories_created_by (created_by),
    CONSTRAINT fk_categories_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 2. MASTER SATUAN (units_of_measure)
-- ---------------------------------------------------------------------
CREATE TABLE units_of_measure (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name        VARCHAR(50)  NOT NULL,
    description VARCHAR(255) NULL,
    created_by  INT UNSIGNED NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_uom_name (name),
    KEY idx_uom_created_by (created_by),
    CONSTRAINT fk_uom_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 3. MASTER BARANG (items)
-- ---------------------------------------------------------------------
CREATE TABLE items (
    id            INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    item_code     VARCHAR(20)     NOT NULL,
    name          VARCHAR(150)    NOT NULL,
    category_id   INT UNSIGNED    NOT NULL,
    item_type     VARCHAR(50)     NOT NULL, -- bhp, alkes, obat, atk, umum
    unit_id       INT UNSIGNED    NOT NULL,
    brand         VARCHAR(100)    NULL,
    specification TEXT            NULL,
    unit_price    DECIMAL(15,2)   NOT NULL DEFAULT 0.00,
    min_stock     INT UNSIGNED    NOT NULL DEFAULT 0,
    max_stock     INT UNSIGNED    NOT NULL DEFAULT 0,
    has_expiry    TINYINT(1)      NOT NULL DEFAULT 0,
    expiry_date   DATE            NULL,
    is_active     TINYINT(1)      NOT NULL DEFAULT 1,
    created_by    INT UNSIGNED    NULL,
    created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME        NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_items_code (item_code),
    KEY idx_items_category (category_id),
    KEY idx_items_unit (unit_id),
    KEY idx_items_type (item_type),
    KEY idx_items_active (is_active),
    KEY idx_items_created_by (created_by),
    CONSTRAINT fk_items_category   FOREIGN KEY (category_id) REFERENCES categories (id)       ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_items_unit       FOREIGN KEY (unit_id)     REFERENCES units_of_measure (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_items_created_by FOREIGN KEY (created_by)  REFERENCES users (id)            ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 4. MASTER GUDANG (warehouses)
-- ---------------------------------------------------------------------
CREATE TABLE warehouses (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    warehouse_code   VARCHAR(20)  NOT NULL,
    name             VARCHAR(100) NOT NULL,
    location         VARCHAR(150) NOT NULL,
    person_in_charge VARCHAR(100) NOT NULL,
    description      TEXT         NULL,
    is_active        TINYINT(1)   NOT NULL DEFAULT 1,
    created_by       INT UNSIGNED NULL,
    created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_warehouses_code (warehouse_code),
    KEY idx_warehouses_active (is_active),
    KEY idx_warehouses_created_by (created_by),
    CONSTRAINT fk_warehouses_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 5. MASTER UNIT DAN RUANGAN (hospital_units)
-- ---------------------------------------------------------------------
CREATE TABLE hospital_units (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    unit_code        VARCHAR(20)  NOT NULL,
    unit_name        VARCHAR(100) NOT NULL,
    room_name        VARCHAR(100) NOT NULL,
    person_in_charge VARCHAR(100) NOT NULL,
    location         VARCHAR(150) NOT NULL,
    is_active        TINYINT(1)   NOT NULL DEFAULT 1,
    created_by       INT UNSIGNED NULL,
    created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_hospital_units_code (unit_code),
    KEY idx_hospital_units_active (is_active),
    KEY idx_hospital_units_created_by (created_by),
    CONSTRAINT fk_hospital_units_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

-- Aktifkan relasi users.hospital_unit_id -> hospital_units.id (sesuai 01_core_anggota1.sql)
ALTER TABLE users
    ADD KEY idx_users_hospital_unit (hospital_unit_id),
    ADD CONSTRAINT fk_users_hospital_unit FOREIGN KEY (hospital_unit_id)
    REFERENCES hospital_units (id) ON UPDATE CASCADE ON DELETE SET NULL;

-- ---------------------------------------------------------------------
-- 6. MASTER PEMASOK (suppliers)
-- ---------------------------------------------------------------------
CREATE TABLE suppliers (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    supplier_code  VARCHAR(20)  NOT NULL,
    company_name   VARCHAR(150) NOT NULL,
    address        TEXT         NOT NULL,
    phone          VARCHAR(30)  NOT NULL,
    email          VARCHAR(100) NULL,
    contact_person VARCHAR(100) NOT NULL,
    is_active      TINYINT(1)   NOT NULL DEFAULT 1,
    created_by     INT UNSIGNED NULL,
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_suppliers_code (supplier_code),
    KEY idx_suppliers_active (is_active),
    KEY idx_suppliers_created_by (created_by),
    CONSTRAINT fk_suppliers_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 7. STOK PER GUDANG (stock)
--    Kolom quantity HANYA diubah oleh modul transaksi (Anggota 3).
--    Kolom storage_location dikelola di modul Manajemen Gudang (Anggota 2).
-- ---------------------------------------------------------------------
CREATE TABLE stock (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    item_id          INT UNSIGNED NOT NULL,
    warehouse_id     INT UNSIGNED NOT NULL,
    quantity         INT          NOT NULL DEFAULT 0,
    storage_location VARCHAR(100) NULL,
    updated_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_stock_item_warehouse (item_id, warehouse_id),
    KEY idx_stock_warehouse (warehouse_id),
    CONSTRAINT fk_stock_item      FOREIGN KEY (item_id)      REFERENCES items (id)      ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_stock_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- =====================================================================
-- DATA DUMMY AWAL (untuk pengujian lintas modul Anggota 1-5)
-- =====================================================================

INSERT INTO categories (id, category_code, name, description, created_by) VALUES
(1, 'KAT-00001', 'Bahan Habis Pakai Medis', 'Perlengkapan medis sekali pakai seperti masker, sarung tangan, spuit, dan kasa.', 2),
(2, 'KAT-00002', 'Alat Kesehatan',          'Peralatan pemeriksaan dan tindakan medis non-habis pakai.', 2),
(3, 'KAT-00003', 'Obat & Cairan Infus',     'Cairan infus, antiseptik, dan sediaan farmasi dasar.', 2),
(4, 'KAT-00004', 'Alat Tulis Kantor',       'Kebutuhan administrasi, kertas, dan alat tulis unit layanan.', 2),
(5, 'KAT-00005', 'Perlengkapan Umum & Kebersihan', 'Kebutuhan kebersihan, linen dasar, dan operasional rumah sakit.', 2),
(6, 'KAT-00006', 'Alat Elektronik Medis',   'Peralatan elektromedik diagnostik, monitoring, dan terapi pasien seperti EKG/ECG, monitor pasien, defibrillator, dan pompa infus.', 2);

INSERT INTO units_of_measure (id, name, description, created_by) VALUES
(1, 'Unit',  'Satuan tunggal untuk alat atau perangkat', 2),
(2, 'Pcs',   'Satuan per buah/lembar', 2),
(3, 'Box',   'Satuan kemasan kotak/dus kecil', 2),
(4, 'Pack',  'Satuan kemasan bungkus/pak', 2),
(5, 'Botol', 'Satuan kemasan cairan dalam botol/flabot', 2),
(6, 'Set',   'Satuan satu perangkat lengkap', 2),
(7, 'Rim',   'Satuan kertas berisi 500 lembar', 2);

INSERT INTO warehouses (id, warehouse_code, name, location, person_in_charge, description, is_active, created_by) VALUES
(1, 'GDG-00001', 'Gudang Logistik Pusat',  'Gedung Penunjang Lt. 1',   'Budi Santoso',    'Gudang utama penyimpanan BHP medis dan alat kesehatan.', 1, 2),
(2, 'GDG-00002', 'Gudang Farmasi Utama',   'Gedung Farmasi Lt. 1',     'apt. Maya Putri', 'Gudang khusus cairan infus, antiseptik, dan perbekalan farmasi.', 1, 2),
(3, 'GDG-00003', 'Gudang Umum & ATK',      'Gedung Administrasi Lt. B1','Rizky Pratama',  'Gudang alat tulis kantor dan perlengkapan kebersihan.', 1, 2);

INSERT INTO hospital_units (id, unit_code, unit_name, room_name, person_in_charge, location, is_active, created_by) VALUES
(1, 'UNT-00001', 'Instalasi Gawat Darurat', 'Ruang Triase & Tindakan IGD', 'dr. Sari Wulandari',   'Gedung A Lt. 1', 1, 2),
(2, 'UNT-00002', 'Rawat Inap Mawar',        'Ruang Perawatan Mawar 1-10',  'Ns. Dewi Lestari',     'Gedung B Lt. 2', 1, 2),
(3, 'UNT-00003', 'Instalasi Bedah Sentral', 'Kamar Operasi OK-1 & OK-2',   'dr. Hendra Wijaya',    'Gedung C Lt. 3', 1, 2),
(4, 'UNT-00004', 'Poliklinik Umum',         'Ruang Poli Umum 1-3',         'Ns. Ratna Kartika',    'Gedung A Lt. 2', 1, 2),
(5, 'UNT-00005', 'Laboratorium Klinik',     'Ruang Sampling & Analisa',    'Andi Kurniawan, A.Md', 'Gedung Penunjang Lt. 2', 1, 2);

-- Hubungkan akun uji coba kepalaunit ke unit IGD (UNT-00001)
UPDATE users SET hospital_unit_id = 1 WHERE username = 'kepalaunit';

INSERT INTO suppliers (id, supplier_code, company_name, address, phone, email, contact_person, is_active, created_by) VALUES
(1, 'SUP-00001', 'PT Medika Nusantara Jaya',   'Jl. Kesehatan No. 45, Jakarta Pusat',     '021-5551201', 'sales@medikanusantara.test', 'Arif Rahman',   1, 2),
(2, 'SUP-00002', 'CV Prima Alkes Mandiri',     'Jl. Industri Raya Kav. 12, Bekasi',       '021-8894320', 'order@primaalkes.test',      'Nadia Kusuma',  1, 2),
(3, 'SUP-00003', 'PT Farma Sejahtera Abadi',   'Jl. Raya Bogor Km. 28, Depok',            '021-7721904', 'cs@farmasejahtera.test',     'Bagus Prasetyo',1, 2),
(4, 'SUP-00004', 'CV Graha Kantor Sentosa',    'Jl. Sudirman No. 88, Tangerang',          '021-5578890', 'info@grahakantor.test',      'Lina Marlina',  1, 2);

INSERT INTO items (id, item_code, name, category_id, item_type, unit_id, brand, specification, unit_price, min_stock, max_stock, has_expiry, expiry_date, is_active, created_by) VALUES
(1,  'BRG-00001', 'Masker Bedah 3 Ply Earloop',      1, 'bhp',   3, 'Sensi',      'Isi 50 pcs/box, filter BFE >= 95%, warna biru medis', 35000.00,  30, 200, 1, '2028-06-30', 1, 2),
(2,  'BRG-00002', 'Sarung Tangan Nitril Non-Powder', 1, 'bhp',   3, 'Maxter',     'Ukuran M, isi 100 pcs/box, bebas lateks',             65000.00,  25, 150, 1, '2027-12-31', 1, 2),
(3,  'BRG-00003', 'Spuit 3 ml + Jarum 23G',          1, 'bhp',   3, 'Terumo',     'Steril sekali pakai, isi 100 pcs/box',               115000.00,  20, 120, 1, '2028-03-31', 1, 2),
(4,  'BRG-00004', 'Kasa Steril 16x16 cm',            1, 'bhp',   3, 'OneMed',     'Isi 10 pouch/box, katun 100% steril',                 18000.00,  40, 200, 1, '2027-09-30', 1, 2),
(5,  'BRG-00005', 'Cairan Infus NaCl 0.9% 500 ml',   3, 'obat',  5, 'Otsuka',     'Larutan natrium klorida isotonis steril 500 ml',      14500.00,  50, 300, 1, '2027-08-15', 1, 2),
(6,  'BRG-00006', 'Alkohol Swab 70%',                1, 'bhp',   3, 'OneMed',     'Isi 100 sachet/box, antiseptik kulit',                22000.00,  20, 150, 1, '2027-11-30', 1, 2),
(7,  'BRG-00007', 'Povidone Iodine 10% 300 ml',      3, 'obat',  5, 'Betadine',   'Larutan antiseptik luka luar botol 300 ml',           48000.00,  15,  80, 1, '2027-05-31', 1, 2),
(8,  'BRG-00008', 'Tensimeter Digital Lengan',       2, 'alkes', 1, 'Omron',      'HEM-7120, manset dewasa 22-32 cm, baterai AA',       525000.00,   5,  25, 0, NULL,         1, 2),
(9,  'BRG-00009', 'Termometer Infrared Non-Kontak',  2, 'alkes', 1, 'Beurer',     'FT-90, akurasi +/- 0.2 C, layar LCD backlight',      410000.00,   5,  30, 0, NULL,         1, 2),
(10, 'BRG-00010', 'Stetoskop Dual Head Dewasa',      2, 'alkes', 1, 'Littmann',   'Classic III, tubing bebas lateks, warna navy',      1450000.00,   4,  20, 0, NULL,         1, 2),
(11, 'BRG-00011', 'Kertas HVS A4 80 gsm',            4, 'atk',   7, 'Sinar Dunia','Ukuran A4, isi 500 lembar/rim',                       58000.00,  20, 100, 0, NULL,         1, 2),
(12, 'BRG-00012', 'Hand Sanitizer Gel 500 ml',       5, 'umum',  5, 'Aseptic',    'Alkohol 70% dengan pelembap, botol pump',             38000.00,  25, 120, 1, '2027-10-31', 1, 2),
(13, 'BRG-00013', 'Mesin EKG / ECG 12 Channel',      6, 'alkes', 1, 'Mindray',    'BeneHeart R12, layar warna 8 inci, printer thermal built-in, baterai rechargeable', 28500000.00, 2, 10, 0, NULL, 1, 2),
(14, 'BRG-00014', 'Patient Monitor Bedside Multiparameter', 6, 'alkes', 1, 'Philips', 'Efficia CM100, monitor ECG, SpO2, NIBP, respirasi, suhu, layar 10 inci',        22000000.00, 3, 15, 0, NULL, 1, 2),
(15, 'BRG-00015', 'Defibrillator Biphasic AED',      6, 'alkes', 1, 'Zoll',       'AED Plus, energi biphasic 120-200 J, panduan CPR real-time, pad dewasa/anak',       34500000.00, 2,  8, 0, NULL, 1, 2),
(16, 'BRG-00016', 'Pulse Oximeter Fingertip Digital',6, 'alkes', 1, 'Beurer',     'PO 45, pengukuran SpO2, detak jantung, dan indeks perfusi, layar OLED',               485000.00, 10, 50, 0, NULL, 1, 2),
(17, 'BRG-00017', 'Infusion Pump Elektrik',          6, 'alkes', 1, 'Terumo',     'TE-LM700, laju infus 0.1-1200 ml/jam, alarm oklusi dan gelembung udara',            14750000.00, 4, 20, 0, NULL, 1, 2),
(18, 'BRG-00018', 'Syringe Pump Digital',            6, 'alkes', 1, 'B. Braun',   'Perfusor Compact Plus, kompatibel spuit 2-60 ml, baterai tahan 10 jam',             16200000.00, 3, 15, 0, NULL, 1, 2),
(19, 'BRG-00019', 'Nebulizer Kompresor Listrik',     6, 'alkes', 1, 'Omron',      'NE-C28, laju nebulisasi 0.4 ml/menit, masker dewasa dan anak',                        920000.00, 5, 25, 0, NULL, 1, 2),
(20, 'BRG-00020', 'Suction Pump Portable Medis',     6, 'alkes', 1, 'Yuwell',     '7E-A, kapasitas hisap >= 18 L/menit, tabung 1000 ml, low noise',                     2350000.00, 3, 12, 0, NULL, 1, 2);

-- Data stok awal per gudang (bervariasi: aman, menipis, habis, dan berlebih untuk uji indikator)
INSERT INTO stock (item_id, warehouse_id, quantity, storage_location) VALUES
(1,  1,  85, 'Rak A-01'),
(2,  1,  18, 'Rak A-02'),   -- menipis (< min_stock 25)
(3,  1,  64, 'Rak A-03'),
(4,  1,  35, 'Rak A-04'),   -- menipis (< min_stock 40)
(5,  2, 180, 'Rak Farmasi F-01'),
(6,  1,  90, 'Rak A-05'),
(7,  2,  10, 'Rak Farmasi F-02'), -- menipis (< min_stock 15)
(8,  1,  12, 'Lemari Alkes B-01'),
(9,  1,   0, 'Lemari Alkes B-02'), -- habis (0)
(10, 1,   8, 'Lemari Alkes B-03'),
(11, 3, 115, 'Rak ATK C-01'),      -- berlebih (> max_stock 100)
(12, 3,  48, 'Rak Umum C-04'),
(13, 1,   4, 'Lemari Elektromedik E-01'),
(14, 1,   6, 'Lemari Elektromedik E-02'),
(15, 1,   2, 'Lemari Elektromedik E-03'), -- menipis (= min_stock 2)
(16, 1,  24, 'Lemari Elektromedik E-04'),
(17, 1,   7, 'Lemari Elektromedik E-05'),
(18, 1,   2, 'Lemari Elektromedik E-06'), -- menipis (< min_stock 3)
(19, 1,  11, 'Lemari Elektromedik E-07'),
(20, 1,   5, 'Lemari Elektromedik E-08');
