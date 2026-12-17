<?php
require_once __DIR__ . '/koneksi.php';

const DUSUN_BARU = '__baru__';

/** Daftar dusun unik dari database digabung default (Krajan, Melati, Mawar, Kenanga). */
function daftar_dusun(): array
{
    $hasil = DAFTAR_DUSUN;
    foreach (db_semua("SELECT DISTINCT dusun FROM Anggota_Desa WHERE dusun <> '' ORDER BY dusun") as $r) {
        if (!in_array($r['dusun'], $hasil, true)) {
            $hasil[] = $r['dusun'];
        }
    }
    return $hasil;
}

function pesan_duplikat(mysqli_sql_exception $ex): string
{
    $pesanDb = strtolower($ex->getMessage());
    if (str_contains($pesanDb, 'no_hp')) {
        return 'Nomor HP sudah dipakai anggota lain.';
    }
    if (str_contains($pesanDb, 'nik')) {
        return 'NIK sudah terdaftar sebagai anggota.';
    }
    return 'NIK atau nomor HP sudah terdaftar.';
}

/**
 * Validasi bersama untuk form Tambah dan Edit.
 * $lama berisi data anggota sebelum diedit (null saat tambah).
 * Mengembalikan [data, daftarGalat].
 */
function validasi_anggota(array $in, array $daftarDusun, ?array $lama = null): array
{
    $galat = [];

    $nik        = trim((string) ($in['nik'] ?? ''));
    $nama       = trim((string) preg_replace('/\s+/', ' ', (string) ($in['nama_anggota'] ?? '')));
    $pilihDusun = (string) ($in['dusun'] ?? '');
    $dusunBaru  = trim((string) preg_replace('/\s+/', ' ', (string) ($in['dusun_baru'] ?? '')));
    $rw         = trim((string) ($in['rw'] ?? ''));
    $noHp       = trim((string) ($in['no_hp'] ?? ''));
    $tgl        = trim((string) ($in['tgl_daftar'] ?? ''));
    $status     = (string) ($in['status_aktif'] ?? '');
    $dusun      = '';

    if (!preg_match('/^[0-9]{16}$/', $nik)) {
        $galat[] = 'NIK hanya boleh berisi angka dan harus tepat 16 digit.';
    }

    if ($nama === '' || mb_strlen($nama) > 100) {
        $galat[] = 'Nama lengkap wajib diisi (maksimal 100 karakter).';
    } elseif (!preg_match('/^[A-Za-z ]+$/', $nama)) {
        $galat[] = 'Nama lengkap hanya boleh berisi huruf dan spasi.';
    }

    if ($pilihDusun === DUSUN_BARU) {
        if ($dusunBaru === '') {
            $galat[] = 'Nama dusun baru wajib diisi.';
        } elseif (!preg_match('/^[A-Za-z ]+$/', $dusunBaru) || strlen($dusunBaru) > 50) {
            $galat[] = 'Nama dusun baru hanya boleh berisi huruf dan spasi (maksimal 50 karakter).';
        } else {
            $dusun = ucwords(strtolower($dusunBaru));
            foreach ($daftarDusun as $d) {
                if (strcasecmp($d, $dusun) === 0) {
                    $dusun = $d;
                    break;
                }
            }
        }
    } elseif (in_array($pilihDusun, $daftarDusun, true)) {
        $dusun = $pilihDusun;
    } else {
        $galat[] = 'Pilih dusun yang tersedia atau tambahkan dusun baru.';
    }

    if (!preg_match('/^[0-9]{1,5}$/', $rw)) {
        $galat[] = 'RW hanya boleh berisi angka (maksimal 5 digit).';
    }

    if (!preg_match('/^[0-9]{9,15}$/', $noHp)) {
        $galat[] = 'Nomor HP hanya boleh berisi angka, 9 sampai 15 digit.';
    }

    if (!tanggal_valid($tgl)) {
        $galat[] = 'Tanggal daftar tidak valid.';
    } else {
        $tidakBerubah = $lama !== null && ($lama['tgl_daftar'] ?? '') === $tgl;
        if (!$tidakBerubah && !tanggal_dua_hari($tgl)) {
            $galat[] = 'Tanggal daftar hanya boleh hari ini atau kemarin.';
        }
    }

    if (!in_array($status, ['Aktif', 'Nonaktif'], true)) {
        $galat[] = 'Pilih status anggota (Aktif atau Nonaktif).';
    }

    $data = [
        'nik' => $nik, 'nama' => $nama, 'dusun' => $dusun, 'rw' => $rw,
        'no_hp' => $noHp, 'tgl' => $tgl, 'status' => $status,
    ];
    return [$data, $galat];
}

function opsi_dusun(array $daftar, array $old): string
{
    $html = '<option value="" disabled' . (empty($old['dusun']) ? ' selected' : '') . '>Pilih dusun</option>';
    foreach ($daftar as $d) {
        $html .= '<option value="' . e($d) . '" ' . terpilih($old, 'dusun', $d) . '>' . e($d) . '</option>';
    }
    $html .= '<option value="' . DUSUN_BARU . '" ' . terpilih($old, 'dusun', DUSUN_BARU) . '>+ Tambah Dusun Baru...</option>';
    return $html;
}

$galat     = [];
$old       = [];
$galatEdit = [];
$oldEdit   = [];
$daftarDusun = daftar_dusun();

/* ==========================================================================
   PROSES FORM (POST)
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    /* ---------- Tambah anggota ---------- */
    if ($aksi === 'tambah') {
        $old = $_POST;
        [$data, $galat] = validasi_anggota($_POST, $daftarDusun);

        if (!$galat) {
            try {
                db_eksekusi(
                    "INSERT INTO Anggota_Desa (nik, nama_anggota, dusun, rw, no_hp, tgl_daftar, status_aktif)
                     VALUES (?, ?, ?, ?, ?, ?, ?)",
                    'sssssss',
                    [$data['nik'], $data['nama'], $data['dusun'], $data['rw'], $data['no_hp'], $data['tgl'], $data['status']]
                );
                flash_set('success', 'Anggota ' . $data['nama'] . ' berhasil didaftarkan dengan status ' . $data['status'] . '.');
                redirect('anggota.php');
            } catch (mysqli_sql_exception $ex) {
                $galat[] = (int) $ex->getCode() === 1062
                    ? pesan_duplikat($ex)
                    : 'Data gagal disimpan: ' . $ex->getMessage();
            }
        }
    }

    /* ---------- Edit seluruh data anggota ---------- */
    elseif ($aksi === 'edit') {
        $oldEdit = $_POST;
        $idEdit  = (int) ($_POST['id_anggota'] ?? 0);
        $lama    = $idEdit > 0
            ? db_satu("SELECT id_anggota, tgl_daftar FROM Anggota_Desa WHERE id_anggota = ?", 'i', [$idEdit])
            : null;

        if (!$lama) {
            flash_set('danger', 'Anggota yang akan diedit tidak ditemukan.');
            redirect('anggota.php');
        }

        [$data, $galatEdit] = validasi_anggota($_POST, $daftarDusun, $lama);

        if (!$galatEdit) {
            try {
                db_eksekusi(
                    "UPDATE Anggota_Desa
                     SET nik = ?, nama_anggota = ?, dusun = ?, rw = ?, no_hp = ?, tgl_daftar = ?, status_aktif = ?
                     WHERE id_anggota = ?",
                    'sssssssi',
                    [$data['nik'], $data['nama'], $data['dusun'], $data['rw'], $data['no_hp'], $data['tgl'], $data['status'], $idEdit]
                );
                flash_set('success', 'Data anggota ' . $data['nama'] . ' berhasil diperbarui.');
                redirect('anggota.php');
            } catch (mysqli_sql_exception $ex) {
                $galatEdit[] = (int) $ex->getCode() === 1062
                    ? pesan_duplikat($ex)
                    : 'Data gagal diperbarui: ' . $ex->getMessage();
            }
        }
    }

    /* ---------- Ubah status Aktif / Nonaktif (cepat) ---------- */
    elseif ($aksi === 'ubah_status') {
        $id         = (int) ($_POST['id_anggota'] ?? 0);
        $statusBaru = (string) ($_POST['status_baru'] ?? '');

        if ($id > 0 && in_array($statusBaru, ['Aktif', 'Nonaktif'], true)) {
            try {
                db_eksekusi(
                    "UPDATE Anggota_Desa SET status_aktif = ? WHERE id_anggota = ?",
                    'si',
                    [$statusBaru, $id]
                );
                flash_set('success', 'Status anggota berhasil diubah menjadi ' . $statusBaru . '.');
            } catch (mysqli_sql_exception $ex) {
                flash_set('danger', 'Status gagal diubah: ' . $ex->getMessage());
            }
        } else {
            flash_set('danger', 'Permintaan ubah status tidak valid.');
        }
        redirect('anggota.php');
    }
}

/* ==========================================================================
   DATA TAMPILAN
   ========================================================================== */
$cari = trim((string) ($_GET['cari'] ?? ''));

if ($cari !== '') {
    $like = '%' . $cari . '%';
    $daftarAnggota = db_semua(
        "SELECT id_anggota, nik, nama_anggota, dusun, rw, no_hp, tgl_daftar, status_aktif
         FROM Anggota_Desa
         WHERE nama_anggota LIKE ? OR nik LIKE ? OR dusun LIKE ? OR no_hp LIKE ?
         ORDER BY id_anggota DESC",
        'ssss',
        [$like, $like, $like, $like]
    );
} else {
    $daftarAnggota = db_semua(
        "SELECT id_anggota, nik, nama_anggota, dusun, rw, no_hp, tgl_daftar, status_aktif
         FROM Anggota_Desa
         ORDER BY id_anggota DESC"
    );
}

$jmlAktif    = (int) db_nilai("SELECT COUNT(*) FROM Anggota_Desa WHERE status_aktif = 'Aktif'");
$jmlNonaktif = (int) db_nilai("SELECT COUNT(*) FROM Anggota_Desa WHERE status_aktif = 'Nonaktif'");

render_head('Data Anggota', 'anggota');
page_header('bi-people', 'Data Anggota', 'Daftarkan anggota baru, ubah data anggota, dan atur status keanggotaan.');
?>

<!-- Form tambah anggota -->
<section class="panel mb-4">
    <div class="panel-head">
        <h2 class="panel-title"><i class="bi bi-person-plus text-crimson me-2"></i>Tambah anggota</h2>
    </div>
    <div class="panel-body">
        <?php if ($galat) { echo alert_html('danger', $galat); } ?>
        <form method="post" autocomplete="off">
            <input type="hidden" name="aksi" value="tambah">
            <div class="row g-3">
                <div class="col-md-6 col-xl-3">
                    <label for="nik" class="form-label">NIK</label>
                    <input type="text" class="form-control" id="nik" name="nik" data-filter="angka" inputmode="numeric" maxlength="16" pattern="[0-9]{16}" title="16 digit angka" placeholder="16 digit angka" value="<?= nilai_lama($old, 'nik') ?>" required>
                </div>
                <div class="col-md-6 col-xl-3">
                    <label for="nama_anggota" class="form-label">Nama lengkap</label>
                    <input type="text" class="form-control" id="nama_anggota" name="nama_anggota" data-filter="huruf" maxlength="100" placeholder="Hanya huruf dan spasi" value="<?= nilai_lama($old, 'nama_anggota') ?>" required>
                </div>
                <div class="col-md-6 col-xl-3">
                    <label for="dusun" class="form-label">Dusun</label>
                    <select class="form-select select-dusun" id="dusun" name="dusun" data-target="dusun_baru" required>
                        <?= opsi_dusun($daftarDusun, $old) ?>
                    </select>
                    <input type="text" class="form-control mt-2 d-none" id="dusun_baru" name="dusun_baru" data-filter="huruf" maxlength="50" placeholder="Nama dusun baru" aria-label="Nama dusun baru" value="<?= nilai_lama($old, 'dusun_baru') ?>">
                </div>
                <div class="col-md-6 col-xl-3">
                    <label for="rw" class="form-label">RW</label>
                    <input type="text" class="form-control" id="rw" name="rw" data-filter="angka" inputmode="numeric" maxlength="5" pattern="[0-9]{1,5}" placeholder="Contoh: 2" value="<?= nilai_lama($old, 'rw') ?>" required>
                </div>
                <div class="col-md-6 col-xl-3">
                    <label for="no_hp" class="form-label">Nomor HP</label>
                    <input type="text" class="form-control" id="no_hp" name="no_hp" data-filter="angka" inputmode="numeric" maxlength="15" pattern="[0-9]{9,15}" title="9 sampai 15 digit angka" placeholder="Contoh: 081234567890" value="<?= nilai_lama($old, 'no_hp') ?>" required>
                </div>
                <div class="col-md-6 col-xl-3">
                    <label for="tgl_daftar" class="form-label">Tanggal daftar</label>
                    <input type="date" class="form-control" id="tgl_daftar" name="tgl_daftar" <?= attr_batas_tanggal() ?> value="<?= nilai_lama($old, 'tgl_daftar', tanggal_hari_ini()) ?>" required>
                    <div class="form-text">Hanya hari ini atau kemarin.</div>
                </div>
                <div class="col-md-6 col-xl-3">
                    <label for="status_aktif" class="form-label">Status anggota</label>
                    <select class="form-select" id="status_aktif" name="status_aktif" required>
                        <option value="Aktif" <?= terpilih($old, 'status_aktif', 'Aktif') ?: (empty($old['status_aktif']) ? 'selected' : '') ?>>Aktif</option>
                        <option value="Nonaktif" <?= terpilih($old, 'status_aktif', 'Nonaktif') ?>>Nonaktif</option>
                    </select>
                </div>
                <div class="col-md-6 col-xl-3 d-flex align-items-end">
                    <button type="submit" class="btn btn-crimson w-100"><i class="bi bi-person-check me-2"></i>Simpan anggota</button>
                </div>
            </div>
        </form>
    </div>
</section>

<!-- Tabel anggota -->
<section class="panel">
    <div class="panel-head">
        <div>
            <h2 class="panel-title">Daftar anggota</h2>
            <p class="panel-sub"><?= $jmlAktif ?> aktif, <?= $jmlNonaktif ?> nonaktif</p>
        </div>
        <form method="get" class="d-flex gap-2" role="search">
            <input type="search" name="cari" class="form-control form-control-sm" placeholder="Cari nama, NIK, dusun" value="<?= e($cari) ?>" aria-label="Cari anggota">
            <button class="btn btn-sm btn-slate" type="submit" aria-label="Cari"><i class="bi bi-search"></i></button>
            <?php if ($cari !== ''): ?>
                <a href="anggota.php" class="btn btn-sm btn-outline-slate">Reset</a>
            <?php endif; ?>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-clean align-middle">
            <thead>
                <tr>
                    <th>Anggota</th>
                    <th>Domisili</th>
                    <th>Kontak</th>
                    <th>Terdaftar</th>
                    <th>Status</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$daftarAnggota): ?>
                    <?= baris_kosong(6, $cari !== '' ? 'Tidak ada anggota yang cocok dengan pencarian.' : 'Belum ada anggota terdaftar.', 'bi-people') ?>
                <?php else: foreach ($daftarAnggota as $a): ?>
                    <?php $targetStatus = $a['status_aktif'] === 'Aktif' ? 'Nonaktif' : 'Aktif'; ?>
                    <tr>
                        <td>
                            <span class="fw-semibold"><?= e($a['nama_anggota']) ?></span>
                            <span class="cell-sub">NIK <?= e($a['nik']) ?></span>
                        </td>
                        <td>Dusun <?= e($a['dusun']) ?><span class="cell-sub">RW <?= e($a['rw']) ?></span></td>
                        <td><?= e($a['no_hp']) ?></td>
                        <td class="text-nowrap"><?= tgl_indo($a['tgl_daftar']) ?></td>
                        <td><?= badge_status($a['status_aktif']) ?></td>
                        <td class="text-end text-nowrap">
                            <button type="button" class="btn btn-sm btn-outline-slate btn-edit"
                                    data-bs-toggle="modal" data-bs-target="#modalEdit"
                                    data-id="<?= (int) $a['id_anggota'] ?>"
                                    data-nik="<?= e($a['nik']) ?>"
                                    data-nama="<?= e($a['nama_anggota']) ?>"
                                    data-dusun="<?= e($a['dusun']) ?>"
                                    data-rw="<?= e($a['rw']) ?>"
                                    data-hp="<?= e($a['no_hp']) ?>"
                                    data-tgl="<?= e($a['tgl_daftar']) ?>"
                                    data-status="<?= e($a['status_aktif']) ?>">
                                <i class="bi bi-pencil-square"></i> Edit
                            </button>
                            <form method="post" class="d-inline" onsubmit="return confirm('Ubah status anggota ini menjadi <?= e($targetStatus) ?>?');">
                                <input type="hidden" name="aksi" value="ubah_status">
                                <input type="hidden" name="id_anggota" value="<?= (int) $a['id_anggota'] ?>">
                                <input type="hidden" name="status_baru" value="<?= e($targetStatus) ?>">
                                <button type="submit" class="btn btn-sm <?= $targetStatus === 'Nonaktif' ? 'btn-outline-danger' : 'btn-outline-success' ?>">
                                    <i class="bi <?= $targetStatus === 'Nonaktif' ? 'bi-person-dash' : 'bi-person-check' ?>"></i>
                                    <?= $targetStatus === 'Nonaktif' ? 'Nonaktifkan' : 'Aktifkan' ?>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</section>

<!-- Modal edit anggota -->
<div class="modal fade" id="modalEdit" tabindex="-1" aria-labelledby="judulModalEdit" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form method="post" class="modal-content" autocomplete="off">
            <div class="modal-header">
                <h2 class="modal-title fs-5 fw-bold" id="judulModalEdit">Edit data anggota</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <?php if ($galatEdit): ?>
                    <div id="alertEdit"><?= alert_html('danger', $galatEdit) ?></div>
                <?php endif; ?>
                <input type="hidden" name="aksi" value="edit">
                <input type="hidden" name="id_anggota" id="edit_id" value="<?= nilai_lama($oldEdit, 'id_anggota') ?>">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="edit_nik" class="form-label">NIK</label>
                        <input type="text" class="form-control" id="edit_nik" name="nik" data-filter="angka" inputmode="numeric" maxlength="16" pattern="[0-9]{16}" title="16 digit angka" value="<?= nilai_lama($oldEdit, 'nik') ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label for="edit_nama" class="form-label">Nama lengkap</label>
                        <input type="text" class="form-control" id="edit_nama" name="nama_anggota" data-filter="huruf" maxlength="100" value="<?= nilai_lama($oldEdit, 'nama_anggota') ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label for="edit_dusun" class="form-label">Dusun</label>
                        <select class="form-select select-dusun" id="edit_dusun" name="dusun" data-target="edit_dusun_baru" required>
                            <?= opsi_dusun($daftarDusun, $oldEdit) ?>
                        </select>
                        <input type="text" class="form-control mt-2 d-none" id="edit_dusun_baru" name="dusun_baru" data-filter="huruf" maxlength="50" placeholder="Nama dusun baru" aria-label="Nama dusun baru" value="<?= nilai_lama($oldEdit, 'dusun_baru') ?>">
                    </div>
                    <div class="col-md-6">
                        <label for="edit_rw" class="form-label">RW</label>
                        <input type="text" class="form-control" id="edit_rw" name="rw" data-filter="angka" inputmode="numeric" maxlength="5" pattern="[0-9]{1,5}" value="<?= nilai_lama($oldEdit, 'rw') ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label for="edit_hp" class="form-label">Nomor HP</label>
                        <input type="text" class="form-control" id="edit_hp" name="no_hp" data-filter="angka" inputmode="numeric" maxlength="15" pattern="[0-9]{9,15}" title="9 sampai 15 digit angka" value="<?= nilai_lama($oldEdit, 'no_hp') ?>" required>
                    </div>
                    <div class="col-md-3">
                        <label for="edit_tgl" class="form-label">Tanggal daftar</label>
                        <input type="date" class="form-control" id="edit_tgl" name="tgl_daftar" min="<?= e(tanggal_kemarin()) ?>" max="<?= e(tanggal_hari_ini()) ?>" value="<?= nilai_lama($oldEdit, 'tgl_daftar') ?>" required>
                    </div>
                    <div class="col-md-3">
                        <label for="edit_status" class="form-label">Status</label>
                        <select class="form-select" id="edit_status" name="status_aktif" required>
                            <option value="Aktif" <?= terpilih($oldEdit, 'status_aktif', 'Aktif') ?>>Aktif</option>
                            <option value="Nonaktif" <?= terpilih($oldEdit, 'status_aktif', 'Nonaktif') ?>>Nonaktif</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <div class="form-text">Tanggal daftar yang diubah hanya boleh hari ini atau kemarin. Tanggal lama yang tidak diubah tetap diterima.</div>
                    </div>
                </div>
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
    function byId(id) { return document.getElementById(id); }

    /* Filter input real-time: karakter yang tidak diizinkan langsung dihapus */
    document.addEventListener('input', function (ev) {
        var el = ev.target;
        if (!el.matches || !el.matches('[data-filter]')) {
            return;
        }
        var awal = el.value;
        var baru = awal;
        if (el.dataset.filter === 'angka') {
            baru = awal.replace(/[^0-9]/g, '');
        } else if (el.dataset.filter === 'huruf') {
            baru = awal.replace(/[^a-zA-Z ]/g, '');
        }
        var maks = parseInt(el.getAttribute('maxlength'), 10);
        if (maks > 0 && baru.length > maks) {
            baru = baru.slice(0, maks);
        }
        if (baru !== awal) {
            el.value = baru;
        }
    });

    /* Dropdown dusun: tampilkan kolom teks jika memilih "+ Tambah Dusun Baru..." */
    function sinkronDusun(sel) {
        var kolom = byId(sel.dataset.target);
        var baru = sel.value === '__baru__';
        kolom.classList.toggle('d-none', !baru);
        kolom.required = baru;
        if (!baru) {
            kolom.value = '';
        }
    }
    document.querySelectorAll('.select-dusun').forEach(function (sel) {
        sel.addEventListener('change', function () { sinkronDusun(sel); });
        sinkronDusun(sel);
    });

    /* Modal edit */
    function batasTanggalEdit(tgl) {
        var inp = byId('edit_tgl');
        inp.min = (tgl && tgl < TGL_KEMARIN) ? tgl : TGL_KEMARIN;
    }

    document.querySelectorAll('.btn-edit').forEach(function (tombol) {
        tombol.addEventListener('click', function () {
            var d = tombol.dataset;
            byId('edit_id').value = d.id;
            byId('edit_nik').value = d.nik;
            byId('edit_nama').value = d.nama;
            byId('edit_dusun').value = d.dusun;
            sinkronDusun(byId('edit_dusun'));
            byId('edit_rw').value = d.rw;
            byId('edit_hp').value = d.hp;
            byId('edit_tgl').value = d.tgl;
            byId('edit_status').value = d.status;
            batasTanggalEdit(d.tgl);
            var peringatan = byId('alertEdit');
            if (peringatan) {
                peringatan.remove();
            }
        });
    });

    if (BUKA_MODAL_EDIT) {
        batasTanggalEdit(byId('edit_tgl').value);
        new bootstrap.Modal(byId('modalEdit')).show();
    }
})();
</script>
JS;
render_foot($skrip);
