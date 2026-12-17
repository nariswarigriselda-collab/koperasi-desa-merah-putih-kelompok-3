<?php
require_once __DIR__ . '/koneksi.php';

/* ---------- Statistik ringkas (simpanan hanya menghitung transaksi Valid) ---------- */
$jmlAnggotaAktif  = (int) db_nilai("SELECT COUNT(*) FROM Anggota_Desa WHERE status_aktif = 'Aktif'");
$jmlAnggotaSemua  = (int) db_nilai("SELECT COUNT(*) FROM Anggota_Desa");
$totalSimpanan    = (float) db_nilai("SELECT COALESCE(SUM(nominal_simpan), 0) FROM Transaksi_Simpanan WHERE status_transaksi = 'Valid'");
$jmlTransSimpanan = (int) db_nilai("SELECT COUNT(*) FROM Transaksi_Simpanan WHERE status_transaksi = 'Valid'");
$jmlDibatalkan    = (int) db_nilai("SELECT COUNT(*) FROM Transaksi_Simpanan WHERE status_transaksi = 'Dibatalkan'");
$pinjamanAktif    = db_satu("SELECT COUNT(*) AS jml, COALESCE(SUM(jumlah_pinjaman), 0) AS total
                             FROM Pengajuan_Pinjaman
                             WHERE status_pinjaman = 'Aktif'") ?? ['jml' => 0, 'total' => 0];
$sembako          = db_satu("SELECT COUNT(*) AS jml, COALESCE(SUM(total_harga), 0) AS total
                             FROM Unit_Usaha_Sembako") ?? ['jml' => 0, 'total' => 0];
$rataPinjaman     = (float) db_nilai("SELECT COALESCE(AVG(jumlah_pinjaman), 0) FROM Pengajuan_Pinjaman");

/* ---------- Data grafik (real-time dari MySQL) ---------- */
$dataDusun = db_semua(
    "SELECT a.dusun, SUM(t.nominal_simpan) AS total
     FROM Anggota_Desa a
     INNER JOIN Transaksi_Simpanan t ON a.id_anggota = t.id_anggota
     WHERE t.status_transaksi = 'Valid'
     GROUP BY a.dusun
     ORDER BY a.dusun"
);
$dataJenis = db_semua(
    "SELECT j.nama_jenis, COALESCE(SUM(t.nominal_simpan), 0) AS total
     FROM Jenis_Simpanan j
     LEFT JOIN Transaksi_Simpanan t
            ON j.id_jenis_simpanan = t.id_jenis_simpanan AND t.status_transaksi = 'Valid'
     GROUP BY j.id_jenis_simpanan, j.nama_jenis
     ORDER BY FIELD(j.nama_jenis, 'Pokok', 'Wajib', 'Sukarela')"
);
$grafikDusun = [
    'label' => array_column($dataDusun, 'dusun'),
    'nilai' => array_map('floatval', array_column($dataDusun, 'total')),
];
$grafikJenis = [
    'label' => array_column($dataJenis, 'nama_jenis'),
    'nilai' => array_map('floatval', array_column($dataJenis, 'total')),
];
$adaDataDusun = array_sum($grafikDusun['nilai']) > 0;
$adaDataJenis = array_sum($grafikJenis['nilai']) > 0;

/* ---------- Laporan 1: INNER JOIN + GROUP BY + SUM/COUNT (hanya Valid) ---------- */
$sqlRekap = <<<'SQL'
SELECT a.dusun,
       a.rw,
       COUNT(DISTINCT a.id_anggota) AS jml_anggota,
       COUNT(t.id_simpanan)         AS jml_transaksi,
       SUM(t.nominal_simpan)        AS total_simpanan
FROM Anggota_Desa a
INNER JOIN Transaksi_Simpanan t ON a.id_anggota = t.id_anggota
WHERE t.status_transaksi = 'Valid'
GROUP BY a.dusun, a.rw
ORDER BY a.dusun, a.rw
SQL;
$rekapDusun = db_semua($sqlRekap);

/* ---------- Laporan 2: Single-Row Subquery ---------- */
$sqlDiAtasRata = <<<'SQL'
SELECT p.id_pinjaman,
       a.nama_anggota,
       p.tgl_pinjam,
       p.jumlah_pinjaman,
       p.bunga_persen,
       p.tenor_bulan,
       p.status_pinjaman
FROM Pengajuan_Pinjaman p
INNER JOIN Anggota_Desa a ON p.id_anggota = a.id_anggota
WHERE p.jumlah_pinjaman > (SELECT AVG(jumlah_pinjaman) FROM Pengajuan_Pinjaman)
ORDER BY p.jumlah_pinjaman DESC
SQL;
$pinjamanDiAtasRata = db_semua($sqlDiAtasRata);

/* ---------- Laporan 3: LEFT JOIN (anggota tanpa transaksi Valid tetap tampil) ---------- */
$sqlStatusAnggota = <<<'SQL'
SELECT a.id_anggota,
       a.nama_anggota,
       a.dusun,
       a.rw,
       a.status_aktif,
       COUNT(t.id_simpanan)                AS jml_transaksi,
       COALESCE(SUM(t.nominal_simpan), 0)  AS total_setoran
FROM Anggota_Desa a
LEFT JOIN Transaksi_Simpanan t
       ON a.id_anggota = t.id_anggota AND t.status_transaksi = 'Valid'
GROUP BY a.id_anggota, a.nama_anggota, a.dusun, a.rw, a.status_aktif
ORDER BY jml_transaksi DESC, a.nama_anggota ASC
SQL;
$statusAnggota = db_semua($sqlStatusAnggota);

$totalRekapAnggota   = array_sum(array_column($rekapDusun, 'jml_anggota'));
$totalRekapTransaksi = array_sum(array_column($rekapDusun, 'jml_transaksi'));
$totalRekapSimpanan  = array_sum(array_column($rekapDusun, 'total_simpanan'));

render_head('Dashboard', 'index');
?>

<section class="hero mb-4">
    <div class="hero-inner">
        <span class="db-badge"><span class="db-dot"></span>Database terhubung</span>
        <h1>Koperasi Desa Merah Putih</h1>
        <p class="lead mb-4">Catat setoran simpanan, kelola pinjaman dan angsuran, serta pantau penjualan sembako anggota dari satu portal.</p>
        <div class="d-flex flex-wrap gap-2">
            <a href="simpanan.php" class="btn btn-hero btn-hero-primary"><i class="bi bi-piggy-bank me-2"></i>Catat setoran</a>
            <a href="pinjaman.php" class="btn btn-hero btn-hero-ghost"><i class="bi bi-cash-coin me-2"></i>Ajukan pinjaman</a>
        </div>
        <span class="hero-meta"><?= e(DB_NAME) ?> di <?= e(DB_HOST) ?>, MySQL <?= e($koneksi->server_info) ?></span>
    </div>
</section>

<section class="row g-3 mb-4" aria-label="Statistik koperasi">
    <div class="col-sm-6 col-xxl-3">
        <a href="anggota.php" class="stat-card">
            <div class="stat-icon ic-crimson"><i class="bi bi-people"></i></div>
            <div class="stat-label">Anggota Aktif</div>
            <div class="stat-value"><?= number_format($jmlAnggotaAktif, 0, ',', '.') ?></div>
            <div class="stat-sub">dari <?= number_format($jmlAnggotaSemua, 0, ',', '.') ?> anggota terdaftar</div>
        </a>
    </div>
    <div class="col-sm-6 col-xxl-3">
        <a href="simpanan.php" class="stat-card">
            <div class="stat-icon ic-navy"><i class="bi bi-piggy-bank"></i></div>
            <div class="stat-label">Total Simpanan</div>
            <div class="stat-value"><?= e(rp($totalSimpanan)) ?></div>
            <div class="stat-sub"><?= number_format($jmlTransSimpanan, 0, ',', '.') ?> transaksi valid<?= $jmlDibatalkan > 0 ? ', ' . $jmlDibatalkan . ' dibatalkan' : '' ?></div>
        </a>
    </div>
    <div class="col-sm-6 col-xxl-3">
        <a href="pinjaman.php" class="stat-card">
            <div class="stat-icon ic-amber"><i class="bi bi-cash-coin"></i></div>
            <div class="stat-label">Pinjaman Aktif</div>
            <div class="stat-value"><?= number_format((int) $pinjamanAktif['jml'], 0, ',', '.') ?> pinjaman</div>
            <div class="stat-sub">pokok berjalan <?= e(rp($pinjamanAktif['total'])) ?></div>
        </a>
    </div>
    <div class="col-sm-6 col-xxl-3">
        <a href="sembako.php" class="stat-card">
            <div class="stat-icon ic-emerald"><i class="bi bi-basket3"></i></div>
            <div class="stat-label">Omzet Sembako</div>
            <div class="stat-value"><?= e(rp($sembako['total'])) ?></div>
            <div class="stat-sub"><?= number_format((int) $sembako['jml'], 0, ',', '.') ?> transaksi belanja</div>
        </a>
    </div>
</section>

<!-- Grafik -->
<section class="row g-3 mb-4" aria-label="Grafik laporan simpanan">
    <div class="col-lg-7">
        <div class="panel h-100">
            <div class="panel-head">
                <div>
                    <h2 class="panel-title"><i class="bi bi-bar-chart text-crimson me-2"></i>Total simpanan per dusun</h2>
                    <p class="panel-sub">Hanya transaksi berstatus Valid.</p>
                </div>
            </div>
            <div class="panel-body">
                <?php if ($adaDataDusun): ?>
                    <div class="chart-box"><canvas id="canvasDusun" role="img" aria-label="Grafik batang total simpanan per dusun"></canvas></div>
                <?php else: ?>
                    <div class="chart-empty"><div><i class="bi bi-bar-chart"></i>Belum ada setoran valid untuk digambarkan.</div></div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="panel h-100">
            <div class="panel-head">
                <div>
                    <h2 class="panel-title"><i class="bi bi-pie-chart text-crimson me-2"></i>Proporsi simpanan per jenis</h2>
                    <p class="panel-sub">Pokok, Wajib, dan Sukarela.</p>
                </div>
            </div>
            <div class="panel-body">
                <?php if ($adaDataJenis): ?>
                    <div class="chart-box"><canvas id="canvasJenis" role="img" aria-label="Grafik lingkaran proporsi simpanan berdasarkan jenis"></canvas></div>
                <?php else: ?>
                    <div class="chart-empty"><div><i class="bi bi-pie-chart"></i>Belum ada setoran valid untuk digambarkan.</div></div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<!-- Laporan 1 -->
<section class="panel mb-4">
    <div class="panel-head">
        <div>
            <h2 class="panel-title"><i class="bi bi-geo-alt text-crimson me-2"></i>Rekap simpanan per dusun dan RW</h2>
            <p class="panel-sub">Total setoran valid anggota yang dikelompokkan menurut wilayah tempat tinggal.</p>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-clean align-middle">
            <thead>
                <tr>
                    <th>No</th>
                    <th>Dusun</th>
                    <th>RW</th>
                    <th class="text-end">Anggota menyimpan</th>
                    <th class="text-end">Transaksi</th>
                    <th class="text-end">Total simpanan</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$rekapDusun): ?>
                    <?= baris_kosong(6, 'Belum ada transaksi simpanan valid yang dapat direkap.') ?>
                <?php else: foreach ($rekapDusun as $i => $r): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td class="fw-semibold"><?= e($r['dusun']) ?></td>
                        <td>RW <?= e($r['rw']) ?></td>
                        <td class="num"><?= (int) $r['jml_anggota'] ?></td>
                        <td class="num"><?= (int) $r['jml_transaksi'] ?></td>
                        <td class="num fw-semibold"><?= e(rp($r['total_simpanan'])) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
            <?php if ($rekapDusun): ?>
            <tfoot>
                <tr>
                    <td colspan="3">Jumlah keseluruhan</td>
                    <td class="num"><?= (int) $totalRekapAnggota ?></td>
                    <td class="num"><?= (int) $totalRekapTransaksi ?></td>
                    <td class="num"><?= e(rp($totalRekapSimpanan)) ?></td>
                </tr>
            </tfoot>
            <?php endif; ?>
        </table>
    </div>
    <details class="sql-peek">
        <summary>Lihat query (INNER JOIN, GROUP BY, SUM dan COUNT)</summary>
        <pre><code><?= e($sqlRekap) ?></code></pre>
    </details>
</section>

<!-- Laporan 2 -->
<section class="panel mb-4">
    <div class="panel-head">
        <div>
            <h2 class="panel-title"><i class="bi bi-graph-up-arrow text-crimson me-2"></i>Pinjaman di atas rata-rata</h2>
            <p class="panel-sub">Rata-rata seluruh pengajuan pinjaman saat ini: <strong><?= e(rp($rataPinjaman)) ?></strong></p>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-clean align-middle">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Anggota</th>
                    <th>Tanggal pinjam</th>
                    <th class="text-end">Jumlah pinjaman</th>
                    <th class="text-end">Bunga</th>
                    <th class="text-end">Tenor</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$pinjamanDiAtasRata): ?>
                    <?= baris_kosong(7, 'Tidak ada pinjaman yang melebihi rata-rata.') ?>
                <?php else: foreach ($pinjamanDiAtasRata as $p): ?>
                    <tr>
                        <td>#<?= (int) $p['id_pinjaman'] ?></td>
                        <td class="fw-semibold"><?= e($p['nama_anggota']) ?></td>
                        <td><?= tgl_indo($p['tgl_pinjam']) ?></td>
                        <td class="num fw-semibold"><?= e(rp($p['jumlah_pinjaman'])) ?></td>
                        <td class="num"><?= e(number_format((float) $p['bunga_persen'], 2, ',', '.')) ?>%</td>
                        <td class="num"><?= (int) $p['tenor_bulan'] ?> bulan</td>
                        <td><?= badge_pinjaman($p['status_pinjaman']) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <details class="sql-peek">
        <summary>Lihat query (single-row subquery)</summary>
        <pre><code><?= e($sqlDiAtasRata) ?></code></pre>
    </details>
</section>

<!-- Laporan 3 -->
<section class="panel">
    <div class="panel-head">
        <div>
            <h2 class="panel-title"><i class="bi bi-person-vcard text-crimson me-2"></i>Status anggota dan jumlah transaksi simpanan</h2>
            <p class="panel-sub">Anggota yang belum punya transaksi valid tetap ditampilkan dengan 0 transaksi.</p>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-clean align-middle">
            <thead>
                <tr>
                    <th>No</th>
                    <th>Anggota</th>
                    <th>Domisili</th>
                    <th>Status</th>
                    <th class="text-end">Jumlah transaksi</th>
                    <th class="text-end">Total setoran</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$statusAnggota): ?>
                    <?= baris_kosong(6, 'Belum ada data anggota.', 'bi-people') ?>
                <?php else: foreach ($statusAnggota as $i => $s): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td class="fw-semibold"><?= e($s['nama_anggota']) ?></td>
                        <td>Dusun <?= e($s['dusun']) ?>, RW <?= e($s['rw']) ?></td>
                        <td><?= badge_status($s['status_aktif']) ?></td>
                        <td class="num">
                            <?php if ((int) $s['jml_transaksi'] === 0): ?>
                                <span class="badge rounded-pill badge-status badge-nol">0 transaksi</span>
                            <?php else: ?>
                                <?= (int) $s['jml_transaksi'] ?>
                            <?php endif; ?>
                        </td>
                        <td class="num"><?= e(rp($s['total_setoran'])) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <details class="sql-peek">
        <summary>Lihat query (LEFT JOIN)</summary>
        <pre><code><?= e($sqlStatusAnggota) ?></code></pre>
    </details>
</section>

<?php
$flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$skrip  = "<script>\n";
$skrip .= 'const grafikDusun = ' . json_encode($grafikDusun, $flags) . ";\n";
$skrip .= 'const grafikJenis = ' . json_encode($grafikJenis, $flags) . ";\n";
$skrip .= "</script>\n";
$skrip .= '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>' . "\n";
$skrip .= <<<'JS'
<script>
(function () {
    if (typeof Chart === 'undefined') {
        return;
    }

    var palet = {
        navy: '#0F172A',
        crimson: '#991B1B',
        slate: '#334155',
        gold: '#B45309',
        emerald: '#15803D'
    };

    Chart.defaults.font.family = "'Plus Jakarta Sans', system-ui, sans-serif";
    Chart.defaults.font.size = 12;
    Chart.defaults.color = '#64748B';
    Chart.defaults.plugins.tooltip.backgroundColor = palet.navy;
    Chart.defaults.plugins.tooltip.titleColor = '#FFFFFF';
    Chart.defaults.plugins.tooltip.bodyColor = '#E2E8F0';
    Chart.defaults.plugins.tooltip.padding = 10;
    Chart.defaults.plugins.tooltip.cornerRadius = 8;
    Chart.defaults.plugins.tooltip.boxPadding = 4;

    var rupiah = new Intl.NumberFormat('id-ID');
    var ringkas = new Intl.NumberFormat('id-ID', { notation: 'compact', maximumFractionDigits: 1 });

    /* Grafik batang: total simpanan per dusun */
    var elDusun = document.getElementById('canvasDusun');
    if (elDusun && grafikDusun.label.length) {
        new Chart(elDusun, {
            type: 'bar',
            data: {
                labels: grafikDusun.label,
                datasets: [{
                    label: 'Total simpanan',
                    data: grafikDusun.nilai,
                    backgroundColor: palet.navy,
                    hoverBackgroundColor: palet.crimson,
                    borderRadius: 6,
                    borderSkipped: 'bottom',
                    maxBarThickness: 44
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function (ctx) { return ' Rp ' + rupiah.format(ctx.parsed.y); }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        border: { display: false },
                        grid: { color: 'rgba(100, 116, 139, 0.25)', borderDash: [4, 4], tickLength: 0 },
                        ticks: {
                            padding: 8,
                            callback: function (v) { return 'Rp ' + ringkas.format(v); }
                        }
                    },
                    x: {
                        border: { color: '#CBD5E1' },
                        grid: { display: false }
                    }
                }
            }
        });
    }

    /* Grafik lingkaran: proporsi per jenis simpanan */
    var elJenis = document.getElementById('canvasJenis');
    if (elJenis && grafikJenis.label.length) {
        var warna = { 'Pokok': palet.crimson, 'Wajib': palet.navy, 'Sukarela': palet.gold };
        var cadangan = [palet.slate, palet.emerald];
        new Chart(elJenis, {
            type: 'doughnut',
            data: {
                labels: grafikJenis.label,
                datasets: [{
                    data: grafikJenis.nilai,
                    backgroundColor: grafikJenis.label.map(function (n, i) {
                        return warna[n] || cadangan[i % cadangan.length];
                    }),
                    borderColor: '#FFFFFF',
                    borderWidth: 3,
                    hoverOffset: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '68%',
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            usePointStyle: true,
                            pointStyle: 'circle',
                            boxWidth: 8,
                            boxHeight: 8,
                            padding: 18,
                            color: '#334155'
                        }
                    },
                    tooltip: {
                        callbacks: {
                            label: function (ctx) {
                                var total = ctx.dataset.data.reduce(function (a, b) { return a + b; }, 0);
                                var persen = total > 0 ? (ctx.parsed / total * 100).toFixed(1).replace('.', ',') : '0';
                                return ' ' + ctx.label + ': Rp ' + rupiah.format(ctx.parsed) + ' (' + persen + '%)';
                            }
                        }
                    }
                }
            }
        });
    }
})();
</script>
JS;
render_foot($skrip);
