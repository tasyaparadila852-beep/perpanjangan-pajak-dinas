<?php
require 'koneksi.php'; wajib('petugas');
function tgl_valid($s) { $d = DateTime::createFromFormat('Y-m-d', (string)$s); return ($d && $d->format('Y-m-d') === $s) ? $s : ''; }
$dari = tgl_valid($_REQUEST['dari'] ?? ''); $sampai = tgl_valid($_REQUEST['sampai'] ?? '');
$where = "p.status='Sudah Diperpanjang'"; $par = []; $tp = '';
if ($dari !== '')   { $where .= ' AND pp.tgl_perpanjangan>=?'; $par[] = $dari; $tp .= 's'; }
if ($sampai !== '') { $where .= ' AND pp.tgl_perpanjangan<=?'; $par[] = $sampai; $tp .= 's'; }
$sql = "SELECT p.no_permohonan,p.no_polisi,p.status,u.nama_unit,pp.tgl_perpanjangan,pp.nominal,pp.no_bukti FROM permohonan p JOIN unit_pemohon u ON u.id_unit=p.id_unit JOIN perpanjang_pajak pp ON pp.no_permohonan=p.no_permohonan WHERE $where ORDER BY pp.tgl_perpanjangan, p.no_permohonan";
$semua = qa($sql, $tp, ...$par);
$periode = ($dari || $sampai) ? (($dari ? tgl_indo($dari) : 'awal') . ' s.d. ' . ($sampai ? tgl_indo($sampai) : 'sekarang')) : 'Semua periode';
$total = 0; $isi = "LAPORAN PERPANJANGAN PAJAK KENDARAAN DINAS\nPeriode : $periode\nDicetak : " . tgl_indo(date('Y-m-d')) . "\n\n";
foreach ($semua as $i => $r) { $total += (int)$r['nominal']; $isi .= ($i + 1) . '. ' . $r['no_permohonan'] . ' | ' . $r['nama_unit'] . ' | ' . $r['no_polisi'] . ' | ' . $r['tgl_perpanjangan'] . ' | ' . rupiah($r['nominal']) . "\n"; }
$isi .= "\nJumlah kendaraan diperpanjang : " . count($semua) . "\nTotal pajak dibayar : " . rupiah($total) . "\n";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_cek();
    if (($_POST['aksi'] ?? '') === 'arsip') {
        if (!$semua) { pesan('Tidak ada data untuk diarsipkan pada periode ini.', 'err'); ke('laporan-perpanjangan.php?' . http_build_query(['dari' => $dari, 'sampai' => $sampai])); }
        ex("INSERT INTO arsip_laporan (tgl_arsip,periode,jumlah,isi_laporan,dibuat_oleh) VALUES (?,?,?,?,?)", 'sssss', date('Y-m-d H:i:s'), $periode, (string)count($semua), $isi, $_SESSION['nama']);
        catat('Simpan arsip laporan', $periode);
        pesan('Laporan berhasil disimpan ke arsip.');
        ke('laporan-perpanjangan.php');
    }
}
$susun = ($_POST['aksi'] ?? '') === 'susun';
$tot = count($semua); [$h, $off, $per, $maks] = hal_info($tot); $baris = array_slice($semua, $off, $per);
$arsipId = (int)($_GET['arsip'] ?? 0); $lihat = $arsipId ? q1("SELECT * FROM arsip_laporan WHERE id_arsip=?", 's', (string)$arsipId) : null;
$daftarArsip = qa("SELECT id_arsip,tgl_arsip,periode,jumlah FROM arsip_laporan ORDER BY id_arsip DESC LIMIT 10");
awal('Laporan Perpanjangan');
?>
<form method="get" class="panel filter-atas no-print">
  <h3>Periode Laporan</h3>
  <div class="grid">
    <div><label for="dari">Dari tanggal</label><input type="date" id="dari" name="dari" value="<?= e($dari) ?>"></div>
    <div><label for="sampai">Sampai tanggal</label><input type="date" id="sampai" name="sampai" value="<?= e($sampai) ?>"></div>
  </div>
  <button class="btn secondary" type="submit">Terapkan Periode</button>
</form>

<form method="post" class="panel">
  <?= csrf_field() ?><input type="hidden" name="dari" value="<?= e($dari) ?>"><input type="hidden" name="sampai" value="<?= e($sampai) ?>">
  <h3>Daftar Laporan <small class="muted">(<?= e($periode) ?>)</small></h3>
  <table>
    <tr><th>No.</th><th>Unit Pemakai</th><th>No.Polisi</th><th>Tgl. Diproses</th><th>Pajak (Rp)</th></tr>
    <?php if (!$baris) echo '<tr><td colspan="5"><i>Belum ada kendaraan yang diperpanjang pada periode ini.</i></td></tr>';
    foreach ($baris as $r) echo '<tr><td>' . e($r['no_permohonan']) . '</td><td>' . e($r['nama_unit']) . '</td><td>' . e($r['no_polisi']) . '</td><td>' . e(tgl_indo($r['tgl_perpanjangan'])) . '</td><td>' . e(rupiah($r['nominal'])) . '</td></tr>'; ?>
  </table>
  <?= nav_hal($h, $maks) ?>
  <p class="stat">Total: <strong><?= $tot ?></strong> kendaraan &middot; <strong><?= e(rupiah($total)) ?></strong></p>
  <?php if ($susun): ?><pre class="laporan-teks"><?= e($isi) ?></pre><?php endif; ?>
  <div class="no-print">
    <button class="btn" type="submit" name="aksi" value="susun">Susun Laporan</button>
    <button class="btn secondary" type="button" data-print>Cetak</button>
    <button class="btn" type="submit" name="aksi" value="arsip">Simpan Arsip</button>
  </div>
</form>

<div class="panel no-print">
  <h3>Arsip Laporan Tersimpan</h3>
  <table>
    <tr><th>Tanggal</th><th>Periode</th><th>Jumlah</th><th></th></tr>
    <?php if (!$daftarArsip) echo '<tr><td colspan="4"><i>Belum ada arsip.</i></td></tr>';
    foreach ($daftarArsip as $a) echo '<tr><td>' . e(tgl_waktu($a['tgl_arsip'])) . '</td><td>' . e($a['periode']) . '</td><td>' . (int)$a['jumlah'] . '</td><td><a href="?arsip=' . (int)$a['id_arsip'] . '#arsip">Lihat</a></td></tr>'; ?>
  </table>
  <?php if ($lihat): ?><pre id="arsip" class="laporan-teks"><?= e($lihat['isi_laporan']) ?></pre><p class="muted">Diarsipkan oleh <?= e($lihat['dibuat_oleh']) ?> pada <?= e(tgl_waktu($lihat['tgl_arsip'])) ?>.</p><?php endif; ?>
</div>
<?php akhir(); ?>
