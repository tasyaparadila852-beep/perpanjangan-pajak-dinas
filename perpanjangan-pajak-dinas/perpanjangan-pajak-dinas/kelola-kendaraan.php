<?php
require 'koneksi.php'; wajib('admin');

// Baca berkas CSV (pemisah ; atau ,). Mengembalikan [baris, null] atau [null, pesan].
function baca_csv_kendaraan($path) {
    $raw = @file_get_contents($path);
    if ($raw === false) return [null, 'Berkas tidak bisa dibaca.'];
    $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
    if (!mb_check_encoding($raw, 'UTF-8')) $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
    $baris = array_values(array_filter(preg_split('/\r\n|\r|\n/', $raw), fn($b) => trim($b) !== ''));
    if (!$baris) return [null, 'Berkas kosong.'];
    $pemisah = substr_count($baris[0], ';') > substr_count($baris[0], ',') ? ';' : ',';
    $rows = [];
    foreach ($baris as $b) $rows[] = array_map('trim', str_getcsv($b, $pemisah));
    return [$rows, null];
}

// Memeriksa setiap baris. Mengembalikan data valid; kesalahan ditambahkan ke $errors.
function periksa_csv_kendaraan($rows, &$errors) {
    if (count($rows) > 1000) { $errors[] = 'Maksimal 1000 baris per impor.'; return []; }
    $unitMap = [];
    foreach (qa("SELECT id_unit, nama_unit FROM unit_pemohon") as $u) {
        $unitMap[strtolower($u['id_unit'])] = $u['id_unit'];
        $unitMap[strtolower($u['nama_unit'])] = $u['id_unit'];
    }
    $ada = [];
    foreach (qa("SELECT no_polisi FROM kendaraan") as $r) $ada[$r['no_polisi']] = true;
    $seen = []; $valid = [];
    foreach ($rows as $n => $c) {
        $baris = $n + 1;
        if ($n === 0 && stripos(implode(' ', $c), 'no_polisi') !== false) continue; // baris judul
        if (count($c) < 6) { $errors[] = "Baris $baris: harus 6 kolom (unit, no_polisi, merk, tahun, no_rangka, no_mesin)."; continue; }
        [$unitTxt, $pol, $merk, $tahun, $rangka, $mesin] = $c;
        $pol = strtoupper(preg_replace('/\s+/', ' ', $pol));
        $rangka = strtoupper($rangka); $mesin = strtoupper($mesin);
        $unit = $unitMap[strtolower($unitTxt)] ?? null;
        $e = [];
        if (!$unit) $e[] = "unit \"$unitTxt\" tidak dikenal";
        if (!preg_match('/^[A-Z]{1,2} ?\d{1,4} ?[A-Z]{0,3}$/', $pol)) $e[] = 'format no. polisi tidak sesuai';
        if ($merk === '' || mb_strlen($merk) > 50) $e[] = 'merk wajib diisi (maks. 50 karakter)';
        if (!preg_match('/^\d{4}$/', $tahun) || $tahun < 1980 || $tahun > date('Y')) $e[] = 'tahun tidak valid';
        if (!preg_match('/^[A-Z0-9]{5,30}$/', $rangka)) $e[] = 'no. rangka harus 5-30 huruf/angka';
        if (!preg_match('/^[A-Z0-9\-]{3,30}$/', $mesin)) $e[] = 'no. mesin harus 3-30 huruf/angka';
        if (isset($ada[$pol]) || isset($seen[$pol])) $e[] = 'no. polisi sudah terdaftar atau ganda di berkas';
        if ($e) { $errors[] = "Baris $baris" . ($pol ? " ($pol)" : '') . ': ' . implode('; ', $e); continue; }
        $seen[$pol] = true;
        $valid[] = [$unit, $pol, $merk, $tahun, $rangka, $mesin];
    }
    return $valid;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_cek();
    $aksi = $_POST['aksi'] ?? '';
    if ($aksi === 'tambah') {
        $unit = (string)($_POST['id_unit'] ?? '');
        $pol = strtoupper(preg_replace('/\s+/', ' ', trim((string)($_POST['no_polisi'] ?? ''))));
        $merk = trim((string)($_POST['merk'] ?? '')); $tahun = trim((string)($_POST['tahun'] ?? ''));
        $rangka = strtoupper(trim((string)($_POST['no_rangka'] ?? ''))); $mesin = strtoupper(trim((string)($_POST['no_mesin'] ?? '')));
        $err = [];
        if (!q1("SELECT 1 AS x FROM unit_pemohon WHERE id_unit=?", 's', $unit)) $err[] = 'Pilih unit pemilik.';
        if (!preg_match('/^[A-Z]{1,2} ?\d{1,4} ?[A-Z]{0,3}$/', $pol)) $err[] = 'Format No. Polisi tidak sesuai (contoh: BE 1234 AB).';
        if ($merk === '' || mb_strlen($merk) > 50) $err[] = 'Merk/tipe wajib diisi (maksimal 50 karakter).';
        if (!preg_match('/^\d{4}$/', $tahun) || $tahun < 1980 || $tahun > date('Y')) $err[] = 'Tahun tidak valid.';
        if (!preg_match('/^[A-Z0-9]{5,30}$/', $rangka)) $err[] = 'No. Rangka harus 5-30 huruf/angka.';
        if (!preg_match('/^[A-Z0-9\-]{3,30}$/', $mesin)) $err[] = 'No. Mesin harus 3-30 huruf/angka.';
        if (!$err && q1("SELECT 1 AS x FROM kendaraan WHERE no_polisi=?", 's', $pol)) $err[] = 'No. Polisi sudah terdaftar.';
        if ($err) pesan(implode(' ', $err), 'err');
        else {
            $maks = 0;
            foreach (qa("SELECT id_kendaraan FROM kendaraan") as $r) if (preg_match('/(\d+)$/', $r['id_kendaraan'], $m)) $maks = max($maks, (int)$m[1]);
            $id = sprintf('KD%02d', $maks + 1);
            if (ex("INSERT INTO kendaraan (id_kendaraan,id_unit,no_polisi,merk,tahun,no_rangka,no_mesin) VALUES (?,?,?,?,?,?,?)", 'sssssss', $id, $unit, $pol, $merk, $tahun, $rangka, $mesin)) {
                catat('Tambah kendaraan', $pol); pesan("Kendaraan $pol ditambahkan ke master.");
            } else pesan('Gagal menyimpan kendaraan.', 'err');
        }
    } elseif ($aksi === 'impor') {
        $f = $_FILES['berkas_csv'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK) pesan('Pilih berkas CSV terlebih dahulu.', 'err');
        elseif ($f['size'] > 1048576) pesan('Berkas terlalu besar (maksimal 1 MB).', 'err');
        elseif (!in_array(strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)), ['csv', 'txt'], true)) pesan('Format berkas harus .csv.', 'err');
        else {
            [$rows, $gagal] = baca_csv_kendaraan($f['tmp_name']);
            if ($gagal) pesan($gagal, 'err');
            else {
                $errors = [];
                $valid = periksa_csv_kendaraan($rows, $errors);
                if ($errors) {
                    $_SESSION['impor_gagal'] = array_slice($errors, 0, 50);
                    $_SESSION['impor_jumlah_gagal'] = count($errors);
                    pesan('Impor dibatalkan. Tidak ada data yang disimpan. Perbaiki baris yang tercantum lalu unggah ulang.', 'err');
                } elseif (!$valid) pesan('Tidak ada data kendaraan di berkas.', 'err');
                else {
                    $maks = 0;
                    foreach (qa("SELECT id_kendaraan FROM kendaraan") as $r) if (preg_match('/(\d+)$/', $r['id_kendaraan'], $m)) $maks = max($maks, (int)$m[1]);
                    $db->begin_transaction();
                    $ok = true; $n = 0;
                    foreach ($valid as [$unit, $pol, $merk, $tahun, $rangka, $mesin]) {
                        $maks++;
                        if (!ex("INSERT INTO kendaraan (id_kendaraan,id_unit,no_polisi,merk,tahun,no_rangka,no_mesin) VALUES (?,?,?,?,?,?,?)", 'sssssss', sprintf('KD%02d', $maks), $unit, $pol, $merk, $tahun, $rangka, $mesin)) { $ok = false; break; }
                        $n++;
                    }
                    if ($ok) { $db->commit(); catat('Impor kendaraan', "$n kendaraan dari CSV"); pesan("$n kendaraan berhasil diimpor ke master."); }
                    else { $db->rollback(); pesan('Impor gagal di tengah jalan. Tidak ada data yang disimpan.', 'err'); }
                }
            }
        }
    } elseif (in_array($aksi, ['hapus', 'aktifkan', 'nonaktifkan'], true)) {
        $id = (string)($_POST['id'] ?? '');
        $k = q1("SELECT no_polisi FROM kendaraan WHERE id_kendaraan=?", 's', $id);
        if (!$k) pesan('Kendaraan tidak ditemukan.', 'err');
        elseif ($aksi === 'aktifkan') { ex("UPDATE kendaraan SET aktif=1 WHERE id_kendaraan=?", 's', $id); catat('Aktifkan kendaraan', $k['no_polisi']); pesan("Kendaraan {$k['no_polisi']} diaktifkan."); }
        elseif ($aksi === 'nonaktifkan') { ex("UPDATE kendaraan SET aktif=0 WHERE id_kendaraan=?", 's', $id); catat('Nonaktifkan kendaraan', $k['no_polisi']); pesan("Kendaraan {$k['no_polisi']} dinonaktifkan dan tidak bisa diajukan lagi."); }
        else {
            $sudahAda = q1("SELECT 1 AS x FROM permohonan WHERE id_kendaraan=?", 's', $id);
            if ($sudahAda) pesan("Kendaraan {$k['no_polisi']} sudah pernah diajukan, jadi tidak bisa dihapus. Gunakan Nonaktifkan.", 'err');
            else { ex("DELETE FROM kendaraan WHERE id_kendaraan=?", 's', $id); catat('Hapus kendaraan', $k['no_polisi']); pesan("Kendaraan {$k['no_polisi']} dihapus."); }
        }
    }
    ke('kelola-kendaraan.php');
}
$UNIT = qa("SELECT id_unit, nama_unit FROM unit_pemohon ORDER BY nama_unit");
$daftar = qa("SELECT k.id_kendaraan,k.no_polisi,k.merk,k.tahun,k.aktif,u.nama_unit FROM kendaraan k JOIN unit_pemohon u ON u.id_unit=k.id_unit ORDER BY u.nama_unit, k.no_polisi");
$gagalImpor = $_SESSION['impor_gagal'] ?? null; $jumlahGagal = $_SESSION['impor_jumlah_gagal'] ?? 0;
unset($_SESSION['impor_gagal'], $_SESSION['impor_jumlah_gagal']);
awal('Data Kendaraan');
?>
<?php if ($gagalImpor): ?>
<div class="panel">
  <h3>Baris yang perlu diperbaiki (<?= (int)$jumlahGagal ?>)</h3>
  <ul class="berkas">
    <?php foreach ($gagalImpor as $g) echo '<li>' . e($g) . '</li>'; ?>
  </ul>
  <?php if ($jumlahGagal > count($gagalImpor)): ?><p class="hint">Menampilkan <?= count($gagalImpor) ?> kesalahan pertama.</p><?php endif; ?>
</div>
<?php endif; ?>

<div class="panel">
  <h3>Daftar Kendaraan Dinas (Master)</h3>
  <table>
    <tr><th>No. Polisi</th><th>Merk / Tipe</th><th>Tahun</th><th>Unit Pemilik</th><th>Status</th><th>Aksi</th></tr>
    <?php if (!$daftar) echo '<tr><td colspan="6"><i>Belum ada data kendaraan.</i></td></tr>';
    foreach ($daftar as $r): ?>
      <tr><td><?= e($r['no_polisi']) ?></td><td><?= e($r['merk']) ?></td><td><?= e($r['tahun']) ?></td><td><?= e($r['nama_unit']) ?></td>
      <td><?= (int)$r['aktif'] ? '<span class="badge b-ok">Aktif</span>' : '<span class="badge b-bad">Nonaktif</span>' ?></td>
      <td class="aksi-sel">
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= e($r['id_kendaraan']) ?>"><button class="btn secondary kecil" name="aksi" value="<?= (int)$r['aktif'] ? 'nonaktifkan' : 'aktifkan' ?>"><?= (int)$r['aktif'] ? 'Nonaktifkan' : 'Aktifkan' ?></button></form>
        <form method="post" class="inline" data-konfirm="Hapus kendaraan <?= e($r['no_polisi']) ?>? (hanya bisa jika belum pernah diajukan)"><?= csrf_field() ?><input type="hidden" name="id" value="<?= e($r['id_kendaraan']) ?>"><button class="btn btn-danger kecil" name="aksi" value="hapus">Hapus</button></form>
      </td></tr>
    <?php endforeach; ?>
  </table>
</div>

<form method="post" class="panel" enctype="multipart/form-data">
  <?= csrf_field() ?><input type="hidden" name="aksi" value="impor">
  <h3>Impor Banyak Kendaraan (CSV)</h3>
  <p class="hint">Kolom berurutan: <strong>unit, no_polisi, merk, tahun, no_rangka, no_mesin</strong>. Kolom unit boleh berisi nama unit atau ID unit (<?= e(implode(', ', array_map(fn($u) => $u['id_unit'] . ' = ' . $u['nama_unit'], $UNIT))) ?>). Pemisah boleh koma atau titik koma. Impor dibatalkan seluruhnya jika ada baris yang salah.</p>
  <div class="grid">
    <div><label for="berkas_csv">Berkas CSV (maks. 1 MB, 1000 baris)</label><input type="file" id="berkas_csv" name="berkas_csv" accept=".csv,text/csv" required></div>
  </div>
  <a class="btn secondary" href="contoh-data-kendaraan.csv">Unduh contoh format CSV</a>
  <button class="btn" type="submit">Impor Berkas</button>
</form>

<form method="post" class="panel" autocomplete="off">
  <?= csrf_field() ?><input type="hidden" name="aksi" value="tambah">
  <h3>Tambah Kendaraan ke Master</h3>
  <div class="grid">
    <div><label for="id_unit">Unit Pemilik</label><select id="id_unit" name="id_unit" required><option value="">-- pilih unit --</option><?php foreach ($UNIT as $u) echo '<option value="' . e($u['id_unit']) . '">' . e($u['nama_unit']) . '</option>'; ?></select></div>
    <div><label for="no_polisi">No. Polisi</label><input type="text" id="no_polisi" name="no_polisi" placeholder="BE 1234 AB" maxlength="15" required></div>
    <div><label for="merk">Merk / Tipe</label><input type="text" id="merk" name="merk" maxlength="50" required></div>
    <div><label for="tahun">Tahun</label><input type="text" id="tahun" name="tahun" inputmode="numeric" maxlength="4" required></div>
    <div><label for="no_rangka">No. Rangka</label><input type="text" id="no_rangka" name="no_rangka" maxlength="30" required></div>
    <div><label for="no_mesin">No. Mesin</label><input type="text" id="no_mesin" name="no_mesin" maxlength="30" required></div>
  </div>
  <button class="btn" type="submit">Simpan Kendaraan</button>
</form>
<?php akhir(); ?>
