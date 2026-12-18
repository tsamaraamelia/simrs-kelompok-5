-- =====================================================================
-- 04_pengadaan_anggota4.sql  (milik Anggota 4: Pengadaan & Pembelian)
-- Tabel : purchase_requests, purchase_request_details, purchase_orders, purchase_order_details,
--         purchase_receipts, purchase_receipt_details, purchase_returns, purchase_return_details
-- =====================================================================
-- Aturan:
--  * Semua primary key: id INT UNSIGNED NOT NULL AUTO_INCREMENT
--  * Semua foreign key: INT UNSIGNED (tipe HARUS sama persis dengan kolom yang dirujuk)
--  * Kolom pencatat user (created_by, approved_by, ...) -> REFERENCES users (id)
--  * Kolom nomor otomatis (transaction_no, po_no, ...) wajib UNIQUE
--  * ENGINE=InnoDB (wajib supaya foreign key dan database transaction berfungsi)
--  * Pakai CREATE TABLE biasa (database dibuat ulang lewat file 00)
--  * Hanya pemilik file yang mengedit file ini
-- Bergantung pada: users (01), items, suppliers, warehouses, hospital_units (02),
--                  stock_transactions (03) untuk integrasi penerimaan -> barang masuk.
-- =====================================================================
USE simrs_inventaris;

-- ---------------------------------------------------------------------
-- 1. PERMINTAAN PEMBELIAN (purchase_requests)
--    Prefix nomor otomatis: PR (contoh: PR-202612-0001)
-- ---------------------------------------------------------------------
CREATE TABLE purchase_requests (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    pr_no            VARCHAR(30)  NOT NULL,
    pr_date          DATE         NOT NULL,
    hospital_unit_id INT UNSIGNED NULL,       -- unit pemohon (opsional, NULL jika pengadaan stok gudang)
    warehouse_id     INT UNSIGNED NULL,       -- gudang tujuan pemenuhan stok
    needed_date      DATE         NULL,
    priority         ENUM('rendah','normal','tinggi','cito') NOT NULL DEFAULT 'normal',
    notes            TEXT         NULL,
    status           ENUM('draft','menunggu','disetujui','ditolak','diproses_po','selesai','dibatalkan') NOT NULL DEFAULT 'menunggu',
    approved_by      INT UNSIGNED NULL,
    approved_at      DATETIME     NULL,
    reject_reason    VARCHAR(255) NULL,
    form_token       CHAR(32)     NULL,
    created_by       INT UNSIGNED NOT NULL,
    created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pr_no (pr_no),
    UNIQUE KEY uq_pr_token (form_token),
    KEY idx_pr_date (pr_date),
    KEY idx_pr_status (status),
    KEY idx_pr_unit (hospital_unit_id),
    KEY idx_pr_warehouse (warehouse_id),
    KEY idx_pr_approved_by (approved_by),
    KEY idx_pr_created_by (created_by),
    CONSTRAINT fk_pr_unit        FOREIGN KEY (hospital_unit_id) REFERENCES hospital_units (id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_pr_warehouse   FOREIGN KEY (warehouse_id)     REFERENCES warehouses (id)     ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_pr_approved_by FOREIGN KEY (approved_by)      REFERENCES users (id)          ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_pr_created_by  FOREIGN KEY (created_by)       REFERENCES users (id)          ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 2. DETAIL PERMINTAAN PEMBELIAN (purchase_request_details)
-- ---------------------------------------------------------------------
CREATE TABLE purchase_request_details (
    id                  INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    purchase_request_id INT UNSIGNED  NOT NULL,
    item_id             INT UNSIGNED  NOT NULL,
    quantity            INT UNSIGNED  NOT NULL,
    estimated_price     DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    notes               VARCHAR(255)  NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_prd_pr_item (purchase_request_id, item_id),
    KEY idx_prd_item (item_id),
    CONSTRAINT fk_prd_pr   FOREIGN KEY (purchase_request_id) REFERENCES purchase_requests (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_prd_item FOREIGN KEY (item_id)             REFERENCES items (id)             ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 3. SURAT PESANAN PEMBELIAN (purchase_orders)
--    Prefix nomor otomatis: PO (contoh: PO-202612-0001)
-- ---------------------------------------------------------------------
CREATE TABLE purchase_orders (
    id                  INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    po_no               VARCHAR(30)   NOT NULL,
    po_date             DATE          NOT NULL,
    expected_date       DATE          NULL,
    purchase_request_id INT UNSIGNED  NULL,   -- NULL jika PO dibuat langsung tanpa PR
    supplier_id         INT UNSIGNED  NOT NULL,
    warehouse_id        INT UNSIGNED  NOT NULL,
    subtotal            DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    tax_percent         DECIMAL(5,2)  NOT NULL DEFAULT 0.00,
    tax_amount          DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    discount_amount     DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    total_amount        DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    payment_terms       VARCHAR(100)  NULL,
    notes               TEXT          NULL,
    status              ENUM('draft','menunggu','disetujui','ditolak','dikirim','diterima_sebagian','selesai','dibatalkan') NOT NULL DEFAULT 'menunggu',
    approved_by         INT UNSIGNED  NULL,
    approved_at         DATETIME      NULL,
    reject_reason       VARCHAR(255)  NULL,
    form_token          CHAR(32)      NULL,
    created_by          INT UNSIGNED  NOT NULL,
    created_at          DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME      NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_po_no (po_no),
    UNIQUE KEY uq_po_token (form_token),
    KEY idx_po_date (po_date),
    KEY idx_po_status (status),
    KEY idx_po_pr (purchase_request_id),
    KEY idx_po_supplier (supplier_id),
    KEY idx_po_warehouse (warehouse_id),
    KEY idx_po_approved_by (approved_by),
    KEY idx_po_created_by (created_by),
    CONSTRAINT fk_po_pr          FOREIGN KEY (purchase_request_id) REFERENCES purchase_requests (id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_po_supplier    FOREIGN KEY (supplier_id)         REFERENCES suppliers (id)         ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_po_warehouse   FOREIGN KEY (warehouse_id)        REFERENCES warehouses (id)        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_po_approved_by FOREIGN KEY (approved_by)         REFERENCES users (id)             ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_po_created_by  FOREIGN KEY (created_by)          REFERENCES users (id)             ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 4. DETAIL SURAT PESANAN PEMBELIAN (purchase_order_details)
-- ---------------------------------------------------------------------
CREATE TABLE purchase_order_details (
    id                INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    purchase_order_id INT UNSIGNED  NOT NULL,
    item_id           INT UNSIGNED  NOT NULL,
    quantity          INT UNSIGNED  NOT NULL,
    received_quantity INT UNSIGNED  NOT NULL DEFAULT 0,
    unit_price        DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    subtotal          DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    notes             VARCHAR(255)  NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pod_po_item (purchase_order_id, item_id),
    KEY idx_pod_item (item_id),
    CONSTRAINT fk_pod_po   FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_pod_item FOREIGN KEY (item_id)           REFERENCES items (id)           ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 5. PENERIMAAN PEMBELIAN (purchase_receipts)
--    Prefix nomor otomatis: PNR (contoh: PNR-202612-0001)
-- ---------------------------------------------------------------------
CREATE TABLE purchase_receipts (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    receipt_no        VARCHAR(30)  NOT NULL,
    receipt_date      DATETIME     NOT NULL,
    purchase_order_id INT UNSIGNED NOT NULL,
    supplier_id       INT UNSIGNED NOT NULL,
    warehouse_id      INT UNSIGNED NOT NULL,
    delivery_note_no  VARCHAR(50)  NULL,      -- nomor surat jalan pemasok
    invoice_no        VARCHAR(50)  NULL,      -- nomor faktur/invoice pemasok
    proof_file        VARCHAR(255) NULL,
    notes             TEXT         NULL,
    status            ENUM('draft','diterima','dibatalkan') NOT NULL DEFAULT 'diterima',
    received_by       INT UNSIGNED NOT NULL,
    created_by        INT UNSIGNED NOT NULL,
    form_token        CHAR(32)     NULL,
    created_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pnr_no (receipt_no),
    UNIQUE KEY uq_pnr_token (form_token),
    KEY idx_pnr_date (receipt_date),
    KEY idx_pnr_status (status),
    KEY idx_pnr_po (purchase_order_id),
    KEY idx_pnr_supplier (supplier_id),
    KEY idx_pnr_warehouse (warehouse_id),
    KEY idx_pnr_received_by (received_by),
    KEY idx_pnr_created_by (created_by),
    CONSTRAINT fk_pnr_po          FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_pnr_supplier    FOREIGN KEY (supplier_id)       REFERENCES suppliers (id)       ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_pnr_warehouse   FOREIGN KEY (warehouse_id)      REFERENCES warehouses (id)      ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_pnr_received_by FOREIGN KEY (received_by)       REFERENCES users (id)           ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_pnr_created_by  FOREIGN KEY (created_by)        REFERENCES users (id)           ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 6. DETAIL PENERIMAAN PEMBELIAN (purchase_receipt_details)
--    stock_transaction_id terhubung ke stock_transactions (Anggota 3)
--    saat penerimaan memanggil stok_catat('barang_masuk', ...).
-- ---------------------------------------------------------------------
CREATE TABLE purchase_receipt_details (
    id                       INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    purchase_receipt_id      INT UNSIGNED  NOT NULL,
    purchase_order_detail_id INT UNSIGNED  NULL,
    item_id                  INT UNSIGNED  NOT NULL,
    quantity_received        INT UNSIGNED  NOT NULL,
    unit_price               DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    batch_no                 VARCHAR(50)   NULL,
    expiry_date              DATE          NULL,
    item_condition           ENUM('baik','rusak','tidak_sesuai') NOT NULL DEFAULT 'baik',
    stock_transaction_id     INT UNSIGNED  NULL,
    notes                    VARCHAR(255)  NULL,
    PRIMARY KEY (id),
    KEY idx_pnrd_receipt (purchase_receipt_id),
    KEY idx_pnrd_pod (purchase_order_detail_id),
    KEY idx_pnrd_item (item_id),
    KEY idx_pnrd_stock_trx (stock_transaction_id),
    CONSTRAINT fk_pnrd_receipt   FOREIGN KEY (purchase_receipt_id)      REFERENCES purchase_receipts (id)      ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_pnrd_pod       FOREIGN KEY (purchase_order_detail_id) REFERENCES purchase_order_details (id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_pnrd_item      FOREIGN KEY (item_id)                  REFERENCES items (id)                  ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_pnrd_stock_trx FOREIGN KEY (stock_transaction_id)     REFERENCES stock_transactions (id)     ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 7. RETUR PEMBELIAN (purchase_returns)
--    Prefix nomor otomatis: RTR (contoh: RTR-202612-0001)
-- ---------------------------------------------------------------------
CREATE TABLE purchase_returns (
    id                  INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    return_no           VARCHAR(30)   NOT NULL,
    return_date         DATE          NOT NULL,
    purchase_receipt_id INT UNSIGNED  NOT NULL,
    purchase_order_id   INT UNSIGNED  NULL,
    supplier_id         INT UNSIGNED  NOT NULL,
    warehouse_id        INT UNSIGNED  NOT NULL,
    reason              VARCHAR(255)  NOT NULL,
    resolution          ENUM('tukar_barang','potong_tagihan','refund') NOT NULL DEFAULT 'tukar_barang',
    total_amount        DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    status              ENUM('menunggu','disetujui','dikirim_ke_supplier','selesai','ditolak','dibatalkan') NOT NULL DEFAULT 'menunggu',
    approved_by         INT UNSIGNED  NULL,
    approved_at         DATETIME      NULL,
    notes               TEXT          NULL,
    form_token          CHAR(32)      NULL,
    created_by          INT UNSIGNED  NOT NULL,
    created_at          DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME      NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_rtr_no (return_no),
    UNIQUE KEY uq_rtr_token (form_token),
    KEY idx_rtr_date (return_date),
    KEY idx_rtr_status (status),
    KEY idx_rtr_receipt (purchase_receipt_id),
    KEY idx_rtr_po (purchase_order_id),
    KEY idx_rtr_supplier (supplier_id),
    KEY idx_rtr_warehouse (warehouse_id),
    KEY idx_rtr_approved_by (approved_by),
    KEY idx_rtr_created_by (created_by),
    CONSTRAINT fk_rtr_receipt     FOREIGN KEY (purchase_receipt_id) REFERENCES purchase_receipts (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_rtr_po          FOREIGN KEY (purchase_order_id)   REFERENCES purchase_orders (id)   ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_rtr_supplier    FOREIGN KEY (supplier_id)         REFERENCES suppliers (id)         ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_rtr_warehouse   FOREIGN KEY (warehouse_id)        REFERENCES warehouses (id)        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_rtr_approved_by FOREIGN KEY (approved_by)         REFERENCES users (id)             ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_rtr_created_by  FOREIGN KEY (created_by)          REFERENCES users (id)             ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 8. DETAIL RETUR PEMBELIAN (purchase_return_details)
-- ---------------------------------------------------------------------
CREATE TABLE purchase_return_details (
    id                         INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    purchase_return_id         INT UNSIGNED  NOT NULL,
    purchase_receipt_detail_id INT UNSIGNED  NULL,
    item_id                    INT UNSIGNED  NOT NULL,
    quantity                   INT UNSIGNED  NOT NULL,
    unit_price                 DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    subtotal                   DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    batch_no                   VARCHAR(50)   NULL,
    reason                     VARCHAR(255)  NULL,
    stock_transaction_id       INT UNSIGNED  NULL,
    PRIMARY KEY (id),
    KEY idx_rtrd_return (purchase_return_id),
    KEY idx_rtrd_pnrd (purchase_receipt_detail_id),
    KEY idx_rtrd_item (item_id),
    KEY idx_rtrd_stock_trx (stock_transaction_id),
    CONSTRAINT fk_rtrd_return    FOREIGN KEY (purchase_return_id)         REFERENCES purchase_returns (id)         ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_rtrd_pnrd      FOREIGN KEY (purchase_receipt_detail_id) REFERENCES purchase_receipt_details (id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_rtrd_item      FOREIGN KEY (item_id)                    REFERENCES items (id)                    ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_rtrd_stock_trx FOREIGN KEY (stock_transaction_id)       REFERENCES stock_transactions (id)       ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

-- =====================================================================
-- DATA AWAL (untuk pengujian modul Pengadaan & Pembelian, Okt-Des 2026)
-- Referensi user: 1=admin, 2=gudang, 3=kepalaunit, 4=pengadaan, 6=manajemen
-- =====================================================================

-- 1. Purchase Request (10 PR)
INSERT INTO purchase_requests
(id, pr_no, pr_date, hospital_unit_id, warehouse_id, needed_date, priority, notes, status, approved_by, approved_at, reject_reason, created_by) VALUES
(1,  'PR-202610-0001', '2026-10-03', 3, 1, '2026-10-08', 'tinggi', 'Pengadaan BHP steril untuk persiapan jadwal operasi elektif dan darurat bulan Oktober.', 'selesai',     6,    '2026-10-03 13:20:00', NULL, 4),
(2,  'PR-202610-0002', '2026-10-14', 4, 1, '2026-10-20', 'normal', 'Penambahan alat pemeriksaan dasar ruang Poli Umum 1-3 seiring peningkatan kunjungan rawat jalan.', 'selesai', 6,    '2026-10-14 15:45:00', NULL, 4),
(3,  'PR-202611-0001', '2026-11-04', 2, 2, '2026-11-09', 'normal', 'Restock cairan infus dan antiseptik bulanan untuk perawatan pasien Rawat Inap Mawar.', 'selesai',           6,    '2026-11-04 16:10:00', NULL, 4),
(4,  'PR-202611-0002', '2026-11-12', 5, 3, '2026-11-25', 'rendah', 'Permintaan cadangan kertas administrasi hasil pemeriksaan laboratorium.', 'ditolak',                        6,    '2026-11-13 09:30:00', 'Stok Kertas HVS di Gudang Umum & ATK masih berlebih (115 rim > maks 100 rim). Pengajuan ditunda ke periode berikutnya.', 4),
(5,  'PR-202611-0003', '2026-11-20', 5, 1, '2026-11-24', 'cito',   'Pengadaan mendesak BHP sampling darah akibat lonjakan pemeriksaan pasien rujukan.', 'selesai',              1,    '2026-11-20 11:05:00', NULL, 4),
(6,  'PR-202612-0001', '2026-12-01', 1, 1, '2026-12-05', 'tinggi', 'Pengadaan restock sarung tangan dan kasa steril untuk kebutuhan triase dan tindakan IGD.', 'selesai',       6,    '2026-12-01 14:00:00', NULL, 3),
(7,  'PR-202612-0002', '2026-12-08', 1, 1, '2026-12-16', 'tinggi', 'Penggantian termometer ruang triase yang habis dan tambahan masker tindakan IGD.', 'diproses_po',            6,    '2026-12-08 14:40:00', NULL, 3),
(8,  'PR-202612-0003', '2026-12-10', 2, 2, '2026-12-18', 'normal', 'Pengajuan tambahan antiseptik dan cairan infus untuk perawatan luka ruang Rawat Inap Mawar.', 'disetujui',   6,    '2026-12-11 09:15:00', NULL, 4),
(9,  'PR-202612-0004', '2026-12-14', 4, 3, '2026-12-22', 'normal', 'Persiapan hand sanitizer dan kebutuhan administrasi Poli Umum menjelang libur akhir tahun.', 'menunggu',     NULL, NULL,                  NULL, 4),
(10, 'PR-202612-0005', '2026-12-17', 3, 2, '2026-12-26', 'tinggi', 'Pengajuan tambahan cairan antiseptik dan infus kamar operasi OK-1 dan OK-2 untuk akhir Desember.', 'menunggu', NULL, NULL,              NULL, 4);

INSERT INTO purchase_request_details
(id, purchase_request_id, item_id, quantity, estimated_price, notes) VALUES
(1,  1,  1,  60,   35000.00, 'Kebutuhan kamar operasi OK-1 dan OK-2'),
(2,  1,  3,  40,  115000.00, 'Spuit steril sekali pakai'),
(3,  1,  4,  80,   18000.00, 'Kasa tindakan bedah'),
(4,  2,  8,   4,  525000.00, 'Penggantian unit lama di ruang poli'),
(5,  2, 10,   2, 1450000.00, 'Unit tambahan dokter umum'),
(6,  3,  5, 120,   14500.00, 'Restock cairan infus rutin'),
(7,  3,  7,  30,   48000.00, 'Antiseptik perawatan luka'),
(8,  4, 11,  40,   58000.00, 'Cadangan cetak hasil laboratorium'),
(9,  5,  2,  40,   65000.00, 'Pengambilan sampel darah darurat'),
(10, 5,  6,  45,   22000.00, 'Antiseptik kulit sebelum flebotomi'),
(11, 6,  2,  30,   65000.00, 'Stok menipis di bawah batas minimum'),
(12, 6,  4,  50,   18000.00, 'Kebutuhan tindakan triase IGD'),
(13, 7,  9,   8,  410000.00, 'Stok gudang kosong (0 unit)'),
(14, 7,  1,  50,   35000.00, 'Stok cadangan triase IGD'),
(15, 8,  7,  20,   48000.00, 'Persiapan stok cairan antiseptik'),
(16, 8,  5,  60,   14500.00, 'Cadangan cairan infus ruang Mawar'),
(17, 9, 12,  35,   38000.00, 'Isi ulang dispenser ruang tunggu'),
(18, 9, 11,  15,   58000.00, 'Formulir rujukan dan resep rawat jalan'),
(19, 10, 7,  25,   48000.00, 'Sterilisasi area tindakan bedah'),
(20, 10, 5,  80,   14500.00, 'Buffer cairan infus libur akhir tahun');

-- 2. Purchase Order (10 PO — mencakup 4 pemasok dan 3 gudang)
INSERT INTO purchase_orders
(id, po_no, po_date, expected_date, purchase_request_id, supplier_id, warehouse_id, subtotal, tax_percent, tax_amount, discount_amount, total_amount, payment_terms, notes, status, approved_by, approved_at, reject_reason, created_by) VALUES
(1,  'PO-202610-0001', '2026-10-04', '2026-10-08', 1,    1, 1, 8140000.00, 11.00, 895400.00,      0.00, 9035400.00, 'Net 30', 'Pemenuhan PR-202610-0001 ke PT Medika Nusantara Jaya.', 'selesai',                     6,    '2026-10-04 10:15:00', NULL, 4),
(2,  'PO-202610-0002', '2026-10-15', '2026-10-21', 2,    2, 1, 5000000.00, 11.00, 539000.00, 100000.00, 5439000.00, 'Net 30', 'Pengadaan alat kesehatan Poli Umum dengan potongan diskon kontrak Rp100.000.', 'selesai', 6,  '2026-10-15 11:00:00', NULL, 4),
(3,  'PO-202610-0003', '2026-10-22', '2026-10-26', NULL, 4, 3, 2590000.00, 11.00, 284900.00,      0.00, 2874900.00, 'COD',    'Pesanan langsung kebutuhan rutin alat tulis dan sanitasi Gudang Umum & ATK.', 'selesai', 6,   '2026-10-22 14:20:00', NULL, 4),
(4,  'PO-202611-0001', '2026-11-05', '2026-11-09', 3,    3, 2, 3180000.00, 11.00, 349800.00,      0.00, 3529800.00, 'Net 14', 'Restock cairan infus dan povidone iodine Gudang Farmasi Utama.', 'selesai',             6,    '2026-11-05 09:50:00', NULL, 4),
(5,  'PO-202611-0002', '2026-11-15', '2026-11-22', NULL, 4, 3, 1920000.00, 11.00, 211200.00,      0.00, 2131200.00, 'Net 30', 'Pesanan langsung tambahan kertas HVS dan hand sanitizer yang dibatalkan sebelum pengiriman.', 'dibatalkan', NULL, NULL, 'Dibatalkan atas permintaan kepala gudang karena kapasitas rak Gudang Umum & ATK masih penuh.', 4),
(6,  'PO-202611-0003', '2026-11-20', '2026-11-24', 5,    1, 1, 3590000.00, 11.00, 394900.00,      0.00, 3984900.00, 'Net 30', 'Pesanan cito kebutuhan sampling darah Laboratorium Klinik.', 'selesai',                 1,    '2026-11-20 13:00:00', NULL, 4),
(7,  'PO-202612-0001', '2026-12-02', '2026-12-05', 6,    1, 1, 2850000.00, 11.00, 313500.00,      0.00, 3163500.00, 'Net 30', 'Pemenuhan PR-202612-0001 ke PT Medika Nusantara Jaya.', 'selesai',                      6,    '2026-12-02 10:30:00', NULL, 4),
(8,  'PO-202612-0002', '2026-12-09', '2026-12-16', 7,    2, 1, 5030000.00, 11.00, 553300.00,      0.00, 5583300.00, 'Net 30', 'Pemenuhan PR-202612-0002; pengiriman tahap pertama sudah tiba sebagian di Gudang Logistik Pusat.', 'diterima_sebagian', 6, '2026-12-09 10:00:00', NULL, 4),
(9,  'PO-202612-0003', '2026-12-12', '2026-12-19', NULL, 3, 2, 1450000.00, 11.00, 159500.00,      0.00, 1609500.00, 'Net 14', 'Pesanan langsung restock cairan infus NaCl 0.9% untuk Gudang Farmasi Utama.', 'disetujui', 6, '2026-12-12 15:15:00', NULL, 4),
(10, 'PO-202612-0004', '2026-12-15', '2026-12-22', NULL, 4, 3, 2100000.00, 11.00, 231000.00,      0.00, 2331000.00, 'Net 30', 'Pesanan langsung perlengkapan sanitasi dan ATK akhir tahun; barang sedang dikirim vendor.', 'dikirim', 6, '2026-12-15 14:30:00', NULL, 4);

INSERT INTO purchase_order_details
(id, purchase_order_id, item_id, quantity, received_quantity, unit_price, subtotal, notes) VALUES
(1,  1,  1,  60,  60,   35000.00, 2100000.00, 'Masker Bedah 3 Ply Earloop'),
(2,  1,  3,  40,  40,  115000.00, 4600000.00, 'Spuit 3 ml + Jarum 23G'),
(3,  1,  4,  80,  80,   18000.00, 1440000.00, 'Kasa Steril 16x16 cm'),
(4,  2,  8,   4,   4,  525000.00, 2100000.00, 'Tensimeter Digital Lengan'),
(5,  2, 10,   2,   2, 1450000.00, 2900000.00, 'Stetoskop Dual Head Dewasa'),
(6,  3, 11,  25,  25,   58000.00, 1450000.00, 'Kertas HVS A4 80 gsm'),
(7,  3, 12,  30,  30,   38000.00, 1140000.00, 'Hand Sanitizer Gel 500 ml'),
(8,  4,  5, 120, 120,   14500.00, 1740000.00, 'Cairan Infus NaCl 0.9% 500 ml'),
(9,  4,  7,  30,  30,   48000.00, 1440000.00, 'Povidone Iodine 10% 300 ml'),
(10, 5, 11,  20,   0,   58000.00, 1160000.00, 'Dibatalkan bersama PO'),
(11, 5, 12,  20,   0,   38000.00,  760000.00, 'Dibatalkan bersama PO'),
(12, 6,  2,  40,  40,   65000.00, 2600000.00, 'Sarung Tangan Nitril Non-Powder'),
(13, 6,  6,  45,  45,   22000.00,  990000.00, 'Alkohol Swab 70%'),
(14, 7,  2,  30,  30,   65000.00, 1950000.00, 'Sarung Tangan Nitril Non-Powder'),
(15, 7,  4,  50,  50,   18000.00,  900000.00, 'Kasa Steril 16x16 cm'),
(16, 8,  9,   8,   5,  410000.00, 3280000.00, 'Sisa 3 unit menunggu pengiriman tahap 2'),
(17, 8,  1,  50,  30,   35000.00, 1750000.00, 'Sisa 20 box menunggu pengiriman tahap 2'),
(18, 9,  5, 100,   0,   14500.00, 1450000.00, 'Cairan Infus NaCl 0.9% 500 ml'),
(19, 10, 12, 40,   0,   38000.00, 1520000.00, 'Dalam pengiriman vendor'),
(20, 10, 11, 10,   0,   58000.00,  580000.00, 'Dalam pengiriman vendor');

-- 3. Penerimaan Pembelian (7 PNR)
INSERT INTO purchase_receipts
(id, receipt_no, receipt_date, purchase_order_id, supplier_id, warehouse_id, delivery_note_no, invoice_no, notes, status, received_by, created_by) VALUES
(1, 'PNR-202610-0001', '2026-10-07 10:15:00', 1, 1, 1, 'SJ-MNJ-20261007', 'INV-MNJ-2026-061', 'Seluruh item BHP bedah diterima lengkap sesuai surat jalan.', 'diterima', 2, 4),
(2, 'PNR-202610-0002', '2026-10-20 14:30:00', 2, 2, 1, 'SJ-PAM-20261020', 'INV-PAM-2026-019', 'Unit tensimeter dan stetoskop lolos cek fungsi awal.', 'diterima', 2, 4),
(3, 'PNR-202610-0003', '2026-10-26 09:20:00', 3, 4, 3, 'SJ-GKS-20261026', 'INV-GKS-2026-044', 'Penerimaan kertas HVS dan hand sanitizer di Gudang Umum & ATK.', 'diterima', 2, 4),
(4, 'PNR-202611-0001', '2026-11-09 11:05:00', 4, 3, 2, 'SJ-FSA-20261109', 'INV-FSA-2026-112', 'Penerimaan infus dan antiseptik; 3 botol antiseptik bocor ditindaklanjuti retur.', 'diterima', 2, 4),
(5, 'PNR-202611-0002', '2026-11-23 15:40:00', 6, 1, 1, 'SJ-MNJ-20261123', 'INV-MNJ-2026-074', 'Pengiriman cito diterima utuh di Gudang Logistik Pusat.', 'diterima', 2, 4),
(6, 'PNR-202612-0001', '2026-12-05 09:45:00', 7, 1, 1, 'SJ-MNJ-20261205', 'INV-MNJ-2026-081', 'Penerimaan barang PO-202612-0001 di Gudang Logistik Pusat.', 'diterima', 2, 4),
(7, 'PNR-202612-0002', '2026-12-14 13:15:00', 8, 2, 1, 'SJ-PAM-20261214', 'INV-PAM-2026-052', 'Pengiriman tahap 1; sisa 3 unit termometer dan 20 box masker menyusul.', 'diterima', 2, 4);

INSERT INTO purchase_receipt_details
(id, purchase_receipt_id, purchase_order_detail_id, item_id, quantity_received, unit_price, batch_no, expiry_date, item_condition, stock_transaction_id, notes) VALUES
(1,  1,  1,  1,  60,   35000.00, 'BCH-MSK-2610A', '2028-06-30', 'baik', NULL, 'Kemasan tersegel utuh'),
(2,  1,  2,  3,  40,  115000.00, 'BCH-SPT-2610A', '2028-03-31', 'baik', NULL, 'Sterilisasi aman'),
(3,  1,  3,  4,  80,   18000.00, 'BCH-KS-2610B',  '2027-09-30', 'baik', NULL, 'Diterima lengkap'),
(4,  2,  4,  8,   4,  525000.00, 'SN-OMR-2610',   NULL,         'baik', NULL, 'Garansi resmi terlampir'),
(5,  2,  5, 10,   2, 1450000.00, 'SN-LTM-2610',   NULL,         'baik', NULL, 'Kondisi fisik dan akustik baik'),
(6,  3,  6, 11,  25,   58000.00, NULL,            NULL,         'baik', NULL, 'Kertas kering tanpa lembap'),
(7,  3,  7, 12,  30,   38000.00, 'BCH-HSG-2610',  '2027-10-31', 'baik', NULL, 'Pompa botol berfungsi normal'),
(8,  4,  8,  5, 120,   14500.00, 'BCH-NCL-2611',  '2027-08-15', 'baik', NULL, 'Seluruh flabot jernih dan utuh'),
(9,  4,  9,  7,  30,   48000.00, 'BCH-PVD-2611',  '2027-05-31', 'baik', NULL, '3 botol ditemukan merembes saat QC ulang'),
(10, 5, 12,  2,  40,   65000.00, 'BCH-NT-2611',   '2027-12-31', 'baik', NULL, 'Sesuai spesifikasi ukuran M'),
(11, 5, 13,  6,  45,   22000.00, 'BCH-ASW-2611',  '2027-11-30', 'baik', NULL, 'Diterima utuh'),
(12, 6, 14,  2,  30,   65000.00, 'BCH-NT-2612',   '2027-12-31', 'baik', NULL, '28 box baik, 2 box terdeteksi kemasan penyok saat QC'),
(13, 6, 15,  4,  50,   18000.00, 'BCH-KS-2612',   '2027-09-30', 'baik', NULL, 'Seluruh kemasan steril dalam kondisi baik'),
(14, 7, 16,  9,   5,  410000.00, 'SN-BRR-2612',   NULL,         'baik', NULL, 'Tiba 5 dari 8 unit sesuai surat jalan tahap 1'),
(15, 7, 17,  1,  30,   35000.00, 'BCH-MSK-2612',  '2028-06-30', 'baik', NULL, 'Tiba 30 dari 50 box; kemasan baik');

-- 4. Retur Pembelian (3 RTR)
INSERT INTO purchase_returns
(id, return_no, return_date, purchase_receipt_id, purchase_order_id, supplier_id, warehouse_id, reason, resolution, total_amount, status, approved_by, approved_at, notes, created_by) VALUES
(1, 'RTR-202611-0001', '2026-11-10', 4, 4, 3, 2, '3 botol Povidone Iodine bocor pada bagian tutup saat inspeksi gudang farmasi', 'potong_tagihan', 144000.00, 'selesai',   6,    '2026-11-10 14:20:00', 'Nota kredit potongan tagihan telah diterbitkan pemasok pada faktur INV-FSA-2026-112.', 4),
(2, 'RTR-202612-0001', '2026-12-06', 6, 7, 1, 1, 'Kemasan luar 2 box sarung tangan penyok dan segel terbuka', 'tukar_barang',             130000.00, 'disetujui', 6,    '2026-12-06 11:20:00', 'Menunggu penggantian unit baru dari PT Medika Nusantara Jaya.', 4),
(3, 'RTR-202612-0002', '2026-12-16', 7, 8, 2, 1, '1 unit termometer menampilkan error kalibrasi saat uji fungsi awal', 'tukar_barang',     410000.00, 'menunggu',  NULL, NULL,                  'Menunggu persetujuan manajemen untuk pengiriman balik dan penukaran unit baru.', 4);

INSERT INTO purchase_return_details
(id, purchase_return_id, purchase_receipt_detail_id, item_id, quantity, unit_price, subtotal, batch_no, reason, stock_transaction_id) VALUES
(1, 1,  9, 7, 3,  48000.00, 144000.00, 'BCH-PVD-2611', 'Segel tutup botol retak dan cairan merembes', NULL),
(2, 2, 12, 2, 2,  65000.00, 130000.00, 'BCH-NT-2612',  'Segel box terbuka saat pengecekan gudang',    NULL),
(3, 3, 14, 9, 1, 410000.00, 410000.00, 'SN-BRR-2612',  'Layar indikator error E02 saat pengetesan suhu', NULL);