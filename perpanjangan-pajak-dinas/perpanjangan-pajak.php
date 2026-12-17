<?php
require 'koneksi.php'; wajib('petugas');
$id = $_GET['id'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_cek();
    $no = (string)($_POST['no'] ?? '');
    $aksi = $_POST['aksi'] ?? '';
    $p = q1("SELECT no_permohonan,status FROM permohonan WHERE no_permohonan=?", 's', $no);
    if (!$p || $p['status'] !== 'Disetujui') {
        pesan('Permohonan tidak ditemukan atau sudah diproses.', 'err');
    } elseif ($aksi === 'proses') {
        $bukti = trim((string)($_POST['no_bukti'] ?? ''));
        $nom = preg_replace('/\D/', '', (string)($_POST['nominal'] ?? ''));
        $sd = DateTime::createFromFormat('Y-m-d', (string)($_POST['berlaku_sampai'] ?? ''));
        $err = [];
        if (!isset($_POST['cek1'])) $err[] = "Centang 'Surat Pengantar Sah' dulu.";
        if (!preg_match('/^[A-Za-z0-9\/\-\. ]{3,50}$/', $bukti)) $err[] = 'Nomor STNK baru / bukti wajib diisi (3-50 karakter).';
        if ($nom === '' || strlen($nom) > 12) $err[] = 'Nominal pajak wajib diisi (angka).';
        if (!$sd || $sd->format('Y-m-d') !== $_POST['berlaku_sampai']) $err[] = 'Masa berlaku pajak wajib diisi.';
        if ($err) { pesan(implode(' ', $err), 'err'); ke('perpanjangan-pajak.php?id=' . urlencode($no)); }
        $db->begin_transaction();
        $ok = ex("INSERT INTO perpanjang_pajak (no_permohonan,no_bukti,nominal,berlaku_sampai,tgl_perpanjangan,id_karyawan) VALUES (?,?,?,?,?,?)", 'ssssss', $no, $bukti, $nom, $sd->format('Y-m-d'), date('Y-m-d'), $_SESSION['id'])
            && ex("UPDATE permohonan SET status='Menunggu TTD Kabid', catatan=NULL WHERE no_permohonan=?", 's', $no);
        if ($ok) { $db->commit(); catat('Catat perpanjangan', "$no / $bukti"); pesan("Perpanjangan $no dicatat dan dikirim ke Kepala Bidang untuk ditandatangani."); }
        else { $db->rollback(); pesan('Gagal menyimpan perpanjangan.', 'err'); ke('perpanjangan-pajak.php?id=' . urlencode($no)); }
    } elseif ($aksi === 'tolak') {
        $cat = trim((string)($_POST['catatan'] ?? ''));
        if ($cat === '') { pesan('Isi alasan penolakan pada kolom catatan.', 'err'); ke('perpanjangan-pajak.php?id=' . urlencode($no)); }
        ex("UPDATE permohonan SET status='Ditolak', catatan=? WHERE no_permohonan=?", 'ss', mb_substr($cat, 0, 250), $no);
        catat('Tolak perpanjangan', "$no: $cat");
        pesan("Permohonan $no ditolak.");
    }
    ke('perpanjangan-pajak.php');
}

$q = trim($_GET['q'] ?? ''); $tampil = $_GET['tampil'] ?? 'antrean';
$where = $tampil === 'semua' ? "p.status IN ('Disetujui','Menunggu TTD Kabid','Sudah Diperpanjang')" : "p.status='Disetujui'"; $par = []; $tp = '';
if ($q !== '') { $where .= ' AND (p.no_permohonan LIKE ? OR p.no_polisi LIKE ? OR u.nama_unit LIKE ?)'; $par = ["%$q%", "%$q%", "%$q%"]; $tp = 'sss'; }
$tot = q1("SELECT COUNT(*) AS n FROM permohonan p JOIN unit_pemohon u ON u.id_unit=p.id_unit WHERE $where", $tp, ...$par)['n'] ?? 0;
[$h, $off, $per, $maks] = hal_info($tot);
$rows = qa("SELECT p.no_permohonan,p.no_polisi,p.status,u.nama_unit FROM permohonan p JOIN unit_pemohon u ON u.id_unit=p.id_unit WHERE $where ORDER BY p.jatuh_tempo ASC LIMIT $per OFFSET $off", $tp, ...$par);
$d = $id ? q1("SELECT p.*, u.nama_unit, s.no_surat, pp.no_bukti, pp.nominal, pp.berlaku_sampai, pp.tgl_perpanjangan FROM permohonan p JOIN unit_pemohon u ON u.id_unit=p.id_unit LEFT JOIN surat_pengantar s ON s.no_permohonan=p.no_permohonan LEFT JOIN perpanjang_pajak pp ON pp.no_permohonan=p.no_permohonan WHERE p.no_permohonan=?", 's', $id) : null;
awal('Perpanjangan Pajak');
?>
<div class="row">
  <div class="panel">
    <h3>Berkas Masuk</h3>
    <form method="get" class="filter">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari no. / no. polisi / unit">
      <select name="tampil"><option value="antrean"<?= $tampil !== 'semua' ? ' selected' : '' ?>>Belum dicatat</option><option value="semua"<?= $tampil === 'semua' ? ' selected' : '' ?>>Termasuk yang sudah</option></select>
      <button class="btn secondary" type="submit">Cari</button>
    </form>
    <table>
      <tr><th>No.</th><th>Unit Pemakai</th><th>No.Polisi</th><th>Status</th></tr>
      <?php if (!$rows) echo '<tr><td colspan="4"><i>Tidak ada berkas masuk.</i></td></tr>';
      foreach ($rows as $x) echo '<tr' . ($x['no_permohonan'] === $id ? ' class="pilih"' : '') . '><td><a href="?id=' . urlencode($x['no_permohonan']) . '&amp;' . e(http_build_query(array_diff_key($_GET, ['id' => 1]))) . '">' . e($x['no_permohonan']) . '</a></td><td>' . e($x['nama_unit']) . '</td><td>' . e($x['no_polisi']) . '</td><td>' . badge($x['status']) . '</td></tr>'; ?>
    </table>
    <?= nav_hal($h, $maks) ?>
  </div>

  <form method="post" class="panel">
    <?= csrf_field() ?>
    <h3>Catat Perpanjangan</h3>
    <input type="hidden" name="no" value="<?= $d ? e($d['no_permohonan']) : '' ?>">
    <?php if (!$d): ?><p class="muted">Pilih nomor permohonan pada tabel untuk mencatat perpanjangan pajaknya.</p>
    <?php else: ?>
      <p>No. Permohonan: <strong><?= e($d['no_permohonan']) ?></strong> <?= badge($d['status']) ?></p>
      <table class="rinci">
        <tr><th>Unit Pemakai</th><td><?= e($d['nama_unit']) ?></td></tr>
        <tr><th>Kendaraan</th><td><?= e($d['merk']) ?> (<?= e($d['tahun']) ?>) &middot; <?= e($d['no_polisi']) ?></td></tr>
        <tr><th>Jatuh Tempo Pajak</th><td><?= e(tgl_indo($d['jatuh_tempo'])) ?></td></tr>
        <tr><th>Surat Pengantar</th><td><?= e($d['no_surat'] ?? '-') ?> <?php if ($d['no_surat']): ?><a href="surat-pengantar.php?no=<?= urlencode($d['no_permohonan']) ?>">(lihat)</a><?php endif; ?></td></tr>
      </table>
      <label class="blok">Berkas terunggah</label><?= daftar_berkas($d['no_permohonan']) ?>
      <?php if ($d['status'] === 'Disetujui'): ?>
        <div class="cek"><label><input type="checkbox" name="cek1">Surat Pengantar Sah</label></div>
        <div class="grid">
          <div><label for="no_bukti">No. STNK Baru / Bukti</label><input type="text" id="no_bukti" name="no_bukti" maxlength="50" required></div>
          <div><label for="nominal">Pajak Dibayar (Rp)</label><input type="text" id="nominal" name="nominal" inputmode="numeric" placeholder="3500000" required></div>
          <div><label for="berlaku_sampai">Berlaku Sampai</label><input type="date" id="berlaku_sampai" name="berlaku_sampai" required></div>
        </div>
        <label class="blok" for="catatan">Catatan (wajib diisi jika ditolak)</label>
        <textarea id="catatan" name="catatan" rows="2" maxlength="250"></textarea>
        <button class="btn" type="submit" name="aksi" value="proses" data-konfirm="Catat perpanjangan ini dan kirim ke Kepala Bidang?">Catat &amp; Kirim ke Kepala Bidang</button>
        <button class="btn btn-danger" type="submit" name="aksi" value="tolak" data-konfirm="Tolak permohonan ini?">Tolak</button>
      <?php else: ?>
        <table class="rinci">
          <tr><th>No. STNK Baru / Bukti</th><td><?= e($d['no_bukti'] ?? '-') ?></td></tr>
          <tr><th>Pajak Dibayar</th><td><?= e(rupiah($d['nominal'] ?? 0)) ?></td></tr>
          <tr><th>Berlaku Sampai</th><td><?= e(tgl_indo($d['berlaku_sampai'] ?? null)) ?></td></tr>
          <tr><th>Tgl. Dicatat</th><td><?= e(tgl_indo($d['tgl_perpanjangan'] ?? null)) ?></td></tr>
        </table>
      <?php endif; ?>
    <?php endif; ?>
  </form>
</div>
<?php akhir(); ?>
