const mysql = require('mysql2/promise');

let pool;
let auditColumnReady = false;

function getPool() {
  if (!pool) {
    const required = ['DB_HOST', 'DB_USER', 'DB_PASSWORD'];
    const missing = required.filter((k) => !process.env[k]);
    if (missing.length > 0) {
      throw new Error(
        `Environment Variables belum lengkap di Vercel: ${missing.join(', ')}. Silakan atur di Settings -> Environment Variables.`
      );
    }

    const useSsl = process.env.DB_SSL !== 'false';
    const ssl = useSsl
      ? {
          minVersion: 'TLSv1.2',
          rejectUnauthorized: process.env.DB_SSL_REJECT_UNAUTHORIZED !== 'false',
        }
      : undefined;

    pool = mysql.createPool({
      host: process.env.DB_HOST,
      port: Number(process.env.DB_PORT || 4000),
      user: process.env.DB_USER,
      password: process.env.DB_PASSWORD,
      database: process.env.DB_NAME || 'db_koperasi_merah_putih',
      ssl,
      waitForConnections: true,
      connectionLimit: 5,
      queueLimit: 0,
      decimalNumbers: true,
      dateStrings: true,
    });
  }
  return pool;
}

async function ensureAuditColumn(dbPool) {
  if (auditColumnReady) return;
  try {
    const [cols] = await dbPool.query(
      "SHOW COLUMNS FROM Transaksi_Simpanan LIKE 'status_transaksi'"
    );
    if (cols.length === 0) {
      await dbPool.query(
        "ALTER TABLE Transaksi_Simpanan ADD COLUMN status_transaksi ENUM('Valid','Dibatalkan') NOT NULL DEFAULT 'Valid'"
      );
    }
    auditColumnReady = true;
  } catch (err) {
    // Biarkan tetap jalan bila akun DB tidak memiliki hak ALTER; status_transaksi seharusnya sudah dibuat via SQL
    if (err && err.code !== 'ER_DUP_FIELDNAME') {
      throw err;
    }
    auditColumnReady = true;
  }
}

function formatYmdWib(dateObj) {
  const parts = new Intl.DateTimeFormat('en-US', {
    timeZone: 'Asia/Jakarta',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).formatToParts(dateObj);
  const map = {};
  for (const p of parts) map[p.type] = p.value;
  return `${map.year}-${map.month}-${map.day}`;
}

function getBatasTanggalWib() {
  const now = new Date();
  const hariIni = formatYmdWib(now);
  const kemarin = formatYmdWib(new Date(now.getTime() - 24 * 60 * 60 * 1000));
  return { hari_ini: hariIni, kemarin };
}

function isValidTanggalWib(tgl) {
  if (typeof tgl !== 'string') return false;
  const { hari_ini, kemarin } = getBatasTanggalWib();
  return tgl === hari_ini || tgl === kemarin;
}

module.exports = {
  getPool,
  ensureAuditColumn,
  getBatasTanggalWib,
  isValidTanggalWib,
};
