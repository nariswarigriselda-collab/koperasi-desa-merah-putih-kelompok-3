const {
  getPool,
  ensureAuditColumn,
  getBatasTanggalWib,
  isValidTanggalWib,
} = require('./_db');

const KATALOG_SEMBAKO = {
  'Beras 1kg': 23000,
  'Beras Premium 5kg': 72500,
  'Gula Pasir 1kg': 15000,
  'Minyak Goreng 1L': 18000,
  'Minyak Goreng 2L': 35000,
  'Telur Ayam Ras 1kg': 28000,
  'Tepung Terigu 1kg': 12000,
  'Gas LPG 3kg': 20000,
  'Mie Instan 1 Kardus': 115000,
  'Kopi Bubuk Kapal 500g': 32000,
  'Teh Celup Kotak': 7000,
  'Susu Kental Manis Kaleng': 13000,
};

const DEFAULT_DUSUN = ['Krajan', 'Melati', 'Mawar', 'Kenanga'];

function parseBody(req) {
  if (!req.body) return {};
  if (typeof req.body === 'string') {
    try {
      return JSON.parse(req.body);
    } catch {
      return {};
    }
  }
  return req.body;
}

function onlyDigits(val) {
  return String(val ?? '').replace(/\D/g, '');
}

function onlyLetters(val) {
  return String(val ?? '').replace(/[^a-zA-Z\s]/g, '').trim();
}

function mapDbError(err) {
  if (err && err.code === 'ER_DUP_ENTRY') {
    return 'Data ganda terdeteksi: NIK atau Nomor HP sudah terdaftar di database.';
  }
  if (err && err.code === 'ER_NO_REFERENCED_ROW_2') {
    return 'Referensi data induk (anggota, pengurus, jenis simpanan, atau pinjaman) tidak ditemukan.';
  }
  return err && err.message ? err.message : 'Terjadi kesalahan pada server basis data.';
}

async function handleBootstrap(pool) {
  const [
    [statAnggota],
    [statSimpanan],
    [statPinjaman],
    [statSembako],
    [dusunRekap],
    [jenisRekap],
    [pinjamanDiatasRata],
    [anggotaRows],
    [pengurusRows],
    [jenisRows],
    [simpananRows],
    [pinjamanRows],
    [angsuranRows],
    [angsuranCounts],
    [sembakoRows],
  ] = await Promise.all([
    pool.query("SELECT COUNT(*) AS total FROM Anggota_Desa WHERE status_aktif = 'Aktif'"),
    pool.query("SELECT COALESCE(SUM(nominal_simpan), 0) AS total FROM Transaksi_Simpanan WHERE status_transaksi = 'Valid'"),
    pool.query("SELECT COALESCE(SUM(jumlah_pinjaman), 0) AS total FROM Pengajuan_Pinjaman WHERE status_pinjaman = 'Aktif'"),
    pool.query("SELECT COALESCE(SUM(total_harga), 0) AS total FROM Unit_Usaha_Sembako"),
    pool.query(`
      SELECT a.dusun, COUNT(ts.id_simpanan) AS jumlah_transaksi, SUM(ts.nominal_simpan) AS total_simpanan
      FROM Anggota_Desa a
      INNER JOIN Transaksi_Simpanan ts ON a.id_anggota = ts.id_anggota
      WHERE ts.status_transaksi = 'Valid'
      GROUP BY a.dusun
      ORDER BY total_simpanan DESC
    `),
    pool.query(`
      SELECT js.nama_jenis, COALESCE(SUM(ts.nominal_simpan), 0) AS total
      FROM Jenis_Simpanan js
      LEFT JOIN Transaksi_Simpanan ts ON js.id_jenis_simpanan = ts.id_jenis_simpanan AND ts.status_transaksi = 'Valid'
      GROUP BY js.id_jenis_simpanan, js.nama_jenis
      ORDER BY js.id_jenis_simpanan ASC
    `),
    pool.query(`
      SELECT p.id_pinjaman, a.nama_anggota, p.jumlah_pinjaman, p.tenor_bulan, p.status_pinjaman
      FROM Pengajuan_Pinjaman p
      INNER JOIN Anggota_Desa a ON p.id_anggota = a.id_anggota
      WHERE p.jumlah_pinjaman > (SELECT AVG(jumlah_pinjaman) FROM Pengajuan_Pinjaman)
      ORDER BY p.jumlah_pinjaman DESC
    `),
    pool.query('SELECT * FROM Anggota_Desa ORDER BY id_anggota ASC'),
    pool.query('SELECT * FROM Pengurus ORDER BY id_pengurus ASC'),
    pool.query('SELECT * FROM Jenis_Simpanan ORDER BY id_jenis_simpanan ASC'),
    pool.query(`
      SELECT ts.*, a.nama_anggota, js.nama_jenis, p.nama_pengurus
      FROM Transaksi_Simpanan ts
      INNER JOIN Anggota_Desa a ON ts.id_anggota = a.id_anggota
      INNER JOIN Jenis_Simpanan js ON ts.id_jenis_simpanan = js.id_jenis_simpanan
      INNER JOIN Pengurus p ON ts.id_pengurus = p.id_pengurus
      ORDER BY ts.id_simpanan DESC
    `),
    pool.query(`
      SELECT p.*, a.nama_anggota
      FROM Pengajuan_Pinjaman p
      INNER JOIN Anggota_Desa a ON p.id_anggota = a.id_anggota
      ORDER BY p.id_pinjaman DESC
    `),
    pool.query(`
      SELECT ang.*, a.nama_anggota, pg.nama_pengurus
      FROM Angsuran ang
      INNER JOIN Pengajuan_Pinjaman p ON ang.id_pinjaman = p.id_pinjaman
      INNER JOIN Anggota_Desa a ON p.id_anggota = a.id_anggota
      INNER JOIN Pengurus pg ON ang.id_pengurus = pg.id_pengurus
      ORDER BY ang.id_angsuran DESC
    `),
    pool.query('SELECT id_pinjaman, COUNT(*) AS jumlah FROM Angsuran GROUP BY id_pinjaman'),
    pool.query(`
      SELECT u.*, a.nama_anggota, p.nama_pengurus
      FROM Unit_Usaha_Sembako u
      INNER JOIN Anggota_Desa a ON u.id_anggota = a.id_anggota
      INNER JOIN Pengurus p ON u.id_pengurus = p.id_pengurus
      ORDER BY u.id_transaksi_sembako DESC
    `),
  ]);

  const dusunSet = new Set(DEFAULT_DUSUN);
  for (const row of anggotaRows) {
    if (row.dusun) dusunSet.add(row.dusun);
  }

  const angsuranCountMap = {};
  for (const row of angsuranCounts) {
    angsuranCountMap[row.id_pinjaman] = Number(row.jumlah);
  }

  return {
    ok: true,
    database: process.env.DB_NAME || 'db_koperasi_merah_putih',
    batas_tanggal: getBatasTanggalWib(),
    stats: {
      anggota_aktif: Number(statAnggota[0].total),
      total_simpanan: Number(statSimpanan[0].total),
      pinjaman_aktif: Number(statPinjaman[0].total),
      omzet_sembako: Number(statSembako[0].total),
    },
    dusun_rekap: dusunRekap,
    jenis_rekap: jenisRekap,
    pinjaman_di_atas_rata: pinjamanDiatasRata,
    anggota: anggotaRows,
    dusun_list: Array.from(dusunSet),
    pengurus: pengurusRows,
    jenis_simpanan: jenisRows,
    simpanan: simpananRows,
    pinjaman: pinjamanRows,
    angsuran: angsuranRows,
    angsuran_count_map: angsuranCountMap,
    sembako: sembakoRows,
    katalog_sembako: Object.entries(KATALOG_SEMBAKO).map(([nama, harga]) => ({ nama, harga })),
  };
}

async function resolveNominalSimpanan(pool, idJenis, rawNominal) {
  const [rows] = await pool.execute(
    'SELECT nama_jenis, nominal_wajib_setor FROM Jenis_Simpanan WHERE id_jenis_simpanan = ?',
    [idJenis]
  );
  if (rows.length === 0) return { error: 'Jenis simpanan tidak ditemukan.' };
  const jenis = rows[0];
  if (jenis.nama_jenis === 'Pokok' || jenis.nama_jenis === 'Wajib') {
    return { nominal: Number(jenis.nominal_wajib_setor) };
  }
  const n = Number(rawNominal);
  if (!Number.isFinite(n) || n <= 0) {
    return { error: 'Nominal simpanan sukarela harus lebih dari Rp 0.' };
  }
  return { nominal: n };
}

module.exports = async function handler(req, res) {
  res.setHeader('Cache-Control', 'no-store');
  res.setHeader('Content-Type', 'application/json; charset=utf-8');

  const action = String((req.query && req.query.action) || '');

  try {
    const pool = getPool();
    await ensureAuditColumn(pool);

    if (req.method === 'GET' && action === 'bootstrap') {
      const data = await handleBootstrap(pool);
      return res.status(200).json(data);
    }

    if (req.method !== 'POST') {
      return res.status(405).json({ ok: false, message: 'Metode HTTP tidak diizinkan.' });
    }

    const body = parseBody(req);

    // ==================== ANGGOTA ====================
    if (action === 'anggota_create' || action === 'anggota_update') {
      const nik = onlyDigits(body.nik);
      const nama = onlyLetters(body.nama_anggota);
      const rw = onlyDigits(body.rw);
      const noHp = onlyDigits(body.no_hp);
      const tgl = String(body.tgl_daftar || '');
      const status = body.status_aktif === 'Nonaktif' ? 'Nonaktif' : 'Aktif';
      const dusunPilih = String(body.dusun || '').trim();
      const dusun = dusunPilih === '__NEW__' ? onlyLetters(body.dusun_baru) : onlyLetters(dusunPilih);

      if (nik.length !== 16) {
        return res.status(400).json({ ok: false, message: 'NIK wajib terdiri dari tepat 16 digit angka.' });
      }
      if (!nama) {
        return res.status(400).json({ ok: false, message: 'Nama lengkap wajib diisi huruf.' });
      }
      if (!dusun) {
        return res.status(400).json({ ok: false, message: 'Nama dusun wajib diisi huruf.' });
      }
      if (!rw || rw.length > 5) {
        return res.status(400).json({ ok: false, message: 'RW wajib berupa angka (maksimal 5 digit).' });
      }
      if (!noHp || noHp.length > 15) {
        return res.status(400).json({ ok: false, message: 'Nomor HP wajib berupa angka (maksimal 15 digit).' });
      }
      if (!isValidTanggalWib(tgl)) {
        return res.status(400).json({ ok: false, message: 'Tanggal daftar hanya diperbolehkan hari ini atau kemarin (WIB).' });
      }

      if (action === 'anggota_create') {
        await pool.execute(
          `INSERT INTO Anggota_Desa (nik, nama_anggota, dusun, rw, no_hp, tgl_daftar, status_aktif)
           VALUES (?, ?, ?, ?, ?, ?, ?)`,
          [nik, nama, dusun, rw, noHp, tgl, status]
        );
        return res.status(200).json({ ok: true, message: `Anggota baru ${nama} (Dusun ${dusun}) berhasil didaftarkan.` });
      }

      const idAnggota = Number(body.id_anggota);
      if (!Number.isInteger(idAnggota) || idAnggota <= 0) {
        return res.status(400).json({ ok: false, message: 'ID anggota tidak valid.' });
      }
      await pool.execute(
        `UPDATE Anggota_Desa
         SET nik = ?, nama_anggota = ?, dusun = ?, rw = ?, no_hp = ?, tgl_daftar = ?, status_aktif = ?
         WHERE id_anggota = ?`,
        [nik, nama, dusun, rw, noHp, tgl, status, idAnggota]
      );
      return res.status(200).json({ ok: true, message: `Data anggota ${nama} berhasil diperbarui.` });
    }

    // ==================== SIMPANAN ====================
    if (action === 'simpanan_create') {
      const idAnggota = Number(body.id_anggota);
      const idJenis = Number(body.id_jenis_simpanan);
      const idPengurus = Number(body.id_pengurus);
      const tgl = String(body.tgl_simpan || '');

      if (!isValidTanggalWib(tgl)) {
        return res.status(400).json({ ok: false, message: 'Tanggal setoran hanya diperbolehkan hari ini atau kemarin (WIB).' });
      }
      const [agRows] = await pool.execute('SELECT status_aktif FROM Anggota_Desa WHERE id_anggota = ?', [idAnggota]);
      if (agRows.length === 0 || agRows[0].status_aktif !== 'Aktif') {
        return res.status(400).json({ ok: false, message: 'Hanya anggota berstatus Aktif yang dapat melakukan setoran.' });
      }

      const nomRes = await resolveNominalSimpanan(pool, idJenis, body.nominal_simpan);
      if (nomRes.error) return res.status(400).json({ ok: false, message: nomRes.error });

      await pool.execute(
        `INSERT INTO Transaksi_Simpanan (id_anggota, id_jenis_simpanan, id_pengurus, tgl_simpan, nominal_simpan, status_transaksi)
         VALUES (?, ?, ?, ?, ?, 'Valid')`,
        [idAnggota, idJenis, idPengurus, tgl, nomRes.nominal]
      );
      return res.status(200).json({ ok: true, message: 'Transaksi simpanan berhasil dicatat dengan status Valid.' });
    }

    if (action === 'simpanan_update') {
      const idSimpanan = Number(body.id_simpanan);
      const idAnggota = Number(body.id_anggota);
      const idJenis = Number(body.id_jenis_simpanan);
      const idPengurus = Number(body.id_pengurus);
      const tgl = String(body.tgl_simpan || '');

      if (!Number.isInteger(idSimpanan) || idSimpanan <= 0) {
        return res.status(400).json({ ok: false, message: 'ID simpanan tidak valid.' });
      }
      if (!isValidTanggalWib(tgl)) {
        return res.status(400).json({ ok: false, message: 'Tanggal setoran hanya diperbolehkan hari ini atau kemarin (WIB).' });
      }
      const nomRes = await resolveNominalSimpanan(pool, idJenis, body.nominal_simpan);
      if (nomRes.error) return res.status(400).json({ ok: false, message: nomRes.error });

      const [result] = await pool.execute(
        `UPDATE Transaksi_Simpanan
         SET id_anggota = ?, id_jenis_simpanan = ?, id_pengurus = ?, tgl_simpan = ?, nominal_simpan = ?
         WHERE id_simpanan = ? AND status_transaksi = 'Valid'`,
        [idAnggota, idJenis, idPengurus, tgl, nomRes.nominal, idSimpanan]
      );
      if (result.affectedRows === 0) {
        return res.status(400).json({ ok: false, message: 'Transaksi tidak ditemukan atau berstatus Dibatalkan.' });
      }
      return res.status(200).json({ ok: true, message: `Transaksi simpanan #${idSimpanan} berhasil diperbarui.` });
    }

    if (action === 'simpanan_toggle') {
      const idSimpanan = Number(body.id_simpanan);
      const current = String(body.current_status || 'Valid');
      const statusBaru = current === 'Valid' ? 'Dibatalkan' : 'Valid';
      await pool.execute(
        'UPDATE Transaksi_Simpanan SET status_transaksi = ? WHERE id_simpanan = ?',
        [statusBaru, idSimpanan]
      );
      return res.status(200).json({ ok: true, message: `Status transaksi simpanan #${idSimpanan} diubah menjadi ${statusBaru}.` });
    }

    // ==================== PINJAMAN & ANGSURAN ====================
    if (action === 'pinjaman_create') {
      const idAnggota = Number(body.id_anggota);
      const idPengurus = Number(body.id_pengurus);
      const tgl = String(body.tgl_pinjam || '');
      const jumlah = Number(body.jumlah_pinjaman);
      const bunga = Number(body.bunga_persen);
      const tenor = Number(body.tenor_bulan);
      const catatan = String(body.catatan_validasi || '').trim().slice(0, 255);

      if (!isValidTanggalWib(tgl)) {
        return res.status(400).json({ ok: false, message: 'Tanggal pengajuan pinjaman hanya diperbolehkan hari ini atau kemarin (WIB).' });
      }
      if (!Number.isFinite(jumlah) || jumlah <= 0 || !Number.isInteger(tenor) || tenor <= 0 || !Number.isFinite(bunga) || bunga < 0) {
        return res.status(400).json({ ok: false, message: 'Nominal pinjaman, bunga, dan tenor harus valid.' });
      }
      const [agRows] = await pool.execute('SELECT status_aktif FROM Anggota_Desa WHERE id_anggota = ?', [idAnggota]);
      if (agRows.length === 0 || agRows[0].status_aktif !== 'Aktif') {
        return res.status(400).json({ ok: false, message: 'Anggota harus berstatus Aktif untuk mengajukan pinjaman.' });
      }
      const [cekAktif] = await pool.execute(
        "SELECT id_pinjaman FROM Pengajuan_Pinjaman WHERE id_anggota = ? AND status_pinjaman = 'Aktif'",
        [idAnggota]
      );
      if (cekAktif.length > 0) {
        return res.status(409).json({
          ok: false,
          message: 'Ditolak Aturan Bisnis: Anggota tersebut masih memiliki pinjaman berstatus Aktif yang belum lunas.',
        });
      }

      await pool.execute(
        `INSERT INTO Pengajuan_Pinjaman (id_anggota, id_pengurus, tgl_pinjam, jumlah_pinjaman, bunga_persen, tenor_bulan, status_pinjaman, catatan_validasi)
         VALUES (?, ?, ?, ?, ?, ?, 'Aktif', ?)`,
        [idAnggota, idPengurus, tgl, jumlah, bunga, tenor, catatan || 'Disetujui pengurus']
      );
      return res.status(200).json({ ok: true, message: 'Pengajuan pinjaman berhasil disetujui dan dicatat.' });
    }

    if (action === 'pinjaman_lunas') {
      const idPinjaman = Number(body.id_pinjaman);
      await pool.execute(
        "UPDATE Pengajuan_Pinjaman SET status_pinjaman = 'Lunas', catatan_validasi = 'Lunas seluruh cicilan' WHERE id_pinjaman = ?",
        [idPinjaman]
      );
      return res.status(200).json({ ok: true, message: `Pinjaman #${idPinjaman} berhasil ditandai Lunas.` });
    }

    if (action === 'angsuran_create') {
      const idPinjaman = Number(body.id_pinjaman);
      const idPengurus = Number(body.id_pengurus);
      const angsuranKe = Number(body.angsuran_ke);
      const tgl = String(body.tgl_bayar || '');
      const nominal = Number(body.nominal_bayar);

      if (!isValidTanggalWib(tgl)) {
        return res.status(400).json({ ok: false, message: 'Tanggal pembayaran angsuran hanya diperbolehkan hari ini atau kemarin (WIB).' });
      }
      if (!Number.isInteger(angsuranKe) || angsuranKe <= 0 || !Number.isFinite(nominal) || nominal <= 0) {
        return res.status(400).json({ ok: false, message: 'Angsuran ke- dan nominal bayar harus lebih dari 0.' });
      }
      const [pRows] = await pool.execute('SELECT status_pinjaman FROM Pengajuan_Pinjaman WHERE id_pinjaman = ?', [idPinjaman]);
      if (pRows.length === 0 || pRows[0].status_pinjaman !== 'Aktif') {
        return res.status(400).json({ ok: false, message: 'Pembayaran angsuran hanya untuk pinjaman berstatus Aktif.' });
      }

      await pool.execute(
        `INSERT INTO Angsuran (id_pinjaman, id_pengurus, angsuran_ke, tgl_bayar, nominal_bayar)
         VALUES (?, ?, ?, ?, ?)`,
        [idPinjaman, idPengurus, angsuranKe, tgl, nominal]
      );
      return res.status(200).json({ ok: true, message: `Pembayaran angsuran ke-${angsuranKe} untuk Pinjaman #${idPinjaman} berhasil dicatat.` });
    }

    // ==================== UNIT USAHA SEMBAKO ====================
    if (action === 'sembako_create') {
      const idAnggota = Number(body.id_anggota);
      const idPengurus = Number(body.id_pengurus);
      const tgl = String(body.tgl_belanja || '');
      const namaBarang = String(body.nama_barang || '');
      const jumlah = Number(body.jumlah_barang);

      if (!isValidTanggalWib(tgl)) {
        return res.status(400).json({ ok: false, message: 'Tanggal belanja hanya diperbolehkan hari ini atau kemarin (WIB).' });
      }
      if (!Object.prototype.hasOwnProperty.call(KATALOG_SEMBAKO, namaBarang)) {
        return res.status(400).json({ ok: false, message: 'Barang harus dipilih dari katalog resmi koperasi.' });
      }
      if (!Number.isInteger(jumlah) || jumlah <= 0) {
        return res.status(400).json({ ok: false, message: 'Jumlah barang minimal 1.' });
      }
      const [agRows] = await pool.execute('SELECT status_aktif FROM Anggota_Desa WHERE id_anggota = ?', [idAnggota]);
      if (agRows.length === 0 || agRows[0].status_aktif !== 'Aktif') {
        return res.status(400).json({ ok: false, message: 'Hanya anggota berstatus Aktif yang dapat bertransaksi sembako.' });
      }

      const totalHarga = KATALOG_SEMBAKO[namaBarang] * jumlah;
      await pool.execute(
        `INSERT INTO Unit_Usaha_Sembako (id_anggota, id_pengurus, tgl_belanja, nama_barang, jumlah_barang, total_harga)
         VALUES (?, ?, ?, ?, ?, ?)`,
        [idAnggota, idPengurus, tgl, namaBarang, jumlah, totalHarga]
      );
      return res.status(200).json({
        ok: true,
        message: `Transaksi ${namaBarang} (${jumlah}x) senilai Rp ${totalHarga.toLocaleString('id-ID')} berhasil dicatat.`,
      });
    }

    if (action === 'sembako_delete') {
      const idTransaksi = Number(body.id_transaksi_sembako);
      await pool.execute('DELETE FROM Unit_Usaha_Sembako WHERE id_transaksi_sembako = ?', [idTransaksi]);
      return res.status(200).json({ ok: true, message: `Transaksi sembako #${idTransaksi} berhasil dibatalkan.` });
    }

    return res.status(404).json({ ok: false, message: `Action API tidak dikenal: ${action}` });
  } catch (err) {
    return res.status(500).json({ ok: false, message: mapDbError(err) });
  }
};
