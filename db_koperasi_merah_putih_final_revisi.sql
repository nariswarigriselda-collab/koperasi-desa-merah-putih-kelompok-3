CREATE DATABASE IF NOT EXISTS db_koperasi_merah_putih;
USE db_koperasi_merah_putih;

CREATE TABLE Anggota_Desa (
    id_anggota INT AUTO_INCREMENT PRIMARY KEY,
    nik VARCHAR(16) NOT NULL UNIQUE,
    nama_anggota VARCHAR(100) NOT NULL,
    dusun VARCHAR(50) NOT NULL,
    rw VARCHAR(5) NOT NULL,
    no_hp VARCHAR(15) NOT NULL UNIQUE,
    tgl_daftar DATE NOT NULL,
    status_aktif ENUM('Aktif', 'Nonaktif') NOT NULL DEFAULT 'Aktif'
);

CREATE TABLE Pengurus (
    id_pengurus INT AUTO_INCREMENT PRIMARY KEY,
    nama_pengurus VARCHAR(100) NOT NULL,
    jabatan VARCHAR(50) NOT NULL,
    no_hp VARCHAR(15) NOT NULL UNIQUE
);

CREATE TABLE Jenis_Simpanan (
    id_jenis_simpanan INT AUTO_INCREMENT PRIMARY KEY,
    nama_jenis ENUM('Pokok', 'Wajib', 'Sukarela') NOT NULL UNIQUE,
    nominal_wajib_setor DECIMAL(12,2) NOT NULL CHECK (nominal_wajib_setor >= 0),
    keterangan TEXT
);

CREATE TABLE Transaksi_Simpanan (
    id_simpanan INT AUTO_INCREMENT PRIMARY KEY,
    id_anggota INT NOT NULL,
    id_jenis_simpanan INT NOT NULL,
    id_pengurus INT NOT NULL,
    tgl_simpan DATE NOT NULL,
    nominal_simpan DECIMAL(12,2) NOT NULL CHECK (nominal_simpan > 0),
    CONSTRAINT fk_simpanan_anggota FOREIGN KEY (id_anggota) REFERENCES Anggota_Desa(id_anggota),
    CONSTRAINT fk_simpanan_jenis FOREIGN KEY (id_jenis_simpanan) REFERENCES Jenis_Simpanan(id_jenis_simpanan),
    CONSTRAINT fk_simpanan_pengurus FOREIGN KEY (id_pengurus) REFERENCES Pengurus(id_pengurus)
);

CREATE TABLE Pengajuan_Pinjaman (
    id_pinjaman INT AUTO_INCREMENT PRIMARY KEY,
    id_anggota INT NOT NULL,
    id_pengurus INT NOT NULL,
    tgl_pinjam DATE NOT NULL,
    jumlah_pinjaman DECIMAL(12,2) NOT NULL CHECK (jumlah_pinjaman > 0),
    bunga_persen DECIMAL(5,2) NOT NULL CHECK (bunga_persen >= 0),
    tenor_bulan INT NOT NULL CHECK (tenor_bulan > 0),
    status_pinjaman ENUM('Aktif', 'Lunas', 'Ditolak') NOT NULL DEFAULT 'Aktif',
    CONSTRAINT fk_pinjaman_anggota FOREIGN KEY (id_anggota) REFERENCES Anggota_Desa(id_anggota),
    CONSTRAINT fk_pinjaman_pengurus FOREIGN KEY (id_pengurus) REFERENCES Pengurus(id_pengurus)
);

CREATE TABLE Angsuran (
    id_angsuran INT AUTO_INCREMENT PRIMARY KEY,
    id_pinjaman INT NOT NULL,
    id_pengurus INT NOT NULL,
    angsuran_ke INT NOT NULL CHECK (angsuran_ke > 0),
    tgl_bayar DATE NOT NULL,
    nominal_bayar DECIMAL(12,2) NOT NULL CHECK (nominal_bayar > 0),
    CONSTRAINT fk_angsuran_pinjaman FOREIGN KEY (id_pinjaman) REFERENCES Pengajuan_Pinjaman(id_pinjaman),
    CONSTRAINT fk_angsuran_pengurus FOREIGN KEY (id_pengurus) REFERENCES Pengurus(id_pengurus)
);

CREATE TABLE Unit_Usaha_Sembako (
    id_transaksi_sembako INT AUTO_INCREMENT PRIMARY KEY,
    id_anggota INT NOT NULL,
    id_pengurus INT NOT NULL,
    tgl_belanja DATE NOT NULL,
    nama_barang VARCHAR(100) NOT NULL,
    jumlah_barang INT NOT NULL CHECK (jumlah_barang > 0),
    total_harga DECIMAL(12,2) NOT NULL CHECK (total_harga > 0),
    CONSTRAINT fk_sembako_anggota FOREIGN KEY (id_anggota) REFERENCES Anggota_Desa(id_anggota),
    CONSTRAINT fk_sembako_pengurus FOREIGN KEY (id_pengurus) REFERENCES Pengurus(id_pengurus)
);

ALTER TABLE Pengajuan_Pinjaman
ADD COLUMN catatan_validasi VARCHAR(255) NULL AFTER status_pinjaman;

ALTER TABLE Pengurus
MODIFY COLUMN no_hp VARCHAR(16) NOT NULL;

INSERT INTO Anggota_Desa (nik, nama_anggota, dusun, rw, no_hp, tgl_daftar, status_aktif) VALUES
('3523011001900001', 'Budi Santoso', 'Krajan', '02', '081234560001', '2026-01-05', 'Aktif'),
('3523012002920002', 'Rina Wati', 'Melati', '01', '081234560002', '2026-01-06', 'Aktif'),
('3523011503850003', 'Ahmad Fauzi', 'Krajan', '01', '081234560003', '2026-01-08', 'Aktif'),
('3523015504880004', 'Siti Nurhaliza', 'Mawar', '03', '081234560004', '2026-01-10', 'Aktif'),
('3523011205800005', 'Dedi Kurniawan', 'Melati', '02', '081234560005', '2026-01-12', 'Aktif'),
('3523016006950006', 'Lestari Indah', 'Kenanga', '04', '081234560006', '2026-01-15', 'Aktif'),
('3523010507820007', 'Hendra Wijaya', 'Mawar', '01', '081234560007', '2026-01-18', 'Aktif'),
('3523014808910008', 'Dewi Sartika', 'Kenanga', '02', '081234560008', '2026-01-20', 'Aktif'),
('3523012209870009', 'Rizky Pratama', 'Krajan', '03', '081234560009', '2026-01-22', 'Aktif'),
('3523016510930010', 'Nurul Hidayah', 'Mawar', '02', '081234560010', '2026-01-25', 'Nonaktif');

INSERT INTO Pengurus (nama_pengurus, jabatan, no_hp) VALUES
('Siti Aminah', 'Ketua Koperasi', '085700010001'),
('Joko Susilo', 'Bendahara Umum', '085700010002'),
('Ratna Sari', 'Sekretaris', '085700010003'),
('Bambang Pamungkas', 'Staff Simpan Pinjam 1', '085700010004'),
('Yuni Shara', 'Staff Simpan Pinjam 2', '085700010005'),
('Eko Patrio', 'Kepala Unit Sembako', '085700010006'),
('Maya Estianty', 'Kasir Unit Sembako 1', '085700010007'),
('Taufik Hidayat', 'Kasir Unit Sembako 2', '085700010008'),
('Rina Nose', 'Pengawas Internal 1', '085700010009'),
('Andre Taulany', 'Pengawas Internal 2', '085700010010');

INSERT INTO Jenis_Simpanan (nama_jenis, nominal_wajib_setor, keterangan) VALUES
('Pokok', 500000.00, 'Dibayarkan satu kali saat pertama mendaftar menjadi anggota koperasi'),
('Wajib', 100000.00, 'Dibayarkan secara rutin setiap bulan oleh seluruh anggota aktif'),
('Sukarela', 0.00, 'Simpanan bebas tanpa batas nominal minimal untuk tabungan anggota');

INSERT INTO Transaksi_Simpanan (id_anggota, id_jenis_simpanan, id_pengurus, tgl_simpan, nominal_simpan) VALUES
(1, 1, 2, '2026-01-05', 500000.00),
(1, 2, 2, '2026-02-05', 1000000.00),
(2, 1, 2, '2026-01-06', 500000.00),
(2, 2, 4, '2026-02-06', 1500000.00),
(3, 1, 4, '2026-01-08', 500000.00),
(3, 2, 4, '2026-02-08', 200000.00),
(4, 1, 5, '2026-01-10', 500000.00),
(4, 3, 5, '2026-02-10', 750000.00),
(5, 1, 2, '2026-01-12', 500000.00),
(5, 2, 2, '2026-02-12', 300000.00),
(6, 1, 4, '2026-01-15', 500000.00),
(6, 3, 4, '2026-02-15', 400000.00),
(7, 1, 5, '2026-01-18', 500000.00),
(8, 1, 2, '2026-01-20', 500000.00),
(9, 1, 4, '2026-01-22', 500000.00);

INSERT INTO Pengajuan_Pinjaman (id_anggota, id_pengurus, tgl_pinjam, jumlah_pinjaman, bunga_persen, tenor_bulan, status_pinjaman, catatan_validasi) VALUES
(1, 1, '2026-10-01', 3000000.00, 1.50, 3, 'Aktif', 'Disetujui sesuai saldo simpanan'),
(2, 2, '2026-10-05', 5000000.00, 1.20, 3, 'Aktif', 'Disetujui prioritas saldo tinggi'),
(3, 1, '2026-03-10', 1500000.00, 1.50, 3, 'Lunas', 'Pinjaman pertama lunas'),
(4, 4, '2026-04-12', 2000000.00, 1.50, 4, 'Lunas', 'Pembayaran tepat waktu'),
(5, 5, '2026-05-15', 2500000.00, 1.50, 5, 'Lunas', 'Selesai seluruh tenor'),
(6, 1, '2026-06-01', 1000000.00, 1.50, 2, 'Lunas', 'Lunas lebih awal'),
(7, 2, '2026-06-15', 1500000.00, 1.50, 3, 'Lunas', 'Terverifikasi bendahara'),
(8, 4, '2026-07-02', 2000000.00, 1.50, 4, 'Lunas', 'Terverifikasi staff'),
(9, 5, '2026-07-20', 1000000.00, 1.50, 2, 'Lunas', 'Lunas tanpa tunggakan'),
(10, 1, '2026-08-05', 4000000.00, 1.50, 6, 'Ditolak', 'Saldo simpanan belum mencukupi plafon'),
(3, 4, '2026-09-01', 2000000.00, 1.50, 4, 'Aktif', 'Pinjaman kedua setelah yang pertama lunas'),
(4, 5, '2026-09-10', 3000000.00, 1.20, 6, 'Aktif', 'Disetujui untuk modal usaha'),
(5, 1, '2026-10-12', 1500000.00, 1.50, 3, 'Aktif', 'Disetujui ketua koperasi'),
(6, 2, '2026-10-15', 2500000.00, 1.50, 5, 'Aktif', 'Disetujui bendahara'),
(7, 4, '2026-10-20', 5000000.00, 1.50, 10, 'Ditolak', 'Melebihi batas maksimal plafon anggota');

INSERT INTO Angsuran (id_pinjaman, id_pengurus, angsuran_ke, tgl_bayar, nominal_bayar) VALUES
(1, 2, 1, '2026-11-01', 1045000.00),
(1, 2, 2, '2026-12-01', 1045000.00),
(2, 2, 1, '2026-11-05', 1726000.00),
(3, 4, 1, '2026-04-10', 522500.00),
(3, 4, 2, '2026-05-10', 522500.00),
(3, 4, 3, '2026-06-10', 522500.00),
(4, 5, 1, '2026-05-12', 530000.00),
(4, 5, 2, '2026-06-12', 530000.00),
(4, 5, 3, '2026-07-12', 530000.00),
(4, 5, 4, '2026-08-12', 530000.00),
(6, 2, 1, '2026-07-01', 515000.00),
(6, 2, 2, '2026-08-01', 515000.00),
(11, 4, 1, '2026-10-01', 530000.00),
(11, 4, 2, '2026-11-01', 530000.00),
(12, 5, 1, '2026-10-10', 536000.00);

INSERT INTO Unit_Usaha_Sembako (id_anggota, id_pengurus, tgl_belanja, nama_barang, jumlah_barang, total_harga) VALUES
(1, 7, '2026-10-02', 'Beras Premium 5kg', 2, 145000.00),
(2, 7, '2026-10-03', 'Minyak Goreng 2L', 3, 105000.00),
(3, 8, '2026-10-04', 'Gula Pasir 1kg', 5, 85000.00),
(4, 7, '2026-10-05', 'Telur Ayam Ras 1kg', 2, 56000.00),
(5, 8, '2026-10-06', 'Tepung Terigu 1kg', 4, 48000.00),
(6, 6, '2026-10-07', 'Beras Medium 10kg', 1, 130000.00),
(7, 7, '2026-10-08', 'Garam Dapur Halus', 10, 25000.00),
(8, 8, '2026-10-09', 'Kecap Manis Botol 600ml', 2, 44000.00),
(9, 7, '2026-10-10', 'Mie Instan 1 Kardus', 1, 115000.00),
(1, 8, '2026-10-11', 'Kopi Bubuk Kapal 500g', 2, 64000.00),
(2, 6, '2026-10-12', 'Teh Celup Kotak', 5, 35000.00),
(3, 7, '2026-10-13', 'Susu Kental Manis Kaleng', 4, 52000.00),
(4, 8, '2026-10-14', 'Sabun Cuci Piring 800ml', 3, 42000.00),
(5, 7, '2026-10-15', 'Gas LPG 3kg', 2, 40000.00),
(6, 8, '2026-10-16', 'Beras Premium 5kg', 1, 72500.00);

UPDATE Pengajuan_Pinjaman
SET status_pinjaman = 'Lunas',
    catatan_validasi = 'Lunas seluruh cicilan pada Desember 2026'
WHERE id_pinjaman = 1;

UPDATE Anggota_Desa
SET dusun = 'Melati',
    rw = '04'
WHERE id_anggota = 3;

UPDATE Jenis_Simpanan
SET nominal_wajib_setor = 125000.00,
    keterangan = 'Penyesuaian simpanan wajib hasil Rapat Anggota Tahunan (RAT)'
WHERE nama_jenis = 'Wajib';

DELETE FROM Pengajuan_Pinjaman
WHERE id_pinjaman = 15 AND status_pinjaman = 'Ditolak';

DELETE FROM Unit_Usaha_Sembako
WHERE id_transaksi_sembako = 15;

-- ============================================================
-- DATA TAMBAHAN PENGGANTI SETELAH DELETE
-- Menjaga jumlah akhir tabel transaksi minimal 15 baris.
-- ============================================================

-- Pengganti data Pengajuan_Pinjaman yang dihapus sebelumnya.
INSERT INTO Pengajuan_Pinjaman
    (id_anggota, id_pengurus, tgl_pinjam, jumlah_pinjaman,
     bunga_persen, tenor_bulan, status_pinjaman, catatan_validasi)
VALUES
    (8, 3, '2026-11-05', 1200000.00, 1.50, 3, 'Aktif',
     'Data pengganti untuk memenuhi minimal 15 data pengajuan pinjaman');

-- Pengganti data Unit_Usaha_Sembako yang dihapus sebelumnya.
INSERT INTO Unit_Usaha_Sembako
    (id_anggota, id_pengurus, tgl_belanja, nama_barang,
     jumlah_barang, total_harga)
VALUES
    (8, 6, '2026-10-17', 'Minyak Goreng 1L', 2, 36000.00);

-- ============================================================
-- DQL (DATA QUERY LANGUAGE)
-- Kumpulan query JOIN, agregasi, dan SUBQUERY
-- ============================================================

-- 1. INNER JOIN: Menampilkan transaksi simpanan beserta anggota,
--    jenis simpanan, dan pengurus yang melayani.
SELECT
    ts.id_simpanan,
    a.nama_anggota,
    js.nama_jenis,
    p.nama_pengurus,
    ts.tgl_simpan,
    ts.nominal_simpan
FROM Transaksi_Simpanan ts
INNER JOIN Anggota_Desa a
    ON ts.id_anggota = a.id_anggota
INNER JOIN Jenis_Simpanan js
    ON ts.id_jenis_simpanan = js.id_jenis_simpanan
INNER JOIN Pengurus p
    ON ts.id_pengurus = p.id_pengurus
ORDER BY ts.id_simpanan;

-- 2. LEFT JOIN: Menampilkan seluruh anggota desa,
--    termasuk anggota yang belum memiliki transaksi simpanan.
SELECT
    a.id_anggota,
    a.nama_anggota,
    a.dusun,
    COUNT(ts.id_simpanan) AS jumlah_transaksi
FROM Anggota_Desa a
LEFT JOIN Transaksi_Simpanan ts
    ON a.id_anggota = ts.id_anggota
GROUP BY
    a.id_anggota,
    a.nama_anggota,
    a.dusun
ORDER BY a.id_anggota;

-- 3. RIGHT JOIN: Menampilkan seluruh jenis simpanan,
--    termasuk jenis yang belum memiliki transaksi.
SELECT
    ts.id_simpanan,
    a.nama_anggota,
    js.nama_jenis,
    ts.nominal_simpan
FROM Transaksi_Simpanan ts
RIGHT JOIN Jenis_Simpanan js
    ON ts.id_jenis_simpanan = js.id_jenis_simpanan
LEFT JOIN Anggota_Desa a
    ON ts.id_anggota = a.id_anggota
ORDER BY js.id_jenis_simpanan, ts.id_simpanan;

-- 4. AGREGASI: Menghitung jumlah, total, rata-rata,
--    nilai minimum, dan maksimum transaksi simpanan.
SELECT
    COUNT(*) AS jumlah_transaksi,
    SUM(nominal_simpan) AS total_simpanan,
    AVG(nominal_simpan) AS rata_rata_simpanan,
    MIN(nominal_simpan) AS simpanan_terkecil,
    MAX(nominal_simpan) AS simpanan_terbesar
FROM Transaksi_Simpanan;

-- 5. GROUP BY dan HAVING: Rekap transaksi dan total simpanan
--    per dusun dengan total simpanan minimal Rp1.500.000.
SELECT
    a.dusun,
    COUNT(ts.id_simpanan) AS jumlah_transaksi,
    SUM(ts.nominal_simpan) AS total_simpanan
FROM Anggota_Desa a
INNER JOIN Transaksi_Simpanan ts
    ON a.id_anggota = ts.id_anggota
GROUP BY a.dusun
HAVING SUM(ts.nominal_simpan) >= 1500000
ORDER BY total_simpanan DESC;

-- 6. SINGLE-ROW SUBQUERY: Menampilkan pinjaman
--    dengan jumlah di atas rata-rata seluruh pinjaman.
SELECT
    id_pinjaman,
    id_anggota,
    jumlah_pinjaman,
    status_pinjaman
FROM Pengajuan_Pinjaman
WHERE jumlah_pinjaman > (
    SELECT AVG(jumlah_pinjaman)
    FROM Pengajuan_Pinjaman
)
ORDER BY jumlah_pinjaman DESC;

-- 7. SINGLE-ROW SUBQUERY: Menampilkan pinjaman
--    dengan jumlah pinjaman paling besar.
SELECT
    id_pinjaman,
    id_anggota,
    jumlah_pinjaman,
    status_pinjaman
FROM Pengajuan_Pinjaman
WHERE jumlah_pinjaman = (
    SELECT MAX(jumlah_pinjaman)
    FROM Pengajuan_Pinjaman
);

-- 8. MULTIPLE-ROW SUBQUERY: Menampilkan anggota
--    yang pernah melakukan simpanan jenis Pokok atau Wajib.
SELECT
    id_anggota,
    nama_anggota,
    dusun
FROM Anggota_Desa
WHERE id_anggota IN (
    SELECT id_anggota
    FROM Transaksi_Simpanan
    WHERE id_jenis_simpanan IN (
        SELECT id_jenis_simpanan
        FROM Jenis_Simpanan
        WHERE nama_jenis IN ('Pokok', 'Wajib')
    )
)
ORDER BY id_anggota;

-- 9. MULTIPLE-ROW SUBQUERY: Menampilkan anggota
--    yang memiliki pengajuan pinjaman berstatus Aktif atau Lunas.
SELECT
    id_anggota,
    nama_anggota,
    dusun
FROM Anggota_Desa
WHERE id_anggota IN (
    SELECT id_anggota
    FROM Pengajuan_Pinjaman
    WHERE status_pinjaman IN ('Aktif', 'Lunas')
)
ORDER BY id_anggota;
