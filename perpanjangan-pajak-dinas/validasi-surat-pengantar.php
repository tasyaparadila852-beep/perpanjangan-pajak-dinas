<?php
require 'koneksi.php'; wajib('kasubbid');
$id = $_GET['id'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_cek();
    $no = (string)($_POST['no'] ?? '');
    $aksi = $_POST['aksi'] ?? '';
    $p = q1("SELECT no_permohonan,status FROM permohonan WHERE no_permohonan=?", 's', $no);
    if (!$p || $p['status'] !== 'Terverifikasi') {
        pesan('Permohonan tidak ditemukan atau sudah diproses.', 'err');
    } elseif ($aksi === 'setuju') {
        $kar = q1("SELECT nama, nip FROM karyawan WHERE id_karyawan=?", 's', $_SESSION['id']);
        $tahun = (int)date('Y'); $nomor = null;
        $db->begin_transaction();
        $ok = false;
        for ($i = 0; $i < 5 && !$ok; $i++) {
            $last = q1("SELECT MAX(urut) AS m FROM surat_pengantar");
            $urut = max(NOMOR_URUT_AWAL, ((int)($last['m'] ?? 0)) + 1);
            $nomor = sprintf(NOMOR_SURAT_FORMAT, $urut);
            $ok = ex("INSERT INTO surat_pengantar (no_permohonan,no_surat,tahun,urut,tgl_surat,id_karyawan,nama_ttd,nip_ttd) VALUES (?,?,?,?,?,?,?,?)",
                     'ssssssss', $no, $nomor, (string)$tahun, (string)$urut, date('Y-m-d'), $_SESSION['id'], $kar['nama'] ?? $_SESSION['nama'], $kar['nip'] ?? null);
        }
        $ok = $ok
            && ex("UPDATE verifikasi SET hasil_verifikasi='Disetujui', keterangan=? WHERE no_permohonan=?", 'ss', 'Ditandatangani oleh ' . $_SESSION['nama'], $no)
            && ex("UPDATE permohonan SET status='Disetujui', catatan=NULL WHERE no_permohonan=?", 's', $no);
        if ($ok) { $db->commit(); catat('Setujui surat pengantar', "$no / $nomor"); pesan("Surat pengantar $no disetujui dengan nomor $nomor."); }
        else { $db->rollback(); pesan('Gagal menyimpan persetujuan. Silakan coba lagi.', 'err'); ke('validasi-surat-pengantar.php?id=' . urlencode($no)); }
    } elseif ($aksi === 'tolak') {
        $cat = trim((string)($_POST['catatan'] ?? ''));
        if ($cat === '') { pesan('Isi alasan penolakan pada kolom catatan.', 'err'); ke('validasi-surat-pengantar.php?id=' . urlencode($no)); }
        ex("UPDATE verifikasi SET hasil_verifikasi='Ditolak', keterangan=? WHERE no_permohonan=?", 'ss', 'Ditolak Kepala Sub Bidang', $no);
        ex("UPDATE permohonan SET status='Ditolak', catatan=? WHERE no_permohonan=?", 'ss', mb_substr($cat, 0, 250), $no);
        catat('Tolak surat pengantar', "$no: $cat");
        pesan("Permohonan $no ditolak.");
    }
    ke('validasi-surat-pengantar.php');
}

$q = trim($_GET['q'] ?? ''); $tampil = $_GET['tampil'] ?? 'antrean';
$where = $tampil === 'semua' ? "p.status IN ('Terverifikasi','Disetujui','Ditolak','Sudah Diperpanjang')" : "p.status='Terverifikasi'"; $par = []; $tp = '';
if ($q !== '') { $where .= ' AND (p.no_permohonan LIKE ? OR p.no_polisi LIKE ? OR u.nama_unit LIKE ?)'; $par = ["%$q%", "%$q%", "%$q%"]; $tp = 'sss'; }
$tot = q1("SELECT COUNT(*) AS n FROM permohonan p JOIN unit_pemohon u ON u.id_unit=p.id_unit WHERE $where", $tp, ...$par)['n'] ?? 0;
[$h, $off, $per, $maks] = hal_info($tot);
$rows = qa("SELECT p.no_permohonan,p.no_polisi,p.status,u.nama_unit FROM permohonan p JOIN unit_pemohon u ON u.id_unit=p.id_unit WHERE $where ORDER BY p.tgl_permohonan DESC LIMIT $per OFFSET $off", $tp, ...$par);
$d = $id ? q1("SELECT p.*, u.nama_unit, v.petugas, v.tgl_verifikasi, s.no_surat FROM permohonan p JOIN unit_pemohon u ON u.id_unit=p.id_unit LEFT JOIN verifikasi v ON v.no_permohonan=p.no_permohonan LEFT JOIN surat_pengantar s ON s.no_permohonan=p.no_permohonan WHERE p.no_permohonan=?", 's', $id) : null;
awal('Validasi Surat Pengantar');
?>
<div class="row">
  <div class="panel">
    <h3>Surat Menunggu Validasi</h3>
    <form method="get" class="filter">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari no. / no. polisi / unit">
      <select name="tampil"><option value="antrean"<?= $tampil !== 'semua' ? ' selected' : '' ?>>Menunggu validasi</option><option value="semua"<?= $tampil === 'semua' ? ' selected' : '' ?>>Semua yang pernah diverifikasi</option></select>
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
    <h3>Detail Permohonan</h3>
    <input type="hidden" name="no" value="<?= $d ? e($d['no_permohonan']) : '' ?>">
    <?php if (!$d): ?><p class="muted">Pilih nomor permohonan pada tabel untuk memeriksa dan menandatangani surat pengantarnya.</p>
    <?php else: ?>
      <p>No. Permohonan: <strong><?= e($d['no_permohonan']) ?></strong> <?= badge($d['status']) ?></p>
      <table class="rinci">
        <tr><th>Unit Pemakai</th><td><?= e($d['nama_unit']) ?></td></tr>
        <tr><th>Kendaraan</th><td><?= e($d['merk']) ?> (<?= e($d['tahun']) ?>)</td></tr>
        <tr><th>No. Polisi</th><td><?= e($d['no_polisi']) ?></td></tr>
        <tr><th>Jatuh Tempo Pajak</th><td><?= e(tgl_indo($d['jatuh_tempo'])) ?></td></tr>
        <tr><th>Diverifikasi</th><td><?= e($d['petugas'] ?? '-') ?>, <?= e(tgl_indo($d['tgl_verifikasi'] ?? null)) ?></td></tr>
        <?php if ($d['no_surat']): ?><tr><th>No. Surat</th><td><?= e($d['no_surat']) ?></td></tr><?php endif; ?>
      </table>
      <label class="blok">Berkas terunggah</label><?= daftar_berkas($d['no_permohonan']) ?>
      <?php if ($d['status'] === 'Terverifikasi'): ?>
        <p class="hint">Nomor surat akan dibuat otomatis saat disetujui. Surat dapat dicetak setelah itu.</p>
        <label class="blok" for="catatan">Catatan (wajib diisi jika ditolak)</label>
        <textarea id="catatan" name="catatan" rows="2" maxlength="250"></textarea>
        <button class="btn" type="submit" name="aksi" value="setuju" data-konfirm="Setujui dan tandatangani surat pengantar ini?">Setuju &amp; Tanda Tangan</button>
        <button class="btn btn-danger" type="submit" name="aksi" value="tolak" data-konfirm="Tolak permohonan ini?">Tolak</button>
      <?php elseif ($d['no_surat']): ?>
        <a class="btn" href="surat-pengantar.php?no=<?= urlencode($d['no_permohonan']) ?>">Lihat / Cetak Surat Pengantar</a>
      <?php endif; ?>
    <?php endif; ?>
  </form>
</div>
<?php akhir(); ?>
