<?php
require 'koneksi.php'; wajib('unit');
$STATUS = ['Menunggu','Terverifikasi','Dikembalikan','Disetujui','Menunggu TTD Kabid','Ditolak','Sudah Diperpanjang'];
$daftarKendaraan = qa("SELECT id_kendaraan,no_polisi,merk,tahun,no_rangka,no_mesin FROM kendaraan WHERE id_unit=? AND aktif=1 ORDER BY no_polisi", 's', $_SESSION['id']);
$isi = ['id_kendaraan'=>'','no_polisi'=>'','merk'=>'','tahun'=>'','no_rangka'=>'','no_mesin'=>'','jatuh_tempo'=>''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_cek();
    $pilih = null;
    $idk = trim((string)($_POST['id_kendaraan'] ?? ''));
    foreach ($daftarKendaraan as $x) if ($x['id_kendaraan'] === $idk) $pilih = $x;
    $jt0 = trim((string)($_POST['jatuh_tempo'] ?? ''));
    $err = [];
    if (!$pilih) $err[] = 'Pilih kendaraan dari daftar kendaraan unit Anda.';
    $jt = DateTime::createFromFormat('Y-m-d', $jt0);
    if (!$jt || $jt->format('Y-m-d') !== $jt0) $err[] = 'Tanggal jatuh tempo pajak wajib diisi.';
    if ($pilih) {
        $isi = ['id_kendaraan'=>$pilih['id_kendaraan'],'no_polisi'=>$pilih['no_polisi'],'merk'=>$pilih['merk'],'tahun'=>$pilih['tahun'],'no_rangka'=>$pilih['no_rangka'],'no_mesin'=>$pilih['no_mesin'],'jatuh_tempo'=>$jt0];
        $aktif = q1("SELECT no_permohonan FROM permohonan WHERE no_polisi=? AND status IN ('Menunggu','Terverifikasi','Dikembalikan','Disetujui','Menunggu TTD Kabid')", 's', $isi['no_polisi']);
        if ($aktif) $err[] = 'Kendaraan ini masih memiliki permohonan yang berjalan (' . $aktif['no_permohonan'] . ').';
    } else {
        $isi['jatuh_tempo'] = $jt0;
    }

    $berkas = [];
    if (!$err) {
        foreach ([['stnk', 'STNK', true], ['pendukung', 'Pendukung', false]] as [$f, $jenis, $wajibFile]) {
            $ada = isset($_FILES[$f]) && $_FILES[$f]['error'] !== UPLOAD_ERR_NO_FILE;
            if (!$ada) { if ($wajibFile) $err[] = 'Berkas STNK wajib diunggah.'; continue; }
            [$ok, $hasil] = simpan_upload($_FILES[$f], $jenis);
            if ($ok) $berkas[] = $hasil; else $err[] = $hasil;
        }
    }
    if (!$err) {
        $tahun = date('Y'); $no = null;
        $db->begin_transaction();
        for ($i = 0; $i < 5 && !$no; $i++) {
            $last = q1("SELECT no_permohonan FROM permohonan WHERE no_permohonan LIKE ? ORDER BY no_permohonan DESC LIMIT 1", 's', "PMH-$tahun-%");
            $n = $last ? ((int)substr($last['no_permohonan'], -4)) + 1 : 1;
            $coba = sprintf('PMH-%s-%04d', $tahun, $n);
            if (ex("INSERT INTO permohonan (no_permohonan,id_unit,id_kendaraan,merk,tahun,no_rangka,no_mesin,no_polisi,jatuh_tempo,tgl_permohonan,status) VALUES (?,?,?,?,?,?,?,?,?,?,'Menunggu')",
                   'ssssssssss', $coba, $_SESSION['id'], $isi['id_kendaraan'], $isi['merk'], $isi['tahun'], $isi['no_rangka'], $isi['no_mesin'], $isi['no_polisi'], $isi['jatuh_tempo'], date('Y-m-d H:i:s'))) $no = $coba;
        }
        $simpanOk = (bool)$no;
        if ($no) foreach ($berkas as $b) {
            if (!ex("INSERT INTO berkas (no_permohonan,jenis,nama_asli,nama_file,tipe,ukuran,tgl_upload) VALUES (?,?,?,?,?,?,?)", 'sssssss',
                    $no, $b['jenis'], $b['nama_asli'], $b['nama_file'], $b['tipe'], $b['ukuran'], date('Y-m-d H:i:s'))) { $simpanOk = false; break; }
        }
        if ($simpanOk) {
            $db->commit();
            catat('Ajukan permohonan', "$no / {$isi['no_polisi']}");
            pesan("Permohonan $no berhasil dikirim. Pantau statusnya pada tabel riwayat.");
            ke('pengajuan-perpanjangan.php');
        }
        $db->rollback();
        foreach ($berkas as $b) @unlink(__DIR__ . '/uploads/' . $b['nama_file']);
        $err[] = 'Permohonan gagal disimpan. Silakan coba lagi.';
    } else {
        foreach ($berkas as $b) @unlink(__DIR__ . '/uploads/' . $b['nama_file']);
    }
    pesan(implode(' ', $err), 'err');
}

$q = trim($_GET['q'] ?? ''); $st = $_GET['status'] ?? '';
$where = 'id_unit=?'; $par = [$_SESSION['id']]; $tp = 's';
if ($q !== '') { $where .= ' AND (no_permohonan LIKE ? OR no_polisi LIKE ? OR merk LIKE ?)'; $par = array_merge($par, ["%$q%", "%$q%", "%$q%"]); $tp .= 'sss'; }
if ($st !== '') { $where .= ' AND status=?'; $par[] = $st; $tp .= 's'; }
$tot = q1("SELECT COUNT(*) AS n FROM permohonan WHERE $where", $tp, ...$par)['n'] ?? 0;
[$h, $off, $per, $maks] = hal_info($tot);
$rows = qa("SELECT no_permohonan,no_polisi,merk,status,catatan,tgl_permohonan,jatuh_tempo FROM permohonan WHERE $where ORDER BY tgl_permohonan DESC, no_permohonan DESC LIMIT $per OFFSET $off", $tp, ...$par);
awal('Pengajuan Perpanjangan');
?>
<form method="post" class="panel" enctype="multipart/form-data" autocomplete="off">
  <?= csrf_field() ?>
  <h3>Form Pengajuan Perpanjangan Pajak</h3>
  <div class="grid">
    <div><label>Unit Pemakai</label>
	<select name="unit_pemakai" class="Form-control" required>
		<option value="">-- pilih Pemakai --</option>
		<option value="Dinas Pendidikan">Dinas Pendidikan</option> 
		<option value="Kecamatan Cilimus">Kecamatan Cilimus</option>
		<option value="Dinas Perhubungan">Dinas Perhubungan</option>
		<option value="Dinas Petanian">Dinas Pertanian</option>
	</select>
	</div>
    <div><label for="id_kendaraan">No. Polisi (pilih dari daftar)</label>
      <select id="id_kendaraan" name="id_kendaraan" required>
        <option value="">-- pilih kendaraan --</option>
		<option value="E 9980 Y"></option>
				
        <?php foreach ($daftarKendaraan as $x): ?>
          <option value="<?= e($x['id_kendaraan']) ?>" data-merk="<?= e($x['merk']) ?>" data-tahun="<?= e($x['tahun']) ?>" data-no_rangka="<?= e($x['no_rangka']) ?>" data-no_mesin="<?= e($x['no_mesin']) ?>"<?= $isi['id_kendaraan'] === $x['id_kendaraan'] ? ' selected' : '' ?>><?= e($x['no_polisi']) ?></option>
        <?php endforeach; ?>
      </select>
      <?php if (!$daftarKendaraan): ?><small class="muted">Belum ada data kendaraan untuk unit Anda. Hubungi administrator.</small><?php endif; ?>
    </div>
    <div><label for="merk">Merk / Tipe</label>
	<select name="merk / Tipe" class="Form-control" required>
		<option value="">-- pilih Merk / Tipe --</option>
		<option value="Toyota - Avanza">Toyota - Avanza</option> 
		<option value="Toyota - Innova">Toyota - Innova</option>
		<option value="Honda - Brio">Honda - Brio</option>
		<option value="Mitsubishi- Pajero">Mitsubishi - Pajero</option>
		<option value="Suzuki - Ertiga">Suzuki - Ertiga</option>
	</select>
	</div>
    <div><label for="tahun">Tahun</label><input type="text" id="tahun" value="<?= e($isi['tahun']) ?>" readonly></div>
    <div><label for="no_rangka">No. Rangka</label>
	<input type="text" class="form-control" id="no_rangka" name="no_rangka" placeholder="Masukkan nomor rangka"></div>
	
    <div><label for="no_mesin">No. Mesin</label>
	<input type="text" class="form-control" id="no_mesin" name="no_mesin" placeholder="Masukkan nomor mesin"></div>
    <div><label for="jatuh_tempo">Jatuh Tempo Pajak</label><input type="date" id="jatuh_tempo" name="jatuh_tempo" value="<?= e($isi['jatuh_tempo']) ?>" required></div>
    <div><label for="stnk">Berkas STNK (PDF/JPG/PNG, maks. 2 MB)</label><input type="file" id="stnk" name="stnk" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required></div>
    <div><label for="pendukung">Berkas Pendukung (opsional)</label><input type="file" id="pendukung" name="pendukung" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"></div>
  </div>
  <button class="btn" type="submit">Kirim Permohonan</button>
  <button class="btn secondary" type="reset">Batal</button>
</form>

<div class="panel">
  <h3>Riwayat Permohonan Saya</h3>
  <form method="get" class="filter no-print"
    <input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari no. permohonan / no. polisi / merk">
    <select name="status"><option value="">Semua status</option><?php foreach ($STATUS as $s) echo '<option' . ($st === $s ? ' selected' : '') . '>' . e($s) . '</option>'; ?></select>
    <button class="btn secondary" type="submit">Cari</button>
  </form>
  <table>
    <tr><th>No.</th><th>No.Polisi</th><th>Merk</th><th>Status</th><th>Dokumen</th></tr>
    <?php if (!$rows) echo '<tr><td colspan="5"><i>Belum ada permohonan.</i></td></tr>';
    foreach ($rows as $x) {
        $dok = [];
        if (in_array($x['status'], ['Disetujui', 'Menunggu TTD Kabid', 'Sudah Diperpanjang'], true)) $dok[] = '<a href="surat-pengantar.php?no=' . urlencode($x['no_permohonan']) . '">Surat Pengantar</a>';
        if ($x['status'] === 'Sudah Diperpanjang') $dok[] = '<a href="bukti-perpanjangan.php?no=' . urlencode($x['no_permohonan']) . '">Surat Perpanjangan STNK</a>';
        echo '<tr><td>' . e($x['no_permohonan']) . '<br><small class="muted">' . e(tgl_indo($x['tgl_permohonan'])) . '</small></td><td>' . e($x['no_polisi']) . '</td><td>' . e($x['merk']) . '</td><td>' . badge($x['status'])
           . ($x['catatan'] && in_array($x['status'], ['Dikembalikan', 'Ditolak'], true) ? '<br><small class="alasan">Alasan: ' . e($x['catatan']) . '</small>' : '')
           . '</td><td>' . ($dok ? implode(' &middot; ', $dok) : '-') . '</td></tr>';
    } ?>
  </table>
  <?= nav_hal($h, $maks) ?>
</div>
<?php akhir(); ?>
