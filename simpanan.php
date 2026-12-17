<?php
require_once __DIR__ . '/koneksi.php';

/** Jenis Pokok/Wajib dengan nominal wajib setor > 0 dikunci ke nominal dari database. */
function jenis_terkunci(array $jenis): bool
{
    return in_array($jenis['nama_jenis'], ['Pokok', 'Wajib'], true)
        && (float) $jenis['nominal_wajib_setor'] > 0;
}

/**
 * Validasi bersama untuk form Tambah dan Edit setoran.
 * $lama berisi data transaksi sebelum diedit (null saat tambah).
 * Mengembalikan [data|null, daftarGalat].
 */
function validasi_setoran(array $in, ?array $lama = null): array
{
    $galat      = [];
    $idJenis    = (int) ($in['id_jenis_simpanan'] ?? 0);
    $idPengurus = (int) ($in['id_pengurus'] ?? 0);
    $tgl        = trim((string) ($in['tgl_simpan'] ?? ''));
    $nominal    = $in['nominal_simpan'] ?? '';

    $jenis = $idJenis > 0
        ? db_satu("SELECT id_jenis_simpanan, nama_jenis, nominal_wajib_setor FROM Jenis_Simpanan WHERE id_jenis_simpanan = ?", 'i', [$idJenis])
        : null;
    if (!$jenis) {
        $galat[] = 'Pilih jenis simpanan.';
    }

    if ($idPengurus < 1 || !db_satu("SELECT id_pengurus FROM Pengurus WHERE id_pengurus = ?", 'i', [$idPengurus])) {
        $galat[] = 'Pilih pengurus pencatat.';
    }

    if (!tanggal_valid($tgl)) {
        $galat[] = 'Tanggal setoran tidak valid.';
    } else {
        $tidakBerubah = $lama !== null && ($lama['tgl_simpan'] ?? '') === $tgl;
        if (!$tidakBerubah && !tanggal_dua_hari($tgl)) {
            $galat[] = 'Tanggal setoran hanya boleh hari ini atau kemarin.';
        }
    }

    if ($jenis && jenis_terkunci($jenis)) {
        // Nominal Pokok/Wajib selalu mengikuti nominal wajib setor di database.
        $nominal = (float) $jenis['nominal_wajib_setor'];
    } elseif (!is_numeric($nominal) || (float) $nominal <= 0 || (float) $nominal > 9999999999.99) {
        $galat[] = 'Nominal setoran harus lebih dari 0 dan tidak melebihi Rp 9.999.999.999.';
    }

    if ($galat) {
        return [null, $galat];
    }

    return [[
        'id_jenis'    => $idJenis,
        'id_pengurus' => $idPengurus,
        'tgl'         => $tgl,
        'nominal'     => (float) $nominal,
        'jenis'       => $jenis,
    ], []];
}

/** Opsi dropdown jenis simpanan lengkap dengan data atribut untuk JavaScript. */
function opsi_jenis(array $daftarJenis, array $old): string
{
    $html = '<option value="" disabled' . (empty($old['id_jenis_simpanan']) ? ' selected' : '') . '>Pilih jenis simpanan</option>';
    foreach ($daftarJenis as $j) {
        $html .= '<option value="' . (int) $j['id_jenis_simpanan'] . '"'
            . ' data-jenis="' . e($j['nama_jenis']) . '"'
            . ' data-nominal="' . e((float) $j['nominal_wajib_setor']) . '"'
            . ' data-ket="' . e($j['keterangan']) . '" '
            . terpilih($old, 'id_jenis_simpanan', $j['id_jenis_simpanan']) . '>'
            . e($j['nama_jenis']) . ' (wajib setor ' . e(rp($j['nominal_wajib_setor'])) . ')</option>';
    }
    return $html;
}

function opsi_pengurus(array $daftarPengurus, array $old, string $kunci): string
{
    $html = '<option value="" disabled' . (empty($old[$kunci]) ? ' selected' : '') . '>Pilih pengurus</option>';
    foreach ($daftarPengurus as $p) {
        $html .= '<option value="' . (int) $p['id_pengurus'] . '" ' . terpilih($old, $kunci, $p['id_pengurus']) . '>'
            . e($p['nama_pengurus']) . ' (' . e($p['jabatan']) . ')</option>';
    }
    return $html;
}

$galat     = [];
$old       = [];
$galatEdit = [];
$oldEdit   = [];

/* ==========================================================================
   PROSES FORM (POST)
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    try {
        /* ---------- Tambah setoran ---------- */
        if ($aksi === 'setor') {
            $old       = $_POST;
            $idAnggota = (int) ($_POST['id_anggota'] ?? 0);

            // Hanya anggota berstatus Aktif yang boleh menyetor.
            $anggota = $idAnggota > 0
                ? db_satu("SELECT id_anggota, nama_anggota FROM Anggota_Desa WHERE id_anggota = ? AND status_aktif = 'Aktif'", 'i', [$idAnggota])
                : null;
            if (!$anggota) {
                $galat[] = 'Pilih anggota yang berstatus Aktif.';
            }

            [$data, $galatSetoran] = validasi_setoran($_POST);
            $galat = array_merge($galat, $galatSetoran);

            if (!$galat) {
                db_eksekusi(
                    "INSERT INTO Transaksi_Simpanan (id_anggota, id_jenis_simpanan, id_pengurus, tgl_simpan, nominal_simpan, status_transaksi)
                     VALUES (?, ?, ?, ?, ?, 'Valid')",
                    'iiisd',
                    [$idAnggota, $data['id_jenis'], $data['id_pengurus'], $data['tgl'], $data['nominal']]
                );
                flash_set('success', 'Setoran ' . $data['jenis']['nama_jenis'] . ' sebesar ' . rp($data['nominal']) . ' atas nama ' . $anggota['nama_anggota'] . ' berhasil dicatat.');
                redirect('simpanan.php');
            }
        }

        /* ---------- Edit setoran ---------- */
        elseif ($aksi === 'edit') {
            $oldEdit = $_POST;
            $idEdit  = (int) ($_POST['id_simpanan'] ?? 0);
            $lama    = $idEdit > 0
                ? db_satu("SELECT id_simpanan, tgl_simpan, status_transaksi FROM Transaksi_Simpanan WHERE id_simpanan = ?", 'i', [$idEdit])
                : null;

            if (!$lama) {
                flash_set('danger', 'Transaksi yang akan diedit tidak ditemukan.');
                redirect('simpanan.php');
            }
            if ($lama['status_transaksi'] !== 'Valid') {
                $galatEdit[] = 'Transaksi yang dibatalkan tidak dapat diedit. Aktifkan kembali terlebih dahulu.';
            }

            [$data, $galatSetoran] = validasi_setoran($_POST, $lama);
            $galatEdit = array_merge($galatEdit, $galatSetoran);

            if (!$galatEdit) {
                db_eksekusi(
                    "UPDATE Transaksi_Simpanan
                     SET id_jenis_simpanan = ?, id_pengurus = ?, tgl_simpan = ?, nominal_simpan = ?
                     WHERE id_simpanan = ?",
                    'iisdi',
                    [$data['id_jenis'], $data['id_pengurus'], $data['tgl'], $data['nominal'], $idEdit]
                );
                flash_set('success', 'Transaksi simpanan #' . $idEdit . ' berhasil diperbarui.');
                redirect('simpanan.php');
            }
        }

        /* ---------- Batalkan / aktifkan kembali (tanpa menghapus data) ---------- */
        elseif ($aksi === 'ubah_status') {
            $id         = (int) ($_POST['id_simpanan'] ?? 0);
            $statusBaru = (string) ($_POST['status_baru'] ?? '');

            if ($id > 0 && in_array($statusBaru, ['Valid', 'Dibatalkan'], true)) {
                $diubah = db_eksekusi(
                    "UPDATE Transaksi_Simpanan SET status_transaksi = ? WHERE id_simpanan = ? AND status_transaksi <> ?",
                    'sis',
                    [$statusBaru, $id, $statusBaru]
                );
                if ($diubah > 0) {
                    flash_set('success', $statusBaru === 'Dibatalkan'
                        ? 'Transaksi simpanan #' . $id . ' dibatalkan dan tidak lagi dihitung pada saldo dan laporan.'
                        : 'Transaksi simpanan #' . $id . ' diaktifkan kembali dan kembali dihitung pada laporan.');
                } else {
                    flash_set('warning', 'Status transaksi tidak berubah (tidak ditemukan atau sudah berstatus ' . $statusBaru . ').');
                }
            } else {
                flash_set('danger', 'Permintaan ubah status tidak valid.');
            }
            redirect('simpanan.php');
        }
    } catch (mysqli_sql_exception $ex) {
        $pesanDb = 'Operasi gagal diproses: ' . $ex->getMessage();
        if ($aksi === 'edit') {
            $galatEdit[] = $pesanDb;
        } else {
            $galat[] = $pesanDb;
        }
    }
}

/* ==========================================================================
   DATA TAMPILAN
   ========================================================================== */
$daftarAnggota  = db_semua("SELECT id_anggota, nama_anggota, dusun, rw FROM Anggota_Desa WHERE status_aktif = 'Aktif' ORDER BY nama_anggota");
$daftarJenis    = db_semua("SELECT id_jenis_simpanan, nama_jenis, nominal_wajib_setor, keterangan FROM Jenis_Simpanan ORDER BY FIELD(nama_jenis, 'Pokok', 'Wajib', 'Sukarela')");
$daftarPengurus = db_semua("SELECT id_pengurus, nama_pengurus, jabatan FROM Pengurus ORDER BY nama_pengurus");

// Riwayat: INNER JOIN 4 tabel
$riwayat = db_semua(
    "SELECT t.id_simpanan, t.id_jenis_simpanan, t.id_pengurus, t.tgl_simpan, t.nominal_simpan, t.status_transaksi,
            a.nama_anggota, a.dusun, a.rw,
            j.nama_jenis,
            p.nama_pengurus
     FROM Transaksi_Simpanan t
     INNER JOIN Anggota_Desa a   ON t.id_anggota = a.id_anggota
     INNER JOIN Jenis_Simpanan j ON t.id_jenis_simpanan = j.id_jenis_simpanan
     INNER JOIN Pengurus p       ON t.id_pengurus = p.id_pengurus
     ORDER BY t.tgl_simpan DESC, t.id_simpanan DESC"
);

$jmlValid = 0;
$jmlBatal = 0;
$totalValid = 0.0;
foreach ($riwayat as $r) {
    if ($r['status_transaksi'] === 'Valid') {
        $jmlValid++;
        $totalValid += (float) $r['nominal_simpan'];
    } else {
        $jmlBatal++;
    }
}

// Nama anggota untuk modal edit saat validasi gagal
$namaEdit = '';
if ($galatEdit && !empty($oldEdit['id_simpanan'])) {
    $namaEdit = (string) db_nilai(
        "SELECT a.nama_anggota FROM Transaksi_Simpanan t INNER JOIN Anggota_Desa a ON t.id_anggota = a.id_anggota WHERE t.id_simpanan = ?",
        'i',
        [(int) $oldEdit['id_simpanan']],
        ''
    );
}

render_head('Simpanan', 'simpanan');
page_header('bi-piggy-bank', 'Simpanan Anggota', 'Catat setoran simpanan pokok, wajib, dan sukarela oleh anggota aktif.');

if ($galat) {
    echo alert_html('danger', $galat);
}
if (!$daftarAnggota) {
    echo alert_html('warning', 'Belum ada anggota berstatus Aktif. Aktifkan atau daftarkan anggota di halaman Anggota terlebih dahulu.');
}
if (!$daftarJenis || !$daftarPengurus) {
    echo alert_html('warning', 'Data Jenis Simpanan atau Pengurus masih kosong. Isi kedua tabel tersebut agar setoran dapat dicatat.');
}
?>

<div class="row g-4">
    <!-- Form setoran -->
    <div class="col-xxl-4">
        <div class="panel">
            <div class="panel-head">
                <h2 class="panel-title"><i class="bi bi-plus-circle text-crimson me-2"></i>Input setoran</h2>
            </div>
            <div class="panel-body">
                <form method="post" autocomplete="off">
                    <input type="hidden" name="aksi" value="setor">

                    <div class="mb-3">
                        <label for="id_anggota" class="form-label">Anggota (aktif)</label>
                        <select class="form-select" id="id_anggota" name="id_anggota" required>
                            <option value="" disabled <?= empty($old['id_anggota']) ? 'selected' : '' ?>>Pilih anggota</option>
                            <?php foreach ($daftarAnggota as $a): ?>
                                <option value="<?= (int) $a['id_anggota'] ?>" <?= terpilih($old, 'id_anggota', $a['id_anggota']) ?>>
                                    <?= e($a['nama_anggota']) ?> (<?= e($a['dusun']) ?>, RW <?= e($a['rw']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="id_jenis_simpanan" class="form-label">Jenis simpanan</label>
                        <select class="form-select" id="id_jenis_simpanan" name="id_jenis_simpanan" required>
                            <?= opsi_jenis($daftarJenis, $old) ?>
                        </select>
                    </div>

                    <div class="info-box mb-3" id="infoJenis" aria-live="polite">
                        Pilih jenis simpanan untuk melihat nominal wajib setor.
                    </div>

                    <div class="mb-3">
                        <label for="nominal_simpan" class="form-label">Nominal setoran (Rp)</label>
                        <input type="number" class="form-control" id="nominal_simpan" name="nominal_simpan" min="1" step="1" placeholder="Terisi otomatis untuk Pokok dan Wajib" value="<?= nilai_lama($old, 'nominal_simpan') ?>" required>
                        <div class="form-text" id="bantuNominal">Pokok dan Wajib mengikuti nominal wajib setor. Sukarela bebas diisi.</div>
                    </div>

                    <div class="mb-3">
                        <label for="id_pengurus" class="form-label">Pengurus pencatat</label>
                        <select class="form-select" id="id_pengurus" name="id_pengurus" required>
                            <?= opsi_pengurus($daftarPengurus, $old, 'id_pengurus') ?>
                        </select>
                    </div>

                    <div class="mb-4">
                        <label for="tgl_simpan" class="form-label">Tanggal setor</label>
                        <input type="date" class="form-control" id="tgl_simpan" name="tgl_simpan" <?= attr_batas_tanggal() ?> value="<?= nilai_lama($old, 'tgl_simpan', tanggal_hari_ini()) ?>" required>
                        <div class="form-text">Hanya hari ini atau kemarin.</div>
                    </div>

                    <button type="submit" class="btn btn-crimson w-100"><i class="bi bi-save2 me-2"></i>Simpan setoran</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Riwayat -->
    <div class="col-xxl-8">
        <div class="panel">
            <div class="panel-head">
                <div>
                    <h2 class="panel-title">Riwayat setoran</h2>
                    <p class="panel-sub"><?= $jmlValid ?> transaksi valid dengan total <?= e(rp($totalValid)) ?><?= $jmlBatal > 0 ? ', ' . $jmlBatal . ' dibatalkan' : '' ?></p>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-clean align-middle">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Tanggal</th>
                            <th>Anggota</th>
                            <th>Jenis</th>
                            <th class="text-end">Nominal</th>
                            <th>Dicatat oleh</th>
                            <th>Status</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$riwayat): ?>
                            <?= baris_kosong(8, 'Belum ada setoran yang tercatat.', 'bi-piggy-bank') ?>
                        <?php else: foreach ($riwayat as $i => $r): ?>
                            <?php $valid = $r['status_transaksi'] === 'Valid'; ?>
                            <tr class="<?= $valid ? '' : 'row-batal' ?>">
                                <td><?= $i + 1 ?></td>
                                <td class="text-nowrap"><?= tgl_indo($r['tgl_simpan']) ?></td>
                                <td>
                                    <span class="fw-semibold"><?= e($r['nama_anggota']) ?></span>
                                    <span class="cell-sub">Dusun <?= e($r['dusun']) ?>, RW <?= e($r['rw']) ?></span>
                                </td>
                                <td><?= badge_jenis($r['nama_jenis']) ?></td>
                                <td class="num fw-semibold"><span class="nominal"><?= e(rp($r['nominal_simpan'])) ?></span></td>
                                <td><?= e($r['nama_pengurus']) ?></td>
                                <td><?= badge_status($r['status_transaksi']) ?></td>
                                <td class="text-end text-nowrap">
                                    <?php if ($valid): ?>
                                        <button type="button" class="btn btn-sm btn-outline-slate btn-edit"
                                                data-bs-toggle="modal" data-bs-target="#modalEdit"
                                                data-id="<?= (int) $r['id_simpanan'] ?>"
                                                data-anggota="<?= e($r['nama_anggota']) ?>"
                                                data-jenis="<?= (int) $r['id_jenis_simpanan'] ?>"
                                                data-tgl="<?= e($r['tgl_simpan']) ?>"
                                                data-nominal="<?= e((float) $r['nominal_simpan']) ?>"
                                                data-pengurus="<?= (int) $r['id_pengurus'] ?>">
                                            <i class="bi bi-pencil-square"></i> Edit
                                        </button>
                                    <?php endif; ?>
                                    <form method="post" class="d-inline" onsubmit="return confirm('<?= $valid ? 'Batalkan transaksi simpanan ini? Data tidak dihapus dan bisa diaktifkan kembali.' : 'Aktifkan kembali transaksi simpanan ini?' ?>');">
                                        <input type="hidden" name="aksi" value="ubah_status">
                                        <input type="hidden" name="id_simpanan" value="<?= (int) $r['id_simpanan'] ?>">
                                        <input type="hidden" name="status_baru" value="<?= $valid ? 'Dibatalkan' : 'Valid' ?>">
                                        <button type="submit" class="btn btn-sm <?= $valid ? 'btn-outline-danger' : 'btn-outline-success' ?>">
                                            <i class="bi <?= $valid ? 'bi-x-circle' : 'bi-arrow-counterclockwise' ?>"></i>
                                            <?= $valid ? 'Batalkan' : 'Aktifkan Kembali' ?>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Modal edit setoran -->
<div class="modal fade" id="modalEdit" tabindex="-1" aria-labelledby="judulModalEdit" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" class="modal-content" autocomplete="off">
            <div class="modal-header">
                <h2 class="modal-title fs-5 fw-bold" id="judulModalEdit">Edit setoran</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <?php if ($galatEdit): ?>
                    <div id="alertEdit"><?= alert_html('danger', $galatEdit) ?></div>
                <?php endif; ?>
                <input type="hidden" name="aksi" value="edit">
                <input type="hidden" name="id_simpanan" id="edit_id" value="<?= nilai_lama($oldEdit, 'id_simpanan') ?>">

                <p class="mb-3">Anggota: <strong id="edit_anggota"><?= e($namaEdit) ?></strong></p>

                <div class="mb-3">
                    <label for="edit_jenis" class="form-label">Jenis simpanan</label>
                    <select class="form-select" id="edit_jenis" name="id_jenis_simpanan" required>
                        <?= opsi_jenis($daftarJenis, $oldEdit) ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label for="edit_nominal" class="form-label">Nominal setoran (Rp)</label>
                    <input type="number" class="form-control" id="edit_nominal" name="nominal_simpan" min="1" step="1" value="<?= nilai_lama($oldEdit, 'nominal_simpan') ?>" required>
                    <div class="form-text">Pokok dan Wajib mengikuti nominal wajib setor. Sukarela bebas diisi.</div>
                </div>

                <div class="row g-3">
                    <div class="col-sm-6">
                        <label for="edit_tgl" class="form-label">Tanggal setor</label>
                        <input type="date" class="form-control" id="edit_tgl" name="tgl_simpan" min="<?= e(tanggal_kemarin()) ?>" max="<?= e(tanggal_hari_ini()) ?>" value="<?= nilai_lama($oldEdit, 'tgl_simpan') ?>" required>
                    </div>
                    <div class="col-sm-6">
                        <label for="edit_pengurus" class="form-label">Pengurus pencatat</label>
                        <select class="form-select" id="edit_pengurus" name="id_pengurus" required>
                            <?= opsi_pengurus($daftarPengurus, $oldEdit, 'id_pengurus') ?>
                        </select>
                    </div>
                </div>
                <div class="form-text mt-2">Tanggal yang diubah hanya boleh hari ini atau kemarin. Tanggal lama yang tidak diubah tetap diterima.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-slate" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-crimson"><i class="bi bi-check2-circle me-1"></i>Simpan perubahan</button>
            </div>
        </form>
    </div>
</div>

<?php
$skrip  = "<script>\n";
$skrip .= 'const TGL_KEMARIN = ' . json_encode(tanggal_kemarin()) . ";\n";
$skrip .= 'const BUKA_MODAL_EDIT = ' . ($galatEdit ? 'true' : 'false') . ";\n";
$skrip .= "</script>\n";
$skrip .= <<<'JS'
<script>
(function () {
    var fmt = new Intl.NumberFormat('id-ID');
    function byId(id) { return document.getElementById(id); }

    /* Otomatisasi nominal: Pokok/Wajib terisi dari database dan dikunci, Sukarela bebas */
    function terapkanJenis(sel, inp, info, isiOtomatis) {
        var opsi = sel.options[sel.selectedIndex];
        if (!opsi || opsi.value === '') {
            inp.readOnly = false;
            inp.classList.remove('input-terkunci');
            return;
        }
        var jenis = opsi.dataset.jenis;
        var nominal = parseFloat(opsi.dataset.nominal) || 0;
        var ket = opsi.dataset.ket || '';
        var terkunci = (jenis === 'Pokok' || jenis === 'Wajib') && nominal > 0;

        if (terkunci) {
            inp.value = Math.round(nominal);
            inp.readOnly = true;
        } else {
            inp.readOnly = false;
            if (isiOtomatis) {
                inp.value = '';
            }
        }
        inp.classList.toggle('input-terkunci', inp.readOnly);

        if (info) {
            var baris = document.createElement('div');
            baris.className = 'info-row';
            var kiri = document.createElement('span');
            kiri.textContent = 'Nominal wajib setor';
            var kanan = document.createElement('span');
            kanan.textContent = 'Rp ' + fmt.format(Math.round(nominal));
            baris.appendChild(kiri);
            baris.appendChild(kanan);
            info.innerHTML = '';
            info.appendChild(baris);
            if (ket) {
                var teks = document.createElement('div');
                teks.className = 'mt-1';
                teks.textContent = ket;
                info.appendChild(teks);
            }
            var status = document.createElement('div');
            status.className = 'mt-2 fw-semibold ' + (terkunci ? 'text-crimson' : 'text-success');
            status.textContent = terkunci
                ? 'Nominal dikunci sesuai ketentuan jenis ' + jenis + '.'
                : 'Nominal dapat diisi bebas.';
            info.appendChild(status);
        }
    }

    /* Form tambah */
    var selJenis = byId('id_jenis_simpanan');
    var inpNominal = byId('nominal_simpan');
    var infoJenis = byId('infoJenis');
    selJenis.addEventListener('change', function () { terapkanJenis(selJenis, inpNominal, infoJenis, true); });
    terapkanJenis(selJenis, inpNominal, infoJenis, false);

    /* Modal edit */
    var selEdit = byId('edit_jenis');
    var inpEdit = byId('edit_nominal');
    selEdit.addEventListener('change', function () { terapkanJenis(selEdit, inpEdit, null, true); });

    function batasTanggalEdit(tgl) {
        byId('edit_tgl').min = (tgl && tgl < TGL_KEMARIN) ? tgl : TGL_KEMARIN;
    }

    document.querySelectorAll('.btn-edit').forEach(function (tombol) {
        tombol.addEventListener('click', function () {
            var d = tombol.dataset;
            byId('edit_id').value = d.id;
            byId('edit_anggota').textContent = d.anggota;
            byId('edit_tgl').value = d.tgl;
            byId('edit_pengurus').value = d.pengurus;
            byId('edit_nominal').value = Math.round(parseFloat(d.nominal) || 0);
            selEdit.value = d.jenis;
            terapkanJenis(selEdit, inpEdit, null, false);
            batasTanggalEdit(d.tgl);
            var peringatan = byId('alertEdit');
            if (peringatan) {
                peringatan.remove();
            }
        });
    });

    if (BUKA_MODAL_EDIT) {
        terapkanJenis(selEdit, inpEdit, null, false);
        batasTanggalEdit(byId('edit_tgl').value);
        new bootstrap.Modal(byId('modalEdit')).show();
    }
})();
</script>
JS;
render_foot($skrip);
