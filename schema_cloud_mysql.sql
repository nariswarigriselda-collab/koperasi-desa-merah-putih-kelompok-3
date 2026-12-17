-- =====================================================================
-- SKEMA CLOUD MYSQL: SISTEM INFORMASI KOPERASI DESA MERAH PUTIH (3NF)
-- Kompatibel dengan TiDB Cloud Serverless, Aiven for MySQL, & MySQL 8+
-- Catatan: Jika layanan cloud sudah menyediakan nama database tetap
-- (misalnya `defaultdb` di Aiven), hapus/komentari 2 baris CREATE/USE
-- di bawah ini lalu pilih database tersebut sebelum menjalankan script.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS db_koperasi_merah_putih;
USE db_koperasi_merah_putih;

CREATE TABLE IF NOT EXISTS Anggota_Desa (
    id_anggota INT AUTO_INCREMENT PRIMARY KEY,
    nik VARCHAR(16) NOT NULL UNIQUE,
    nama_anggota VARCHAR(100) NOT NULL,
    dusun VARCHAR(50) NOT NULL,
    rw VARCHAR(5) NOT NULL,
    no_hp VARCHAR(15) NOT NULL UNIQUE,
    tgl_daftar DATE NOT NULL,
    status_aktif ENUM('Aktif', 'Nonaktif') NOT NULL DEFAULT 'Aktif'
);

CREATE TABLE IF NOT EXISTS Pengurus (
    id_pengurus INT AUTO_INCREMENT PRIMARY KEY,
    nama_pengurus VARCHAR(100) NOT NULL,
    jabatan VARCHAR(50) NOT NULL,
    no_hp VARCHAR(16) NOT NULL UNIQUE
);

CREATE TABLE IF NOT EXISTS Jenis_Simpanan (
    id_jenis_simpanan INT AUTO_INCREMENT PRIMARY KEY,
    nama_jenis ENUM('Pokok', 'Wajib', 'Sukarela') NOT NULL UNIQUE,
    nominal_wajib_setor DECIMAL(12,2) NOT NULL CHECK (nominal_wajib_setor >= 0),
    keterangan TEXT
);

CREATE TABLE IF NOT EXISTS Transaksi_Simpanan (
    id_simpanan INT AUTO_INCREMENT PRIMARY KEY,
    id_anggota INT NOT NULL,
    id_jenis_simpanan INT NOT NULL,
    id_pengurus INT NOT NULL,
    tgl_simpan DATE NOT NULL,
    nominal_simpan DECIMAL(12,2) NOT NULL CHECK (nominal_simpan > 0),
    status_transaksi ENUM('Valid', 'Dibatalkan') NOT NULL DEFAULT 'Valid',
    CONSTRAINT fk_simpanan_anggota FOREIGN KEY (id_anggota) REFERENCES Anggota_Desa(id_anggota),
    CONSTRAINT fk_simpanan_jenis FOREIGN KEY (id_jenis_simpanan) REFERENCES Jenis_Simpanan(id_jenis_simpanan),
    CONSTRAINT fk_simpanan_pengurus FOREIGN KEY (id_pengurus) REFERENCES Pengurus(id_pengurus)
);

CREATE TABLE IF NOT EXISTS Pengajuan_Pinjaman (
    id_pinjaman INT AUTO_INCREMENT PRIMARY KEY,
    id_anggota INT NOT NULL,
    id_pengurus INT NOT NULL,
    tgl_pinjam DATE NOT NULL,
    jumlah_pinjaman DECIMAL(12,2) NOT NULL CHECK (jumlah_pinjaman > 0),
    bunga_persen DECIMAL(5,2) NOT NULL CHECK (bunga_persen >= 0),
    tenor_bulan INT NOT NULL CHECK (tenor_bulan > 0),
    status_pinjaman ENUM('Aktif', 'Lunas', 'Ditolak') NOT NULL DEFAULT 'Aktif',
    catatan_validasi VARCHAR(255) NULL,
    CONSTRAINT fk_pinjaman_anggota FOREIGN KEY (id_anggota) REFERENCES Anggota_Desa(id_anggota),
    CONSTRAINT fk_pinjaman_pengurus FOREIGN KEY (id_pengurus) REFERENCES Pengurus(id_pengurus)
);

CREATE TABLE IF NOT EXISTS Angsuran (
    id_angsuran INT AUTO_INCREMENT PRIMARY KEY,
    id_pinjaman INT NOT NULL,
    id_pengurus INT NOT NULL,
    angsuran_ke INT NOT NULL CHECK (angsuran_ke > 0),
    tgl_bayar DATE NOT NULL,
    nominal_bayar DECIMAL(12,2) NOT NULL CHECK (nominal_bayar > 0),
    CONSTRAINT fk_angsuran_pinjaman FOREIGN KEY (id_pinjaman) REFERENCES Pengajuan_Pinjaman(id_pinjaman),
    CONSTRAINT fk_angsuran_pengurus FOREIGN KEY (id_pengurus) REFERENCES Pengurus(id_pengurus)
);

CREATE TABLE IF NOT EXISTS Unit_Usaha_Sembako (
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

-- =====================================================================
-- DATA AWAL (KONDISI AKHIR SESUAI db_koperasi_merah_putih_final_revisi)
-- =====================================================================

INSERT INTO Anggota_Desa (id_anggota, nik, nama_anggota, dusun, rw, no_hp, tgl_daftar, status_aktif) VALUES
(1, '3523011001900001', 'Budi Santoso', 'Krajan', '02', '081234560001', '2026-01-05', 'Aktif'),
(2, '3523012002920002', 'Rina Wati', 'Melati', '01', '081234560002', '2026-01-06', 'Aktif'),
(3, '3523011503850003', 'Ahmad Fauzi', 'Melati', '04', '081234560003', '2026-01-08', 'Aktif'),
(4, '3523015504880004', 'Siti Nurhaliza', 'Mawar', '03', '081234560004', '2026-01-10', 'Aktif'),
(5, '3523011205800005', 'Dedi Kurniawan', 'Melati', '02', '081234560005', '2026-01-12', 'Aktif'),
(6, '3523016006950006', 'Lestari Indah', 'Kenanga', '04', '081234560006', '2026-01-15', 'Aktif'),
(7, '3523010507820007', 'Hendra Wijaya', 'Mawar', '01', '081234560007', '2026-01-18', 'Aktif'),
(8, '3523014808910008', 'Dewi Sartika', 'Kenanga', '02', '081234560008', '2026-01-20', 'Aktif'),
(9, '3523012209870009', 'Rizky Pratama', 'Krajan', '03', '081234560009', '2026-01-22', 'Aktif'),
(10, '3523016510930010', 'Nurul Hidayah', 'Mawar', '02', '081234560010', '2026-01-25', 'Nonaktif');

INSERT INTO Pengurus (id_pengurus, nama_pengurus, jabatan, no_hp) VALUES
(1, 'Siti Aminah', 'Ketua Koperasi', '085700010001'),
(2, 'Joko Susilo', 'Bendahara Umum', '085700010002'),
(3, 'Ratna Sari', 'Sekretaris', '085700010003'),
(4, 'Bambang Pamungkas', 'Staff Simpan Pinjam 1', '085700010004'),
(5, 'Yuni Shara', 'Staff Simpan Pinjam 2', '085700010005'),
(6, 'Eko Patrio', 'Kepala Unit Sembako', '085700010006'),
(7, 'Maya Estianty', 'Kasir Unit Sembako 1', '085700010007'),
(8, 'Taufik Hidayat', 'Kasir Unit Sembako 2', '085700010008'),
(9, 'Rina Nose', 'Pengawas Internal 1', '085700010009'),
(10, 'Andre Taulany', 'Pengawas Internal 2', '085700010010');

INSERT INTO Jenis_Simpanan (id_jenis_simpanan, nama_jenis, nominal_wajib_setor, keterangan) VALUES
(1, 'Pokok', 500000.00, 'Dibayarkan satu kali saat pertama mendaftar menjadi anggota koperasi'),
(2, 'Wajib', 125000.00, 'Penyesuaian simpanan wajib hasil Rapat Anggota Tahunan (RAT)'),
(3, 'Sukarela', 0.00, 'Simpanan bebas tanpa batas nominal minimal untuk tabungan anggota');

INSERT INTO Transaksi_Simpanan (id_simpanan, id_anggota, id_jenis_simpanan, id_pengurus, tgl_simpan, nominal_simpan, status_transaksi) VALUES
(1, 1, 1, 2, '2026-01-05', 500000.00, 'Valid'),
(2, 1, 2, 2, '2026-02-05', 1000000.00, 'Valid'),
(3, 2, 1, 2, '2026-01-06', 500000.00, 'Valid'),
(4, 2, 2, 4, '2026-02-06', 1500000.00, 'Valid'),
(5, 3, 1, 4, '2026-01-08', 500000.00, 'Valid'),
(6, 3, 2, 4, '2026-02-08', 200000.00, 'Valid'),
(7, 4, 1, 5, '2026-01-10', 500000.00, 'Valid'),
(8, 4, 3, 5, '2026-02-10', 750000.00, 'Valid'),
(9, 5, 1, 2, '2026-01-12', 500000.00, 'Valid'),
(10, 5, 2, 2, '2026-02-12', 300000.00, 'Valid'),
(11, 6, 1, 4, '2026-01-15', 500000.00, 'Valid'),
(12, 6, 3, 4, '2026-02-15', 400000.00, 'Valid'),
(13, 7, 1, 5, '2026-01-18', 500000.00, 'Valid'),
(14, 8, 1, 2, '2026-01-20', 500000.00, 'Valid'),
(15, 9, 1, 4, '2026-01-22', 500000.00, 'Valid');

INSERT INTO Pengajuan_Pinjaman (id_pinjaman, id_anggota, id_pengurus, tgl_pinjam, jumlah_pinjaman, bunga_persen, tenor_bulan, status_pinjaman, catatan_validasi) VALUES
(1, 1, 1, '2026-10-01', 3000000.00, 1.50, 3, 'Lunas', 'Lunas seluruh cicilan pada Desember 2026'),
(2, 2, 2, '2026-10-05', 5000000.00, 1.20, 3, 'Aktif', 'Disetujui prioritas saldo tinggi'),
(3, 3, 1, '2026-03-10', 1500000.00, 1.50, 3, 'Lunas', 'Pinjaman pertama lunas'),
(4, 4, 4, '2026-04-12', 2000000.00, 1.50, 4, 'Lunas', 'Pembayaran tepat waktu'),
(5, 5, 5, '2026-05-15', 2500000.00, 1.50, 5, 'Lunas', 'Selesai seluruh tenor'),
(6, 6, 1, '2026-06-01', 1000000.00, 1.50, 2, 'Lunas', 'Lunas lebih awal'),
(7, 7, 2, '2026-06-15', 1500000.00, 1.50, 3, 'Lunas', 'Terverifikasi bendahara'),
(8, 8, 4, '2026-07-02', 2000000.00, 1.50, 4, 'Lunas', 'Terverifikasi staff'),
(9, 9, 5, '2026-07-20', 1000000.00, 1.50, 2, 'Lunas', 'Lunas tanpa tunggakan'),
(10, 10, 1, '2026-08-05', 4000000.00, 1.50, 6, 'Ditolak', 'Saldo simpanan belum mencukupi plafon'),
(11, 3, 4, '2026-09-01', 2000000.00, 1.50, 4, 'Aktif', 'Pinjaman kedua setelah yang pertama lunas'),
(12, 4, 5, '2026-09-10', 3000000.00, 1.20, 6, 'Aktif', 'Disetujui untuk modal usaha'),
(13, 5, 1, '2026-10-12', 1500000.00, 1.50, 3, 'Aktif', 'Disetujui ketua koperasi'),
(14, 6, 2, '2026-10-15', 2500000.00, 1.50, 5, 'Aktif', 'Disetujui bendahara'),
(16, 8, 3, '2026-11-05', 1200000.00, 1.50, 3, 'Aktif', 'Data pengganti untuk memenuhi minimal 15 data pengajuan pinjaman');

INSERT INTO Angsuran (id_angsuran, id_pinjaman, id_pengurus, angsuran_ke, tgl_bayar, nominal_bayar) VALUES
(1, 1, 2, 1, '2026-11-01', 1045000.00),
(2, 1, 2, 2, '2026-12-01', 1045000.00),
(3, 2, 2, 1, '2026-11-05', 1726000.00),
(4, 3, 4, 1, '2026-04-10', 522500.00),
(5, 3, 4, 2, '2026-05-10', 522500.00),
(6, 3, 4, 3, '2026-06-10', 522500.00),
(7, 4, 5, 1, '2026-05-12', 530000.00),
(8, 4, 5, 2, '2026-06-12', 530000.00),
(9, 4, 5, 3, '2026-07-12', 530000.00),
(10, 4, 5, 4, '2026-08-12', 530000.00),
(11, 6, 2, 1, '2026-07-01', 515000.00),
(12, 6, 2, 2, '2026-08-01', 515000.00),
(13, 11, 4, 1, '2026-10-01', 530000.00),
(14, 11, 4, 2, '2026-11-01', 530000.00),
(15, 12, 5, 1, '2026-10-10', 536000.00);

INSERT INTO Unit_Usaha_Sembako (id_transaksi_sembako, id_anggota, id_pengurus, tgl_belanja, nama_barang, jumlah_barang, total_harga) VALUES
(1, 1, 7, '2026-10-02', 'Beras Premium 5kg', 2, 145000.00),
(2, 2, 7, '2026-10-03', 'Minyak Goreng 2L', 3, 105000.00),
(3, 3, 8, '2026-10-04', 'Gula Pasir 1kg', 5, 85000.00),
(4, 4, 7, '2026-10-05', 'Telur Ayam Ras 1kg', 2, 56000.00),
(5, 5, 8, '2026-10-06', 'Tepung Terigu 1kg', 4, 48000.00),
(6, 6, 6, '2026-10-07', 'Beras Medium 10kg', 1, 130000.00),
(7, 7, 7, '2026-10-08', 'Garam Dapur Halus', 10, 25000.00),
(8, 8, 8, '2026-10-09', 'Kecap Manis Botol 600ml', 2, 44000.00),
(9, 9, 7, '2026-10-10', 'Mie Instan 1 Kardus', 1, 115000.00),
(10, 1, 8, '2026-10-11', 'Kopi Bubuk Kapal 500g', 2, 64000.00),
(11, 2, 6, '2026-10-12', 'Teh Celup Kotak', 5, 35000.00),
(12, 3, 7, '2026-10-13', 'Susu Kental Manis Kaleng', 4, 52000.00),
(13, 4, 8, '2026-10-14', 'Sabun Cuci Piring 800ml', 3, 42000.00),
(14, 5, 7, '2026-10-15', 'Gas LPG 3kg', 2, 40000.00),
(16, 8, 6, '2026-10-17', 'Minyak Goreng 1L', 2, 36000.00);
