<?php
require 'koneksi.php'; wajib('petugas');
$id = $_GET['id'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_cek();
    $no = (string)($_POST['no'] ?? '');
    $p = q1("SELECT no_permohonan,status FROM permohonan WHERE no_permohonan=?", 's', $no);
    $aksi = $_POST['aksi'] ?? '';
    if (!$p || $p['status'] !== 'Menunggu') {
        pesan('Permohonan tidak ditemukan atau sudah diproses.', 'err');
    } elseif ($aksi === 'kembalikan') {
        $cat = trim((string)($_POST['catatan'] ?? ''));
        if ($cat === '') { pesan('Isi alasan pengembalian berkas pada kolom catatan.', 'err'); ke('verifikasi-berkas.php?id=' . urlencode($no)); }
        ex("UPDATE permohonan SET status='Dikembalikan', catatan=? WHERE no_permohonan=?", 'ss', mb_substr($cat, 0, 250), $no);
        catat('Kembalikan berkas', "$no: " . $cat);
        pesan("Berkas $no dikembalikan ke unit pemohon.");
    } elseif ($aksi === 'simpan') {
        if (!isset($_POST['cek1'], $_POST['cek2'])) { pesan("Centang 'Berkas Lengkap' dan 'Data Kendaraan Sesuai' dulu, atau klik Kembalikan Berkas.", 'err'); ke('verifikasi-berkas.php?id=' . urlencode($no)); }
        if (jumlah_berkas($no) < 1) { pesan('Permohonan ini belum memiliki berkas, tidak dapat diverifikasi.', 'err'); ke('verifikasi-berkas.php?id=' . urlencode($no)); }
        $ket = trim((string)($_POST['catatan'] ?? '')) ?: 'Berkas lengkap & data sesuai';
        $db->begin_transaction();
        $ok = ex("INSERT INTO verifikasi (no_permohonan,petugas,tgl_verifikasi,hasil_verifikasi,keterangan,id_karyawan) VALUES (?,?,?,'Terverifikasi',?,?)", 'sssss', $no, $_SESSION['nama'], date('Y-m-d'), mb_substr($ket, 0, 250), $_SESSION['id'])
            && ex("UPDATE permohonan SET status='Terverifikasi', catatan=NULL WHERE no_permohonan=?", 's', $no);
        if ($ok) { $db->commit(); catat('Verifikasi berkas', $no); pesan("Hasil verifikasi $no disimpan (Terverifikasi). Menunggu validasi Kepala Subbidang."); }
        else { $db->rollback(); pesan('Gagal menyimpan hasil verifikasi.', 'err'); }
    }
    ke('verifikasi-berkas.php');
}

$q = trim($_GET['q'] ?? ''); $st = $_GET['status'] ?? '';
$where = '1=1'; $par = []; $tp = '';
if ($q !== '') { $where .= ' AND (p.no_permohonan LIKE ? OR p.no_polisi LIKE ? OR u.nama_unit LIKE ?)'; $par = ["%$q%", "%$q%", "%$q%"]; $tp = 'sss'; }
if ($st !== '') { $where .= ' AND p.status=?'; $par[] = $st; $tp .= 's'; }
$tot = q1("SELECT COUNT(*) AS n FROM permohonan p JOIN unit_pemohon u ON u.id_unit=p.id_unit WHERE $where", $tp, ...$par)['n'] ?? 0;
[$h, $off, $per, $maks] = hal_info($tot);
$rows = qa("SELECT p.no_permohonan,p.no_polisi,p.status,u.nama_unit FROM permohonan p JOIN unit_pemohon u ON u.id_unit=p.id_unit WHERE $where ORDER BY CASE WHEN p.status='Menunggu' THEN 0 ELSE 1 END, p.tgl_permohonan DESC LIMIT $per OFFSET $off", $tp, ...$par);
$d = $id ? q1("SELECT p.*, u.nama_unit FROM permohonan p JOIN unit_pemohon u ON u.id_unit=p.id_unit WHERE p.no_permohonan=?", 's', $id) : null;
$STATUS = ['Menunggu','Terverifikasi','Dikembalikan','Disetujui','Ditolak','Menunggu TTD Kabid','Sudah Diperpanjang'];
awal('Verifikasi Berkas');
?>
<div class="row">
  <div class="panel">
    <h3>Permohonan Masuk</h3>
    <form method="get" class="filter">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari no. / no. polisi / unit">
      <select name="status"><option value="">Semua status</option><?php foreach ($STATUS as $s) echo '<option' . ($st === $s ? ' selected' : '') . '>' . e($s) . '</option>'; ?></select>
      <button class="btn secondary" type="submit">Cari</button>
    </form>
    <table>
      <tr><th>No.</th><th>Unit Pemakai</th><th>No.Polisi</th><th>Status</th></tr>
      <?php if (!$rows) echo '<tr><td colspan="4"><i>Tidak ada permohonan.</i></td></tr>';
      foreach ($rows as $x) {
        echo '<tr' . ($x['no_permohonan'] === $id ? ' class="pilih"' : '') . '><td><a href="?id=' . urlencode($x['no_permohonan']) . '&amp;' . e(http_build_query(array_diff_key($_GET, ['id' => 1]))) . '">' . e($x['no_permohonan']) . '</a></td><td>' . e($x['nama_unit']) . '</td><td>' . e($x['no_polisi']) . '</td><td>' . badge($x['status']) . '</td></tr>';
      } ?>
    </table>
    <?= nav_hal($h, $maks) ?>
    <p class="hint">Klik nomor permohonan untuk memeriksa berkasnya.</p>
  </div>

  <form method="post" class="panel">
    <?= csrf_field() ?>
    <h3>Detail &amp; Verifikasi</h3>
    <p>Sedang dikerjakan: <strong><?= $d ? e($d['no_permohonan']) : '-' ?></strong> <?= $d ? badge($d['status']) : '' ?></p>
    <input type="hidden" name="no" value="<?= $d ? e($d['no_permohonan']) : '' ?>">
    <div class="grid">
      <div><label>Unit Pemakai</label><input type="text" value="<?= e($d['nama_unit'] ?? '') ?>" readonly></div>
      <div><label>No.Polisi</label><input type="text" value="<?= e($d['no_polisi'] ?? '') ?>" readonly></div>
      <div><label>Merk</label><input type="text" value="<?= e($d['merk'] ?? '') ?>" readonly></div>
      <div><label>Tahun</label><input type="text" value="<?= e($d['tahun'] ?? '') ?>" readonly></div>
      <div><label>No.Rangka</label><input type="text" value="<?= e($d['no_rangka'] ?? '') ?>" readonly></div>
      <div><label>No.Mesin</label><input type="text" value="<?= e($d['no_mesin'] ?? '') ?>" readonly></div>
      <div><label>Jatuh Tempo Pajak</label><input type="text" value="<?= $d ? e(tgl_indo($d['jatuh_tempo'])) : '' ?>" readonly></div>
    </div>
    <?php if ($d): ?>
      <label class="blok">Berkas terunggah</label><?= daftar_berkas($d['no_permohonan']) ?>
    <?php endif; ?>
    <div class="cek"><label><input type="checkbox" name="cek1">Berkas Lengkap</label></div>
    <div class="cek"><label><input type="checkbox" name="cek2">Data Kendaraan Sesuai</label></div>
    <label class="blok" for="catatan">Catatan (wajib diisi jika berkas dikembalikan)</label>
    <textarea id="catatan" name="catatan" rows="2" maxlength="250" placeholder="Contoh: Foto STNK buram, mohon unggah ulang."></textarea>
    <?php $aktif = ($d && $d['status'] === 'Menunggu') ? '' : 'disabled'; ?>
    <button class="btn" type="submit" name="aksi" value="simpan" <?= $aktif ?>>Simpan Hasil Verifikasi</button>
    <button class="btn btn-danger" type="submit" name="aksi" value="kembalikan" data-konfirm="Kembalikan berkas ini ke unit pemohon?" <?= $aktif ?>>Kembalikan Berkas</button>
  </form>
</div>
<?php akhir(); ?>
