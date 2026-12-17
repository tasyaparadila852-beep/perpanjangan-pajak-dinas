<?php
require 'koneksi.php'; wajib('admin');
$TABEL = ['unit_pemohon','karyawan','kendaraan','permohonan','berkas','verifikasi','surat_pengantar','perpanjang_pajak','arsip_laporan','log_aktivitas'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_cek();
    catat('Unduh cadangan data');
    $nama = 'cadangan-pajak-dinas-' . date('Ymd-His') . '.sql';
    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $nama . '"');
    header('Cache-Control: no-store');
    echo "-- Cadangan data Sistem Pajak Kendaraan Dinas - " . date('Y-m-d H:i:s') . "\n-- Pulihkan dengan Import di phpMyAdmin pada database db_perpanjangan_pajak (struktur dari database.sql harus sudah ada).\n-- Berkas unggahan ada di folder uploads/ dan harus dicadangkan terpisah.\nSET FOREIGN_KEY_CHECKS=0;\n";
    foreach ($TABEL as $t) {
        $rows = qa("SELECT * FROM `$t`");
        echo "\n-- $t (" . count($rows) . " baris)\nDELETE FROM `$t`;\n";
        foreach ($rows as $r) {
            $kol = implode(',', array_map(fn($c) => "`$c`", array_keys($r)));
            $val = implode(',', array_map(fn($v) => $v === null ? 'NULL' : "'" . $db->real_escape_string((string)$v) . "'", array_values($r)));
            echo "INSERT INTO `$t` ($kol) VALUES ($val);\n";
        }
    }
    echo "\nSET FOREIGN_KEY_CHECKS=1;\n";
    exit;
}
$jml = [];
foreach ($TABEL as $t) $jml[$t] = (int)(q1("SELECT COUNT(*) AS n FROM `$t`")['n'] ?? 0);
awal('Cadangan Data');
?>
<form method="post" class="panel form-lebar">
  <?= csrf_field() ?>
  <h3>Unduh Cadangan Database</h3>
  <p>Menghasilkan file <strong>.sql</strong> berisi seluruh data aplikasi (akun, permohonan, surat, bukti, arsip, dan log).</p>
  <ul class="berkas">
    <li>Lakukan secara berkala (misalnya tiap minggu) dan simpan di tempat terpisah dari server.</li>
    <li>Berkas unggahan (STNK dll.) tersimpan di folder <strong>uploads/</strong> dan harus disalin terpisah.</li>
    <li>Kata sandi tersimpan ter-hash di dalam cadangan; jaga file ini seperti dokumen rahasia.</li>
  </ul>
  <table class="rinci"><?php foreach ($jml as $t => $n) echo '<tr><th>' . e($t) . '</th><td>' . $n . ' baris</td></tr>'; ?></table>
  <button class="btn" type="submit">Unduh Cadangan (.sql)</button>
</form>
<?php akhir(); ?>
