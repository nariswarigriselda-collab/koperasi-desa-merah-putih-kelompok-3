<?php
date_default_timezone_set('Asia/Jakarta');

/**
 * koneksi.php
 * Koneksi MySQLi ke XAMPP (localhost:3307) beserta fungsi bantu bersama:
 * query aman (prepared statement), format tampilan, flash message, validasi tanggal,
 * migrasi kolom otomatis, dan layout halaman (sidebar navigasi).
 * Kompatibel dengan PHP 8.2.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

const DB_HOST = 'localhost:3307';
const DB_USER = 'root';
const DB_PASS = '';
const DB_NAME = 'db_koperasi_merah_putih';

const DAFTAR_DUSUN = ['Krajan', 'Melati', 'Mawar', 'Kenanga'];

// Semua error MySQLi dilempar sebagai exception agar bisa ditangani dengan rapi.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/* ==========================================================================
   KONEKSI & MIGRASI OTOMATIS
   ========================================================================== */

function tampilkan_error_koneksi(Throwable $e, string $tahap = 'koneksi'): never
{
    http_response_code(500);
    $migrasi = $tahap === 'migrasi';
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $migrasi ? 'Struktur tabel belum diperbarui' : 'Database belum terhubung' ?> | Koperasi Merah Putih</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="style.css" rel="stylesheet">
</head>
<body>
<div class="error-wrap">
    <div class="error-card">
        <?php if ($migrasi): ?>
            <span class="badge rounded-pill badge-status badge-ditolak mb-3">Migrasi gagal</span>
            <h1 class="h3 fw-bold mb-2">Struktur tabel belum diperbarui</h1>
            <p class="text-secondary">Kolom <code>status_transaksi</code> pada tabel <code>Transaksi_Simpanan</code> belum bisa dibuat otomatis. Pastikan user MySQL memiliki hak <code>ALTER</code>, atau jalankan perintah berikut secara manual di phpMyAdmin:</p>
            <pre class="p-3 rounded-3 bg-light small" style="white-space:pre-wrap">ALTER TABLE Transaksi_Simpanan
ADD COLUMN status_transaksi ENUM('Valid','Dibatalkan') NOT NULL DEFAULT 'Valid';</pre>
        <?php else: ?>
            <span class="badge rounded-pill badge-status badge-ditolak mb-3">Koneksi gagal</span>
            <h1 class="h3 fw-bold mb-2">Database belum terhubung</h1>
            <p class="text-secondary">Aplikasi tidak dapat membuka database <code><?= htmlspecialchars(DB_NAME, ENT_QUOTES, 'UTF-8') ?></code> di <code><?= htmlspecialchars(DB_HOST, ENT_QUOTES, 'UTF-8') ?></code>. Periksa hal berikut:</p>
            <ol class="text-secondary">
                <li>Modul MySQL di XAMPP Control Panel berstatus <strong>Running</strong> dan memakai port <strong>3307</strong>.</li>
                <li>Database <code><?= htmlspecialchars(DB_NAME, ENT_QUOTES, 'UTF-8') ?></code> sudah dibuat dan ketujuh tabel sudah diimpor.</li>
                <li>User dan password pada <code>koneksi.php</code> sesuai dengan pengaturan MySQL Anda.</li>
            </ol>
        <?php endif; ?>
        <details class="mt-3">
            <summary class="fw-semibold text-crimson" style="cursor:pointer">Detail teknis</summary>
            <pre class="mt-2 p-3 rounded-3 bg-light small mb-0" style="white-space:pre-wrap"><?= htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') ?></pre>
        </details>
        <a href="" class="btn btn-crimson mt-4"><i class="bi bi-arrow-clockwise me-1"></i>Coba lagi</a>
    </div>
</div>
</body>
</html>
    <?php
    exit;
}

$tahapKoneksi = 'koneksi';
try {
    // mysqli tidak menerima "host:port" dalam satu string, jadi dipecah dahulu.
    $bagianHost = explode(':', DB_HOST, 2);
    $hostDb = $bagianHost[0] === 'localhost' ? '127.0.0.1' : $bagianHost[0];
    $portDb = isset($bagianHost[1]) ? (int) $bagianHost[1] : 3306;

    $koneksi = new mysqli($hostDb, DB_USER, DB_PASS, DB_NAME, $portDb);
    $koneksi->set_charset('utf8mb4');

    // Migrasi otomatis: tambahkan kolom status_transaksi jika belum ada.
    $tahapKoneksi = 'migrasi';
    $cekKolom = $koneksi->query("SHOW COLUMNS FROM Transaksi_Simpanan LIKE 'status_transaksi'");
    $kolomAda = $cekKolom->num_rows > 0;
    $cekKolom->free();
    if (!$kolomAda) {
        $koneksi->query(
            "ALTER TABLE Transaksi_Simpanan
             ADD COLUMN status_transaksi ENUM('Valid','Dibatalkan') NOT NULL DEFAULT 'Valid'"
        );
    }
} catch (Throwable $e) {
    tampilkan_error_koneksi($e, $tahapKoneksi);
}

/* ==========================================================================
   QUERY AMAN (PREPARED STATEMENT)
   ========================================================================== */

function db_stmt(string $sql, string $tipe = '', array $param = []): mysqli_stmt
{
    global $koneksi;
    $stmt = $koneksi->prepare($sql);
    if ($tipe !== '' && $param) {
        $stmt->bind_param($tipe, ...$param);
    }
    $stmt->execute();
    return $stmt;
}

/** Mengambil semua baris hasil SELECT. */
function db_semua(string $sql, string $tipe = '', array $param = []): array
{
    $stmt = db_stmt($sql, $tipe, $param);
    $baris = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $baris;
}

/** Mengambil satu baris pertama, atau null jika kosong. */
function db_satu(string $sql, string $tipe = '', array $param = []): ?array
{
    $baris = db_semua($sql, $tipe, $param);
    return $baris[0] ?? null;
}

/** Mengambil nilai kolom pertama dari baris pertama. */
function db_nilai(string $sql, string $tipe = '', array $param = [], mixed $default = 0): mixed
{
    $baris = db_satu($sql, $tipe, $param);
    if ($baris === null) {
        return $default;
    }
    $nilai = array_values($baris)[0];
    return $nilai ?? $default;
}

/** Menjalankan INSERT / UPDATE / DELETE, mengembalikan jumlah baris terpengaruh. */
function db_eksekusi(string $sql, string $tipe = '', array $param = []): int
{
    $stmt = db_stmt($sql, $tipe, $param);
    $terpengaruh = $stmt->affected_rows;
    $stmt->close();
    return $terpengaruh;
}

/* ==========================================================================
   FORMAT & VALIDASI
   ========================================================================== */

function e(mixed $teks): string
{
    return htmlspecialchars((string) $teks, ENT_QUOTES, 'UTF-8');
}

function rp(float|int|string|null $angka): string
{
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}

function tgl_indo(?string $tanggal): string
{
    if (!$tanggal || $tanggal === '0000-00-00') {
        return '-';
    }
    $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $waktu = strtotime($tanggal);
    if ($waktu === false) {
        return e($tanggal);
    }
    return date('d', $waktu) . ' ' . $bulan[(int) date('n', $waktu)] . ' ' . date('Y', $waktu);
}

function tanggal_valid(string $tanggal): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $tanggal);
    return $d !== false && $d->format('Y-m-d') === $tanggal;
}

function tanggal_hari_ini(): string
{
    return date('Y-m-d');
}

function tanggal_kemarin(): string
{
    return date('Y-m-d', strtotime('-1 day'));
}

/** Tanggal valid dan hanya boleh hari ini atau kemarin. */
function tanggal_dua_hari(string $tanggal): bool
{
    return tanggal_valid($tanggal)
        && $tanggal >= tanggal_kemarin()
        && $tanggal <= tanggal_hari_ini();
}

/** Atribut min dan max untuk input date (kemarin sampai hari ini). */
function attr_batas_tanggal(): string
{
    return 'min="' . tanggal_kemarin() . '" max="' . tanggal_hari_ini() . '"';
}

/** Nilai lama form (dipakai agar input tidak hilang saat validasi gagal). */
function nilai_lama(array $old, string $kunci, string $default = ''): string
{
    return e($old[$kunci] ?? $default);
}

function terpilih(array $old, string $kunci, mixed $nilai): string
{
    return ((string) ($old[$kunci] ?? '') === (string) $nilai) ? 'selected' : '';
}

function badge_status(string $status): string
{
    $peta = [
        'Aktif'      => 'badge-aktif',
        'Valid'      => 'badge-aktif',
        'Nonaktif'   => 'badge-nonaktif',
        'Lunas'      => 'badge-lunas',
        'Ditolak'    => 'badge-ditolak',
        'Dibatalkan' => 'badge-ditolak',
    ];
    $kelas = $peta[$status] ?? 'badge-nonaktif';
    return '<span class="badge rounded-pill badge-status ' . $kelas . '">' . e($status) . '</span>';
}

function badge_pinjaman(string $status): string
{
    $peta = [
        'Aktif'   => 'badge-pinjam-aktif',
        'Lunas'   => 'badge-lunas',
        'Ditolak' => 'badge-ditolak',
    ];
    $kelas = $peta[$status] ?? 'badge-nonaktif';
    return '<span class="badge rounded-pill badge-status ' . $kelas . '">' . e($status) . '</span>';
}

function badge_jenis(string $jenis): string
{
    $peta = [
        'Pokok'    => 'badge-pokok',
        'Wajib'    => 'badge-wajib',
        'Sukarela' => 'badge-sukarela',
    ];
    $kelas = $peta[$jenis] ?? 'badge-wajib';
    return '<span class="badge rounded-pill badge-status ' . $kelas . '">' . e($jenis) . '</span>';
}

function baris_kosong(int $kolom, string $pesan, string $ikon = 'bi-inbox'): string
{
    return '<tr><td colspan="' . $kolom . '" class="empty-state"><i class="bi ' . $ikon . '"></i>' . e($pesan) . '</td></tr>';
}

/* ==========================================================================
   FLASH MESSAGE & ALERT
   ========================================================================== */

function flash_set(string $tipe, string $pesan): void
{
    $_SESSION['flash'][] = ['tipe' => $tipe, 'pesan' => $pesan];
}

function alert_html(string $tipe, array|string $pesan): string
{
    $ikon = [
        'success' => 'bi-check-circle',
        'warning' => 'bi-exclamation-triangle',
        'danger'  => 'bi-x-octagon',
        'info'    => 'bi-info-circle',
    ][$tipe] ?? 'bi-info-circle';

    if (is_array($pesan)) {
        $isi = '<ul class="mb-0">';
        foreach ($pesan as $p) {
            $isi .= '<li>' . e($p) . '</li>';
        }
        $isi .= '</ul>';
    } else {
        $isi = e($pesan);
    }

    return '<div class="alert alert-' . e($tipe) . ' alert-dismissible fade show d-flex align-items-start gap-2" role="alert">'
        . '<i class="bi ' . $ikon . ' mt-1"></i><div class="flex-grow-1">' . $isi . '</div>'
        . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button></div>';
}

function flash_tampil(): void
{
    if (empty($_SESSION['flash'])) {
        return;
    }
    foreach ($_SESSION['flash'] as $f) {
        echo alert_html($f['tipe'], $f['pesan']);
    }
    unset($_SESSION['flash']);
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/* ==========================================================================
   LAYOUT BERSAMA (SIDEBAR NAVIGASI)
   ========================================================================== */

function daftar_menu(): array
{
    return [
        'index'    => ['index.php',    'bi-grid-1x2',   'Dashboard'],
        'anggota'  => ['anggota.php',  'bi-people',     'Anggota'],
        'simpanan' => ['simpanan.php', 'bi-piggy-bank', 'Simpanan'],
        'pinjaman' => ['pinjaman.php', 'bi-cash-coin',       'Pinjaman'],
        'sembako'  => ['sembako.php',  'bi-basket3',    'Sembako'],
    ];
}

/** Isi sidebar, dipakai untuk versi desktop (fixed) dan versi HP (offcanvas). */
function sidebar_isi(string $aktif): void
{
    ?>
    <div class="sidebar-content">
        <a class="sidebar-brand" href="index.php">
            <span class="brand-mark"><i class="bi bi-bank2"></i></span>
            <span class="brand-text">
                <strong>Koperasi</strong>
                <small>Desa Merah Putih</small>
            </span>
        </a>

        <nav class="sidebar-nav" aria-label="Navigasi utama">
            <?php foreach (daftar_menu() as $kunci => [$href, $ikon, $label]): ?>
                <a class="sidebar-link <?= $aktif === $kunci ? 'active' : '' ?>" href="<?= e($href) ?>"<?= $aktif === $kunci ? ' aria-current="page"' : '' ?>>
                    <i class="bi <?= e($ikon) ?>"></i><span><?= e($label) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar-foot">
            <div class="sidebar-status"><span class="db-dot"></span>Database terhubung</div>
            <small><?= e(DB_NAME) ?></small>
            <small>Hari ini, <?= e(tgl_indo(tanggal_hari_ini())) ?></small>
        </div>
    </div>
    <?php
}

function render_head(string $judul, string $aktif = ''): void
{
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($judul) ?> | Koperasi Desa Merah Putih</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="style.css" rel="stylesheet">
</head>
<body>

<!-- Bilah atas khusus layar HP -->
<header class="mobile-bar d-lg-none">
    <button class="btn btn-slate btn-sm" type="button" data-bs-toggle="offcanvas" data-bs-target="#menuMobile" aria-controls="menuMobile" aria-label="Buka menu">
        <i class="bi bi-list fs-5"></i>
    </button>
    <a class="mobile-brand" href="index.php">
        <span class="brand-mark"><i class="bi bi-bank2"></i></span>
        <span>Koperasi Merah Putih</span>
    </a>
</header>

<!-- Sidebar desktop -->
<aside class="sidebar d-none d-lg-flex" aria-label="Sidebar">
    <?php sidebar_isi($aktif); ?>
</aside>

<!-- Sidebar HP (offcanvas) -->
<div class="offcanvas offcanvas-start sidebar-offcanvas" tabindex="-1" id="menuMobile" aria-label="Menu navigasi">
    <div class="offcanvas-header justify-content-end pb-0">
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Tutup menu"></button>
    </div>
    <div class="offcanvas-body d-flex flex-column p-0">
        <?php sidebar_isi($aktif); ?>
    </div>
</div>

<div class="app-main">
<main class="content">
<?php
    flash_tampil();
}

function page_header(string $ikon, string $judul, string $deskripsi): void
{
    ?>
    <div class="page-head">
        <div class="page-head-icon"><i class="bi <?= e($ikon) ?>"></i></div>
        <div>
            <h1><?= e($judul) ?></h1>
            <p><?= e($deskripsi) ?></p>
        </div>
    </div>
    <?php
}

/** $skrip berisi tag <script> tambahan milik halaman (opsional). */
function render_foot(string $skrip = ''): void
{
    ?>
</main>

<footer class="site-footer">
    <div class="px-3">
        <strong>Kelompok 3</strong> — S1 Pendidikan Teknologi Informasi, Universitas Negeri Surabaya (2026)
    </div>
</footer>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Matikan scroll mouse wheel pada semua input angka.
document.addEventListener('wheel', function () {
    var el = document.activeElement;
    if (el && el.tagName === 'INPUT' && el.type === 'number') {
        el.blur();
    }
}, { passive: true });
</script>
<?= $skrip ?>
</body>
</html>
    <?php
}
