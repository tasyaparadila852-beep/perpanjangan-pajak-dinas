<?php
require 'koneksi.php'; wajib();
$no = (string)($_GET['no'] ?? '');
$d = q1("SELECT p.*, u.nama_unit, s.no_surat, pp.no_bukti, pp.nominal, pp.berlaku_sampai, pp.tgl_perpanjangan, pp.tgl_ttd, kb.nama AS nama_kabid, kb.nip AS nip_kabid FROM permohonan p JOIN unit_pemohon u ON u.id_unit=p.id_unit JOIN perpanjang_pajak pp ON pp.no_permohonan=p.no_permohonan LEFT JOIN karyawan kb ON kb.id_karyawan=pp.id_kabid LEFT JOIN surat_pengantar s ON s.no_permohonan=p.no_permohonan WHERE p.no_permohonan=? AND p.status='Sudah Diperpanjang'", 's', $no);
if (!$d || ($_SESSION['role'] === 'unit' && $d['id_unit'] !== $_SESSION['id'])) { http_response_code(404); die('Surat tidak ditemukan atau belum ditandatangani.'); }
catat('Buka surat perpanjangan STNK', $no);
awal_cetak('Surat Perpanjangan STNK ' . $d['no_permohonan']);
?>
<div class="bar no-print"><a class="btn secondary" href="javascript:history.back()">&laquo; Kembali</a><button class="btn" type="button" data-print>Cetak / Simpan PDF</button></div>
<article class="kertas">
  <?php kop_surat(); ?>
  <h2 class="judul-surat">SURAT PERPANJANGAN STNK</h2>
  <table class="data lebar">
    <tr><td>No. Permohonan</td><td>:</td><td><?= e($d['no_permohonan']) ?></td></tr>
    <tr><td>No. Surat Pengantar</td><td>:</td><td><?= e($d['no_surat'] ?? '-') ?></td></tr>
    <tr><td>Unit Pemakai</td><td>:</td><td><?= e($d['nama_unit']) ?></td></tr>
    <tr><td>No. Polisi</td><td>:</td><td><?= e($d['no_polisi']) ?></td></tr>
    <tr><td>Merk / Tahun</td><td>:</td><td><?= e($d['merk']) ?> / <?= e($d['tahun']) ?></td></tr>
    <tr><td>No. Rangka</td><td>:</td><td><?= e($d['no_rangka']) ?></td></tr>
    <tr><td>No. Mesin</td><td>:</td><td><?= e($d['no_mesin']) ?></td></tr>
    <tr><td>No. STNK Baru / Bukti</td><td>:</td><td><strong><?= e($d['no_bukti']) ?></strong></td></tr>
    <tr><td>Pajak Dibayar</td><td>:</td><td><?= e(rupiah($d['nominal'])) ?></td></tr>
    <tr><td>Berlaku Sampai</td><td>:</td><td><?= e(tgl_indo($d['berlaku_sampai'])) ?></td></tr>
  </table>
  <div class="ttd2">
    <div><?= e(KOTA_SURAT) ?>, <?= e(tgl_indo($d['tgl_ttd'])) ?><br><?= e(JABATAN_KABID) ?></div>
    <div class="ruang2"></div>
    <div><strong><u><?= e($d['nama_kabid'] ?? '-') ?></u></strong><?php if (!empty($d['nip_kabid'])): ?><br>NIP. <?= e($d['nip_kabid']) ?><?php endif; ?></div>
  </div>
  <p class="catatan-kaki">Surat ini diterbitkan melalui Sistem Permohonan Perpanjangan Pajak Kendaraan Dinas Pemerintah Kabupaten Kuningan. Simpan sebagai arsip kendaraan dinas.</p>
</article>
<?php akhir_cetak(); ?>
