<?php
require 'koneksi.php'; wajib();
$no = (string)($_GET['no'] ?? '');
$d = q1("SELECT p.*, u.nama_unit, s.no_surat, s.tgl_surat, s.nama_ttd, s.nip_ttd FROM permohonan p JOIN unit_pemohon u ON u.id_unit=p.id_unit JOIN surat_pengantar s ON s.no_permohonan=p.no_permohonan WHERE p.no_permohonan=? AND p.status IN ('Disetujui','Sudah Diperpanjang')", 's', $no);
if (!$d || ($_SESSION['role'] === 'unit' && $d['id_unit'] !== $_SESSION['id'])) { http_response_code(404); die('Surat pengantar tidak ditemukan atau belum disetujui.'); }
catat('Buka surat pengantar', $no);
awal_cetak('Surat Pengantar ' . $d['no_surat']);
?>
<div class="bar no-print"><a class="btn secondary" href="javascript:history.back()">&laquo; Kembali</a><button class="btn" type="button" data-print>Cetak / Simpan PDF</button></div>
<article class="kertas">
  <div class="kop2">
    <img src="logo-kuningan.jpg" alt="Logo Kabupaten Kuningan">
    <div>
      <div class="k-besar"><?= e(UNIT_KERJA) ?></div>
      <div class="k-kecil"><?= e(ALAMAT_INSTANSI) ?></div>
    </div>
  </div>

  <div class="blok-atas">
    <div class="perihal">Perihal : <strong>Perpanjangan STNK</strong></div>
    <div class="tujuan-kanan">
      <?= e(KOTA_SURAT) ?>, <?= e(tgl_indo($d['tgl_surat'])) ?><br><br>
      Yth. <strong><?= e(TUJUAN_SURAT) ?></strong><br>
      <?= e(TUJUAN_UB) ?><br>
      di<br>
      <span class="indent">Kuningan</span>
    </div>
  </div>

  <h2 class="judul-surat">SURAT PENGANTAR</h2>
  <p class="tengah">Nomor : <?= e($d['no_surat']) ?></p>

  <table class="tabel-kendaraan">
    <tr><th>No</th><th>Merk/Type</th><th>Tahun</th><th>Nomor Rangka</th><th>Nomor Mesin</th><th>Nomor Polisi</th></tr>
    <tr><td>1</td><td><?= e($d['merk']) ?></td><td><?= e($d['tahun']) ?></td><td><?= e($d['no_rangka']) ?></td><td><?= e($d['no_mesin']) ?></td><td><?= e($d['no_polisi']) ?></td></tr>
  </table>

  <p class="rata">Menerangkan bahwa kendaraan tersebut di atas adalah benar Kendaraan Dinas Jabatan atau Operasional Pemerintah Daerah Kabupaten Kuningan yang dipergunakan pada <strong><?= e($d['nama_unit']) ?></strong>.</p>

  <div class="ttd2">
    <div><?= e(JABATAN_TTD) ?><br><?= e(UNIT_KERJA_TTD) ?><br>Kabupaten Kuningan</div>
    <div class="ruang2"></div>
    <div><strong><u><?= e($d['nama_ttd']) ?></u></strong><?php if ($d['nip_ttd']): ?><br>NIP. <?= e($d['nip_ttd']) ?><?php endif; ?></div>
  </div>
</article>
<?php akhir_cetak(); ?>
