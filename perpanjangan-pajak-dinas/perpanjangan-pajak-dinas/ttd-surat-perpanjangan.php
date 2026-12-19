<?php
require 'koneksi.php'; wajib('kabid');
$id = $_GET['id'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_cek();
    $no = (string)($_POST['no'] ?? '');
    $aksi = $_POST['aksi'] ?? '';
    $p = q1("SELECT no_permohonan,status FROM permohonan WHERE no_permohonan=?", 's', $no);
    if (!$p || $p['status'] !== 'Menunggu TTD Kabid') {
        pesan('Permohonan tidak ditemukan atau sudah diproses.', 'err');
    } elseif ($aksi === 'setuju') {
        $db->begin_transaction();
        $ok = ex("UPDATE perpanjang_pajak SET id_kabid=?, tgl_ttd=? WHERE no_permohonan=?", 'sss', $_SESSION['id'], date('Y-m-d'), $no)
            && ex("UPDATE permohonan SET status='Sudah Diperpanjang', catatan=NULL WHERE no_permohonan=?", 's', $no);
        if ($ok) { $db->commit(); catat('Tanda tangan surat perpanjangan', $no); pesan("Surat Perpanjangan STNK $no telah ditandatangani dan siap dicetak."); }
        else { $db->rollback(); pesan('Gagal menyimpan tanda tangan. Silakan coba lagi.', 'err'); ke('ttd-surat-perpanjangan.php?id=' . urlencode($no)); }
    } elseif ($aksi === 'tolak') {
        $cat = trim((string)($_POST['catatan'] ?? ''));
        if ($cat === '') { pesan('Isi alasan penolakan pada kolom catatan.', 'err'); ke('ttd-surat-perpanjangan.php?id=' . urlencode($no)); }
        ex("UPDATE permohonan SET status='Ditolak', catatan=? WHERE no_permohonan=?", 'ss', mb_substr($cat, 0, 250), $no);
        catat('Tolak surat perpanjangan', "$no: $cat");
        pesan("Permohonan $no ditolak.");
    }
    ke('ttd-surat-perpanjangan.php');
}

$q = trim($_GET['q'] ?? ''); $tampil = $_GET['tampil'] ?? 'antrean';
$where = $tampil === 'semua' ? "p.status IN ('Menunggu TTD Kabid','Sudah Diperpanjang','Ditolak')" : "p.status='Menunggu TTD Kabid'"; $par = []; $tp = '';
if ($q !== '') { $where .= ' AND (p.no_permohonan LIKE ? OR p.no_polisi LIKE ? OR u.nama_unit LIKE ?)'; $par = ["%$q%", "%$q%", "%$q%"]; $tp = 'sss'; }
$tot = q1("SELECT COUNT(*) AS n FROM permohonan p JOIN unit_pemohon u ON u.id_unit=p.id_unit WHERE $where", $tp, ...$par)['n'] ?? 0;
[$h, $off, $per, $maks] = hal_info($tot);
$rows = qa("SELECT p.no_permohonan,p.no_polisi,p.status,u.nama_unit FROM permohonan p JOIN unit_pemohon u ON u.id_unit=p.id_unit WHERE $where ORDER BY p.tgl_permohonan DESC LIMIT $per OFFSET $off", $tp, ...$par);
$d = $id ? q1("SELECT p.*, u.nama_unit, pp.no_bukti, pp.nominal, pp.berlaku_sampai, pp.tgl_perpanjangan, pet.nama AS nama_petugas, s.no_surat FROM permohonan p JOIN unit_pemohon u ON u.id_unit=p.id_unit LEFT JOIN perpanjang_pajak pp ON pp.no_permohonan=p.no_permohonan LEFT JOIN karyawan pet ON pet.id_karyawan=pp.id_karyawan LEFT JOIN surat_pengantar s ON s.no_permohonan=p.no_permohonan WHERE p.no_permohonan=?", 's', $id) : null;
awal('Tanda Tangan Surat Perpanjangan');
?>
<div class="row">
  <div class="panel">
    <h3>Surat Menunggu Tanda Tangan</h3>
    <form method="get" class="filter">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari no. / no. polisi / unit">
      <select name="tampil"><option value="antrean"<?= $tampil !== 'semua' ? ' selected' : '' ?>>Menunggu tanda tangan</option><option value="semua"<?= $tampil === 'semua' ? ' selected' : '' ?>>Semua yang pernah diproses</option></select>
      <button class="btn secondary" type="submit">Cari</button>
    </form>
    <table>
      <tr><th>No.</th><th>Unit Pemakai</th><th>No.Polisi</th><th>Status</th></tr>
      <?php if (!$rows) echo '<tr><td colspan="4"><i>Tidak ada surat yang menunggu.</i></td></tr>';
      foreach ($rows as $x) echo '<tr' . ($x['no_permohonan'] === $id ? ' class="pilih"' : '') . '><td><a href="?id=' . urlencode($x['no_permohonan']) . '&amp;' . e(http_build_query(array_diff_key($_GET, ['id' => 1]))) . '">' . e($x['no_permohonan']) . '</a></td><td>' . e($x['nama_unit']) . '</td><td>' . e($x['no_polisi']) . '</td><td>' . badge($x['status']) . '</td></tr>'; ?>
    </table>
    <?= nav_hal($h, $maks) ?>
  </div>

  <form method="post" class="panel">
    <?= csrf_field() ?>
    <h3>Detail &amp; Tanda Tangan</h3>
    <input type="hidden" name="no" value="<?= $d ? e($d['no_permohonan']) : '' ?>">
    <?php if (!$d): ?><p class="muted">Pilih nomor permohonan pada tabel untuk memeriksa dan menandatangani surat perpanjangan STNK.</p>
    <?php else: ?>
      <p>No. Permohonan: <strong><?= e($d['no_permohonan']) ?></strong> <?= badge($d['status']) ?></p>
      <table class="rinci">
        <tr><th>Unit Pemakai</th><td><?= e($d['nama_unit']) ?></td></tr>
        <tr><th>Kendaraan</th><td><?= e($d['merk']) ?> (<?= e($d['tahun']) ?>) &middot; <?= e($d['no_polisi']) ?></td></tr>
        <tr><th>No. Surat Pengantar</th><td><?= e($d['no_surat'] ?? '-') ?></td></tr>
        <tr><th>No. STNK Baru / Bukti</th><td><?= e($d['no_bukti'] ?? '-') ?></td></tr>
        <tr><th>Pajak Dibayar</th><td><?= e(rupiah($d['nominal'] ?? 0)) ?></td></tr>
        <tr><th>Berlaku Sampai</th><td><?= e(tgl_indo($d['berlaku_sampai'] ?? null)) ?></td></tr>
        <tr><th>Dicatat oleh</th><td><?= e($d['nama_petugas'] ?? '-') ?></td></tr>
      </table>
      <?php if ($d['status'] === 'Menunggu TTD Kabid'): ?>
        <label class="blok" for="catatan">Catatan (wajib diisi jika ditolak)</label>
        <textarea id="catatan" name="catatan" rows="2" maxlength="250"></textarea>
        <button class="btn" type="submit" name="aksi" value="setuju" data-konfirm="Tandatangani surat perpanjangan STNK ini?">Setuju &amp; Tanda Tangan</button>
        <button class="btn btn-danger" type="submit" name="aksi" value="tolak" data-konfirm="Tolak permohonan ini?">Tolak</button>
      <?php elseif ($d['status'] === 'Sudah Diperpanjang'): ?>
        <a class="btn" href="bukti-perpanjangan.php?no=<?= urlencode($d['no_permohonan']) ?>">Lihat / Cetak Surat Perpanjangan STNK</a>
      <?php endif; ?>
    <?php endif; ?>
  </form>
</div>
<?php akhir(); ?>
