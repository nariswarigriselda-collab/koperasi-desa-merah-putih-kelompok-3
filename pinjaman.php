<?php
require_once __DIR__ . '/koneksi.php';

/** Estimasi plafon = PLAFON_KALI x saldo simpanan pokok + wajib (transaksi Valid). */
const PLAFON_KALI = 3;

/** Bunga dihitung flat per bulan: (pokok + pokok x bunga% x tenor) / tenor. */
function estimasi_angsuran(float $pokok, float $bungaPersen, int $tenor): float
{
    if ($tenor < 1) {
        return 0.0;
    }
    return ($pokok + ($pokok * $bungaPersen / 100 * $tenor)) / $tenor;
}

function saldo_pokok_wajib(int $idAnggota): float
{
    return (float) db_nilai(
        "SELECT COALESCE(SUM(t.nominal_simpan), 0)
         FROM Transaksi_Simpanan t
         INNER JOIN Jenis_Simpanan j ON t.id_jenis_simpanan = j.id_jenis_simpanan
         WHERE t.id_anggota = ? AND j.nama_jenis IN ('Pokok', 'Wajib') AND t.status_transaksi = 'Valid'",
        'i',
        [$idAnggota]
    );
}

$galatAjukan   = [];
$galatAngsuran = [];
$old           = [];

/* ==========================================================================
   PROSES FORM (POST)
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    try {
        /* ---------- Pengajuan pinjaman baru ---------- */
        if ($aksi === 'ajukan') {
            $old        = $_POST;
            $idAnggota  = (int) ($_POST['id_anggota'] ?? 0);
            $idPengurus = (int) ($_POST['id_pengurus'] ?? 0);
            $tglPinjam  = trim((string) ($_POST['tgl_pinjam'] ?? ''));
            $jumlah     = $_POST['jumlah_pinjaman'] ?? '';
            $bunga      = $_POST['bunga_persen'] ?? '';
            $tenor      = (string) ($_POST['tenor_bulan'] ?? '');

            $anggota = $idAnggota > 0
                ? db_satu("SELECT id_anggota, nama_anggota FROM Anggota_Desa WHERE id_anggota = ? AND status_aktif = 'Aktif'", 'i', [$idAnggota])
                : null;
            if (!$anggota) {
                $galatAjukan[] = 'Pilih anggota yang berstatus Aktif.';
            }
            if ($idPengurus < 1 || !db_satu("SELECT id_pengurus FROM Pengurus WHERE id_pengurus = ?", 'i', [$idPengurus])) {
                $galatAjukan[] = 'Pilih pengurus yang memvalidasi pengajuan.';
            }
            if (!tanggal_valid($tglPinjam)) {
                $galatAjukan[] = 'Tanggal pinjam tidak valid.';
            } elseif (!tanggal_dua_hari($tglPinjam)) {
                $galatAjukan[] = 'Tanggal pinjam hanya boleh hari ini atau kemarin.';
            }
            if (!is_numeric($jumlah) || (float) $jumlah <= 0 || (float) $jumlah > 9999999999.99) {
                $galatAjukan[] = 'Jumlah pinjaman harus lebih dari 0 dan tidak melebihi Rp 9.999.999.999.';
            }
            if (!is_numeric($bunga) || (float) $bunga < 0 || (float) $bunga > 100) {
                $galatAjukan[] = 'Bunga harus berada di antara 0 dan 100 persen.';
            }
            if (!ctype_digit($tenor) || (int) $tenor < 1 || (int) $tenor > 120) {
                $galatAjukan[] = 'Tenor harus berupa bilangan bulat 1 sampai 120 bulan.';
            }

            if (!$galatAjukan) {
                $jumlah = (float) $jumlah;
                $bunga  = (float) $bunga;
                $tenor  = (int) $tenor;

                // ATURAN BISNIS: anggota dengan pinjaman Aktif tidak boleh mengajukan lagi.
                $berjalan = db_satu(
                    "SELECT id_pinjaman, jumlah_pinjaman
                     FROM Pengajuan_Pinjaman
                     WHERE id_anggota = ? AND status_pinjaman = 'Aktif'
                     LIMIT 1",
                    'i',
                    [$idAnggota]
                );

                if ($berjalan) {
                    $catatan = 'Ditolak otomatis: anggota masih memiliki pinjaman Aktif (ID #' . $berjalan['id_pinjaman'] . ').';
                    db_eksekusi(
                        "INSERT INTO Pengajuan_Pinjaman
                            (id_anggota, id_pengurus, tgl_pinjam, jumlah_pinjaman, bunga_persen, tenor_bulan, status_pinjaman, catatan_validasi)
                         VALUES (?, ?, ?, ?, ?, ?, 'Ditolak', ?)",
                        'iisddis',
                        [$idAnggota, $idPengurus, $tglPinjam, $jumlah, $bunga, $tenor, $catatan]
                    );
                    flash_set(
                        'warning',
                        'Pengajuan ditolak. ' . $anggota['nama_anggota'] . ' masih memiliki pinjaman berstatus Aktif (ID #'
                        . $berjalan['id_pinjaman'] . ', ' . rp($berjalan['jumlah_pinjaman']) . '). Lunasi pinjaman tersebut terlebih dahulu.'
                    );
                    redirect('pinjaman.php');
                }

                $saldo    = saldo_pokok_wajib($idAnggota);
                $plafon   = $saldo * PLAFON_KALI;
                $melebihi = $jumlah > $plafon;
                $catatan  = $melebihi
                    ? 'Melebihi estimasi plafon ' . rp($plafon) . ' (saldo pokok + wajib ' . rp($saldo) . ').'
                    : null;

                db_eksekusi(
                    "INSERT INTO Pengajuan_Pinjaman
                        (id_anggota, id_pengurus, tgl_pinjam, jumlah_pinjaman, bunga_persen, tenor_bulan, status_pinjaman, catatan_validasi)
                     VALUES (?, ?, ?, ?, ?, ?, 'Aktif', ?)",
                    'iisddis',
                    [$idAnggota, $idPengurus, $tglPinjam, $jumlah, $bunga, $tenor, $catatan]
                );

                $angsuran = estimasi_angsuran($jumlah, $bunga, $tenor);
                $pesan = 'Pinjaman ' . rp($jumlah) . ' untuk ' . $anggota['nama_anggota'] . ' disetujui dengan estimasi angsuran '
                    . rp($angsuran) . ' per bulan selama ' . $tenor . ' bulan.';
                if ($melebihi) {
                    flash_set('warning', $pesan . ' Perhatian: jumlah ini melebihi estimasi plafon ' . rp($plafon) . '.');
                } else {
                    flash_set('success', $pesan);
                }
                redirect('pinjaman.php');
            }
        }

        /* ---------- Pembayaran angsuran ---------- */
        elseif ($aksi === 'angsuran') {
            $old        = $_POST;
            $idPinjaman = (int) ($_POST['id_pinjaman'] ?? 0);
            $idPengurus = (int) ($_POST['id_pengurus_bayar'] ?? 0);
            $tglBayar   = trim((string) ($_POST['tgl_bayar'] ?? ''));
            $nominal    = $_POST['nominal_bayar'] ?? '';

            $pinjaman = $idPinjaman > 0
                ? db_satu(
                    "SELECT p.id_pinjaman, p.tenor_bulan, a.nama_anggota
                     FROM Pengajuan_Pinjaman p
                     INNER JOIN Anggota_Desa a ON p.id_anggota = a.id_anggota
                     WHERE p.id_pinjaman = ? AND p.status_pinjaman = 'Aktif'",
                    'i',
                    [$idPinjaman]
                )
                : null;
            if (!$pinjaman) {
                $galatAngsuran[] = 'Pilih pinjaman yang berstatus Aktif.';
            }
            if ($idPengurus < 1 || !db_satu("SELECT id_pengurus FROM Pengurus WHERE id_pengurus = ?", 'i', [$idPengurus])) {
                $galatAngsuran[] = 'Pilih pengurus penerima pembayaran.';
            }
            if (!tanggal_valid($tglBayar)) {
                $galatAngsuran[] = 'Tanggal bayar tidak valid.';
            } elseif (!tanggal_dua_hari($tglBayar)) {
                $galatAngsuran[] = 'Tanggal bayar hanya boleh hari ini atau kemarin.';
            }
            if (!is_numeric($nominal) || (float) $nominal <= 0 || (float) $nominal > 9999999999.99) {
                $galatAngsuran[] = 'Nominal bayar harus lebih dari 0.';
            }

            $angsuranKe = 0;
            if ($pinjaman) {
                // angsuran_ke dihitung ulang di server: COUNT + 1
                $sudahBayar = (int) db_nilai("SELECT COUNT(*) FROM Angsuran WHERE id_pinjaman = ?", 'i', [$idPinjaman]);
                $angsuranKe = $sudahBayar + 1;
                if ($angsuranKe > (int) $pinjaman['tenor_bulan']) {
                    $galatAngsuran[] = 'Seluruh ' . (int) $pinjaman['tenor_bulan'] . ' angsuran pinjaman ini sudah tercatat. Klik tombol Lunaskan pada daftar pinjaman.';
                }
            }

            if (!$galatAngsuran) {
                $nominal = (float) $nominal;
                db_eksekusi(
                    "INSERT INTO Angsuran (id_pinjaman, id_pengurus, angsuran_ke, tgl_bayar, nominal_bayar)
                     VALUES (?, ?, ?, ?, ?)",
                    'iiisd',
                    [$idPinjaman, $idPengurus, $angsuranKe, $tglBayar, $nominal]
                );
                $pesan = 'Angsuran ke-' . $angsuranKe . ' dari ' . (int) $pinjaman['tenor_bulan'] . ' milik '
                    . $pinjaman['nama_anggota'] . ' sebesar ' . rp($nominal) . ' berhasil dicatat.';
                if ($angsuranKe === (int) $pinjaman['tenor_bulan']) {
                    $pesan .= ' Seluruh angsuran sudah tercatat, klik Lunaskan pada daftar pinjaman untuk menutup pinjaman.';
                }
                flash_set('success', $pesan);
                redirect('pinjaman.php');
            }
        }

        /* ---------- Lunaskan pinjaman ---------- */
        elseif ($aksi === 'lunaskan') {
            $idPinjaman = (int) ($_POST['id_pinjaman'] ?? 0);
            $diubah = $idPinjaman > 0
                ? db_eksekusi(
                    "UPDATE Pengajuan_Pinjaman SET status_pinjaman = 'Lunas' WHERE id_pinjaman = ? AND status_pinjaman = 'Aktif'",
                    'i',
                    [$idPinjaman]
                )
                : 0;
            if ($diubah > 0) {
                flash_set('success', 'Pinjaman #' . $idPinjaman . ' berhasil dilunaskan.');
            } else {
                flash_set('warning', 'Pinjaman tidak ditemukan atau sudah tidak berstatus Aktif.');
            }
            redirect('pinjaman.php');
        }
    } catch (mysqli_sql_exception $ex) {
        $pesanDb = 'Operasi gagal diproses: ' . $ex->getMessage();
        if ($aksi === 'angsuran') {
            $galatAngsuran[] = $pesanDb;
        } elseif ($aksi === 'ajukan') {
            $galatAjukan[] = $pesanDb;
        } else {
            flash_set('danger', $pesanDb);
            redirect('pinjaman.php');
        }
    }
}

/* ==========================================================================
   DATA TAMPILAN
   ========================================================================== */
$daftarPengurus = db_semua("SELECT id_pengurus, nama_pengurus, jabatan FROM Pengurus ORDER BY nama_pengurus");

$anggotaAktif = db_semua(
    "SELECT a.id_anggota, a.nama_anggota, a.dusun, a.rw,
            COALESCE((SELECT SUM(t.nominal_simpan)
                      FROM Transaksi_Simpanan t
                      INNER JOIN Jenis_Simpanan j ON t.id_jenis_simpanan = j.id_jenis_simpanan
                      WHERE t.id_anggota = a.id_anggota
                        AND j.nama_jenis IN ('Pokok', 'Wajib')
                        AND t.status_transaksi = 'Valid'), 0) AS saldo_pw,
            (SELECT COUNT(*) FROM Pengajuan_Pinjaman p
             WHERE p.id_anggota = a.id_anggota AND p.status_pinjaman = 'Aktif') AS pinjaman_aktif
     FROM Anggota_Desa a
     WHERE a.status_aktif = 'Aktif'
     ORDER BY a.nama_anggota"
);

$pinjamanBerjalan = db_semua(
    "SELECT p.id_pinjaman, a.nama_anggota, p.jumlah_pinjaman, p.bunga_persen, p.tenor_bulan,
            (SELECT COUNT(*) FROM Angsuran s WHERE s.id_pinjaman = p.id_pinjaman) AS terbayar
     FROM Pengajuan_Pinjaman p
     INNER JOIN Anggota_Desa a ON p.id_anggota = a.id_anggota
     WHERE p.status_pinjaman = 'Aktif'
     ORDER BY p.id_pinjaman DESC"
);

$daftarPinjaman = db_semua(
    "SELECT p.id_pinjaman, a.nama_anggota, pg.nama_pengurus, p.tgl_pinjam, p.jumlah_pinjaman,
            p.bunga_persen, p.tenor_bulan, p.status_pinjaman, p.catatan_validasi,
            (SELECT COUNT(*) FROM Angsuran s WHERE s.id_pinjaman = p.id_pinjaman) AS terbayar
     FROM Pengajuan_Pinjaman p
     INNER JOIN Anggota_Desa a ON p.id_anggota = a.id_anggota
     INNER JOIN Pengurus pg    ON p.id_pengurus = pg.id_pengurus
     ORDER BY p.id_pinjaman DESC"
);

$riwayatAngsuran = db_semua(
    "SELECT s.id_angsuran, s.angsuran_ke, s.tgl_bayar, s.nominal_bayar,
            p.id_pinjaman, p.tenor_bulan,
            a.nama_anggota, pg.nama_pengurus
     FROM Angsuran s
     INNER JOIN Pengajuan_Pinjaman p ON s.id_pinjaman = p.id_pinjaman
     INNER JOIN Anggota_Desa a       ON p.id_anggota = a.id_anggota
     INNER JOIN Pengurus pg          ON s.id_pengurus = pg.id_pengurus
     ORDER BY s.tgl_bayar DESC, s.id_angsuran DESC"
);

// Data untuk JavaScript (info saldo, plafon, dan nomor angsuran berikutnya)
$petaAnggota = [];
foreach ($anggotaAktif as $a) {
    $petaAnggota[$a['id_anggota']] = [
        'saldo'         => (float) $a['saldo_pw'],
        'pinjamanAktif' => (int) $a['pinjaman_aktif'],
    ];
}
$petaPinjaman = [];
foreach ($pinjamanBerjalan as $p) {
    $petaPinjaman[$p['id_pinjaman']] = [
        'tenor'    => (int) $p['tenor_bulan'],
        'terbayar' => (int) $p['terbayar'],
        'angsuran' => estimasi_angsuran((float) $p['jumlah_pinjaman'], (float) $p['bunga_persen'], (int) $p['tenor_bulan']),
    ];
}

render_head('Pinjaman', 'pinjaman');
page_header('bi-cash-coin', 'Pinjaman dan Angsuran', 'Ajukan pinjaman baru, catat pembayaran angsuran, dan lunaskan pinjaman anggota.');
?>

<div class="row g-4 mb-4">
    <!-- Form pengajuan -->
    <div class="col-xl-6">
        <div class="panel h-100">
            <div class="panel-head">
                <h2 class="panel-title"><i class="bi bi-file-earmark-plus text-crimson me-2"></i>Pengajuan pinjaman baru</h2>
            </div>
            <div class="panel-body">
                <?php if ($galatAjukan) { echo alert_html('danger', $galatAjukan); } ?>
                <form method="post" autocomplete="off">
                    <input type="hidden" name="aksi" value="ajukan">

                    <div class="mb-3">
                        <label for="id_anggota" class="form-label">Anggota (aktif)</label>
                        <select class="form-select" id="id_anggota" name="id_anggota" required>
                            <option value="" disabled <?= empty($old['id_anggota']) ? 'selected' : '' ?>>Pilih anggota</option>
                            <?php foreach ($anggotaAktif as $a): ?>
                                <option value="<?= (int) $a['id_anggota'] ?>" <?= terpilih($old, 'id_anggota', $a['id_anggota']) ?>>
                                    <?= e($a['nama_anggota']) ?> (<?= e($a['dusun']) ?>, RW <?= e($a['rw']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="info-box mb-3" id="infoAnggota" aria-live="polite">
                        Pilih anggota untuk melihat saldo simpanan pokok dan wajib.
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-sm-6">
                            <label for="jumlah_pinjaman" class="form-label">Jumlah pinjaman (Rp)</label>
                            <input type="number" class="form-control" id="jumlah_pinjaman" name="jumlah_pinjaman" min="1" step="1" value="<?= nilai_lama($old, 'jumlah_pinjaman') ?>" required>
                        </div>
                        <div class="col-sm-6">
                            <label for="tgl_pinjam" class="form-label">Tanggal pinjam</label>
                            <input type="date" class="form-control" id="tgl_pinjam" name="tgl_pinjam" <?= attr_batas_tanggal() ?> value="<?= nilai_lama($old, 'tgl_pinjam', tanggal_hari_ini()) ?>" required>
                            <div class="form-text">Hanya hari ini atau kemarin.</div>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-sm-6">
                            <label for="bunga_persen" class="form-label">Bunga flat per bulan (%)</label>
                            <input type="number" class="form-control" id="bunga_persen" name="bunga_persen" min="0" max="100" step="0.01" value="<?= nilai_lama($old, 'bunga_persen', '1.50') ?>" required>
                        </div>
                        <div class="col-sm-6">
                            <label for="tenor_bulan" class="form-label">Tenor (bulan)</label>
                            <input type="number" class="form-control" id="tenor_bulan" name="tenor_bulan" min="1" max="120" step="1" value="<?= nilai_lama($old, 'tenor_bulan', '12') ?>" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="id_pengurus" class="form-label">Pengurus validator</label>
                        <select class="form-select" id="id_pengurus" name="id_pengurus" required>
                            <option value="" disabled <?= empty($old['id_pengurus']) ? 'selected' : '' ?>>Pilih pengurus</option>
                            <?php foreach ($daftarPengurus as $p): ?>
                                <option value="<?= (int) $p['id_pengurus'] ?>" <?= terpilih($old, 'id_pengurus', $p['id_pengurus']) ?>>
                                    <?= e($p['nama_pengurus']) ?> (<?= e($p['jabatan']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="info-box mb-4" id="infoEstimasi" aria-live="polite">
                        Isi jumlah, bunga, dan tenor untuk melihat estimasi angsuran.
                    </div>

                    <button type="submit" class="btn btn-crimson w-100"><i class="bi bi-send-check me-2"></i>Ajukan pinjaman</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Form angsuran -->
    <div class="col-xl-6">
        <div class="panel h-100">
            <div class="panel-head">
                <h2 class="panel-title"><i class="bi bi-wallet2 text-crimson me-2"></i>Pembayaran angsuran</h2>
            </div>
            <div class="panel-body">
                <?php if ($galatAngsuran) { echo alert_html('danger', $galatAngsuran); } ?>
                <?php if (!$pinjamanBerjalan): ?>
                    <?= alert_html('info', 'Tidak ada pinjaman berstatus Aktif yang perlu dibayar saat ini.') ?>
                <?php endif; ?>
                <form method="post" autocomplete="off">
                    <input type="hidden" name="aksi" value="angsuran">

                    <div class="mb-3">
                        <label for="id_pinjaman" class="form-label">Pinjaman aktif</label>
                        <select class="form-select" id="id_pinjaman" name="id_pinjaman" required <?= $pinjamanBerjalan ? '' : 'disabled' ?>>
                            <option value="" disabled <?= empty($old['id_pinjaman']) ? 'selected' : '' ?>>Pilih pinjaman</option>
                            <?php foreach ($pinjamanBerjalan as $p): ?>
                                <option value="<?= (int) $p['id_pinjaman'] ?>" <?= terpilih($old, 'id_pinjaman', $p['id_pinjaman']) ?>>
                                    #<?= (int) $p['id_pinjaman'] ?> - <?= e($p['nama_anggota']) ?> (<?= e(rp($p['jumlah_pinjaman'])) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-sm-6">
                            <label for="angsuran_ke" class="form-label">Angsuran ke</label>
                            <input type="text" class="form-control" id="angsuran_ke" value="-" readonly aria-describedby="bantuAngsuran">
                            <div class="form-text" id="bantuAngsuran">Dihitung otomatis dari jumlah angsuran sebelumnya.</div>
                        </div>
                        <div class="col-sm-6">
                            <label for="tgl_bayar" class="form-label">Tanggal bayar</label>
                            <input type="date" class="form-control" id="tgl_bayar" name="tgl_bayar" <?= attr_batas_tanggal() ?> value="<?= nilai_lama($old, 'tgl_bayar', tanggal_hari_ini()) ?>" required>
                            <div class="form-text">Hanya hari ini atau kemarin.</div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="nominal_bayar" class="form-label">Nominal bayar (Rp)</label>
                        <input type="number" class="form-control" id="nominal_bayar" name="nominal_bayar" min="1" step="1" value="<?= nilai_lama($old, 'nominal_bayar') ?>" required>
                    </div>

                    <div class="mb-3">
                        <label for="id_pengurus_bayar" class="form-label">Pengurus penerima</label>
                        <select class="form-select" id="id_pengurus_bayar" name="id_pengurus_bayar" required>
                            <option value="" disabled <?= empty($old['id_pengurus_bayar']) ? 'selected' : '' ?>>Pilih pengurus</option>
                            <?php foreach ($daftarPengurus as $p): ?>
                                <option value="<?= (int) $p['id_pengurus'] ?>" <?= terpilih($old, 'id_pengurus_bayar', $p['id_pengurus']) ?>>
                                    <?= e($p['nama_pengurus']) ?> (<?= e($p['jabatan']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="info-box mb-4" id="infoAngsuran" aria-live="polite">
                        Pilih pinjaman untuk melihat sisa angsuran dan estimasi nominal per bulan.
                    </div>

                    <button type="submit" class="btn btn-slate w-100" <?= $pinjamanBerjalan ? '' : 'disabled' ?>><i class="bi bi-check2-square me-2"></i>Simpan angsuran</button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Daftar pinjaman -->
<section class="panel mb-4">
    <div class="panel-head">
        <div>
            <h2 class="panel-title">Daftar pinjaman</h2>
            <p class="panel-sub"><?= count($daftarPinjaman) ?> pengajuan tercatat, <?= count($pinjamanBerjalan) ?> di antaranya masih berjalan.</p>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-clean align-middle">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Anggota</th>
                    <th>Tanggal</th>
                    <th class="text-end">Jumlah</th>
                    <th class="text-end">Bunga</th>
                    <th class="text-end">Tenor</th>
                    <th class="text-end">Angsuran/bulan</th>
                    <th class="text-end">Terbayar</th>
                    <th>Status</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$daftarPinjaman): ?>
                    <?= baris_kosong(10, 'Belum ada pengajuan pinjaman.', 'bi-cash-coin') ?>
                <?php else: foreach ($daftarPinjaman as $p): ?>
                    <tr>
                        <td>#<?= (int) $p['id_pinjaman'] ?></td>
                        <td>
                            <span class="fw-semibold"><?= e($p['nama_anggota']) ?></span>
                            <span class="cell-sub">Validator: <?= e($p['nama_pengurus']) ?></span>
                            <?php if (!empty($p['catatan_validasi'])): ?>
                                <span class="cell-sub text-crimson"><i class="bi bi-info-circle"></i> <?= e($p['catatan_validasi']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="text-nowrap"><?= tgl_indo($p['tgl_pinjam']) ?></td>
                        <td class="num fw-semibold"><?= e(rp($p['jumlah_pinjaman'])) ?></td>
                        <td class="num"><?= e(number_format((float) $p['bunga_persen'], 2, ',', '.')) ?>%</td>
                        <td class="num"><?= (int) $p['tenor_bulan'] ?> bln</td>
                        <td class="num"><?= e(rp(estimasi_angsuran((float) $p['jumlah_pinjaman'], (float) $p['bunga_persen'], (int) $p['tenor_bulan']))) ?></td>
                        <td class="num"><?= (int) $p['terbayar'] ?> / <?= (int) $p['tenor_bulan'] ?></td>
                        <td><?= badge_pinjaman($p['status_pinjaman']) ?></td>
                        <td class="text-end">
                            <?php if ($p['status_pinjaman'] === 'Aktif'): ?>
                                <form method="post" class="d-inline" onsubmit="return confirm('Lunaskan pinjaman #<?= (int) $p['id_pinjaman'] ?> atas nama <?= e(addslashes($p['nama_anggota'])) ?>?');">
                                    <input type="hidden" name="aksi" value="lunaskan">
                                    <input type="hidden" name="id_pinjaman" value="<?= (int) $p['id_pinjaman'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-success"><i class="bi bi-check2-all"></i> Lunaskan</button>
                                </form>
                            <?php else: ?>
                                <span class="text-secondary">-</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</section>

<!-- Riwayat angsuran -->
<section class="panel">
    <div class="panel-head">
        <div>
            <h2 class="panel-title">Riwayat angsuran</h2>
            <p class="panel-sub"><?= count($riwayatAngsuran) ?> pembayaran tercatat.</p>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-clean align-middle">
            <thead>
                <tr>
                    <th>No</th>
                    <th>Tanggal bayar</th>
                    <th>Pinjaman</th>
                    <th>Anggota</th>
                    <th class="text-end">Angsuran ke</th>
                    <th class="text-end">Nominal</th>
                    <th>Diterima oleh</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$riwayatAngsuran): ?>
                    <?= baris_kosong(7, 'Belum ada angsuran yang dibayarkan.', 'bi-wallet2') ?>
                <?php else: foreach ($riwayatAngsuran as $i => $s): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td class="text-nowrap"><?= tgl_indo($s['tgl_bayar']) ?></td>
                        <td>#<?= (int) $s['id_pinjaman'] ?></td>
                        <td class="fw-semibold"><?= e($s['nama_anggota']) ?></td>
                        <td class="num"><?= (int) $s['angsuran_ke'] ?> dari <?= (int) $s['tenor_bulan'] ?></td>
                        <td class="num fw-semibold"><?= e(rp($s['nominal_bayar'])) ?></td>
                        <td><?= e($s['nama_pengurus']) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php
$flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$skrip  = "<script>\n";
$skrip .= 'const dataAnggota = ' . json_encode($petaAnggota, $flags) . ";\n";
$skrip .= 'const dataPinjaman = ' . json_encode($petaPinjaman, $flags) . ";\n";
$skrip .= 'const PLAFON_KALI = ' . PLAFON_KALI . ";\n";
$skrip .= "</script>\n";
$skrip .= <<<'JS'
<script>
(function () {
    var fmt = new Intl.NumberFormat('id-ID');
    function rp(n) { return 'Rp ' + fmt.format(Math.round(n)); }
    function hitungAngsuran(pokok, bunga, tenor) {
        if (!tenor || tenor < 1) { return 0; }
        return (pokok + (pokok * bunga / 100 * tenor)) / tenor;
    }

    /* ----- Form pengajuan ----- */
    var selAnggota = document.getElementById('id_anggota');
    var infoAnggota = document.getElementById('infoAnggota');
    var infoEstimasi = document.getElementById('infoEstimasi');
    var inpJumlah = document.getElementById('jumlah_pinjaman');
    var inpBunga = document.getElementById('bunga_persen');
    var inpTenor = document.getElementById('tenor_bulan');

    function perbaruiAnggota() {
        var d = dataAnggota[selAnggota.value];
        if (!d) {
            infoAnggota.textContent = 'Pilih anggota untuk melihat saldo simpanan pokok dan wajib.';
            return;
        }
        var html = '<div class="info-row"><span>Saldo simpanan pokok + wajib</span><span>' + rp(d.saldo) + '</span></div>'
                 + '<div class="info-row"><span>Estimasi plafon (' + PLAFON_KALI + 'x saldo)</span><span>' + rp(d.saldo * PLAFON_KALI) + '</span></div>';
        if (d.pinjamanAktif > 0) {
            html += '<div class="mt-2 text-danger fw-semibold"><i class="bi bi-exclamation-triangle me-1"></i>Anggota ini masih memiliki pinjaman Aktif, pengajuan baru akan ditolak.</div>';
        } else {
            html += '<div class="mt-2 text-success fw-semibold"><i class="bi bi-check-circle me-1"></i>Tidak ada pinjaman Aktif, anggota boleh mengajukan.</div>';
        }
        infoAnggota.innerHTML = html;
    }

    function perbaruiEstimasi() {
        var pokok = parseFloat(inpJumlah.value) || 0;
        var bunga = parseFloat(inpBunga.value) || 0;
        var tenor = parseInt(inpTenor.value, 10) || 0;
        if (pokok <= 0 || tenor < 1) {
            infoEstimasi.textContent = 'Isi jumlah, bunga, dan tenor untuk melihat estimasi angsuran.';
            return;
        }
        var angsuran = hitungAngsuran(pokok, bunga, tenor);
        var html = '<div class="info-row"><span>Estimasi angsuran per bulan</span><span>' + rp(angsuran) + '</span></div>'
                 + '<div class="info-row"><span>Total yang dibayar</span><span>' + rp(angsuran * tenor) + '</span></div>';
        var d = dataAnggota[selAnggota.value];
        if (d && pokok > d.saldo * PLAFON_KALI) {
            html += '<div class="mt-2 text-warning-emphasis fw-semibold"><i class="bi bi-exclamation-triangle me-1"></i>Jumlah melebihi estimasi plafon anggota ini.</div>';
        }
        infoEstimasi.innerHTML = html;
    }

    selAnggota.addEventListener('change', function () { perbaruiAnggota(); perbaruiEstimasi(); });
    [inpJumlah, inpBunga, inpTenor].forEach(function (el) { el.addEventListener('input', perbaruiEstimasi); });
    perbaruiAnggota();
    perbaruiEstimasi();

    /* ----- Form angsuran ----- */
    var selPinjaman = document.getElementById('id_pinjaman');
    var inpKe = document.getElementById('angsuran_ke');
    var inpBayar = document.getElementById('nominal_bayar');
    var infoAngsuran = document.getElementById('infoAngsuran');

    function perbaruiAngsuran(isiOtomatis) {
        var d = dataPinjaman[selPinjaman.value];
        if (!d) {
            inpKe.value = '-';
            return;
        }
        var ke = d.terbayar + 1;
        var sisa = d.tenor - d.terbayar;
        if (ke > d.tenor) {
            inpKe.value = 'Tenor terpenuhi';
            infoAngsuran.innerHTML = '<div class="text-danger fw-semibold">Seluruh angsuran sudah tercatat. Klik Lunaskan pada daftar pinjaman.</div>';
            return;
        }
        inpKe.value = ke + ' dari ' + d.tenor;
        infoAngsuran.innerHTML = '<div class="info-row"><span>Sisa angsuran</span><span>' + sisa + ' kali</span></div>'
                               + '<div class="info-row"><span>Estimasi nominal per bulan</span><span>' + rp(d.angsuran) + '</span></div>';
        if (isiOtomatis) {
            inpBayar.value = Math.round(d.angsuran);
        }
    }

    if (selPinjaman) {
        selPinjaman.addEventListener('change', function () { perbaruiAngsuran(true); });
        perbaruiAngsuran(false);
    }
})();
</script>
JS;
render_foot($skrip);
