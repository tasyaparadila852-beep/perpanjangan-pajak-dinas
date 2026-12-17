<?php
require 'koneksi.php'; wajib('admin');

function sandi_acak() {
    $h = 'abcdefghjkmnpqrstuvwxyz'; $a = 'ABCDEFGHJKMNPQRSTUVWXYZ'; $n = '23456789';
    $p = $h[random_int(0, strlen($h) - 1)] . $a[random_int(0, strlen($a) - 1)] . $n[random_int(0, strlen($n) - 1)];
    $semua = $h . $a . $n;
    for ($i = 0; $i < 7; $i++) $p .= $semua[random_int(0, strlen($semua) - 1)];
    return str_shuffle($p);
}
function username_dipakai($u) {
    foreach (['unit_pemohon' => 'username_unit', 'karyawan' => 'username'] as $t => $c)
        if (q1("SELECT 1 AS x FROM `$t` WHERE `$c`=?", 's', $u)) return true;
    return false;
}
function id_baru($role) {
    global $AKUN; $a = $AKUN[$role]; $maks = 0;
    foreach (qa("SELECT `{$a['id']}` AS id FROM `{$a['t']}`") as $r) if (preg_match('/(\d+)$/', $r['id'], $m)) $maks = max($maks, (int)$m[1]);
    return sprintf('%s%02d', $a['prefix'], $maks + 1);
}
// tipe tabel -> peran acuan di $AKUN
$TIPE_ROLE = ['unit' => 'unit', 'karyawan' => 'petugas'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_cek();
    $aksi = $_POST['aksi'] ?? '';
    if ($aksi === 'tambah') {
        $role = $_POST['role'] ?? ''; $nama = trim((string)($_POST['nama'] ?? '')); $user = strtolower(trim((string)($_POST['username'] ?? '')));
        $nip = trim((string)($_POST['nip'] ?? ''));
        if (!isset($AKUN[$role])) pesan('Peran tidak valid.', 'err');
        elseif ($nama === '' || mb_strlen($nama) > 100) pesan('Nama wajib diisi (maksimal 100 karakter).', 'err');
        elseif (!preg_match('/^[a-z0-9._-]{3,30}$/', $user)) pesan('Username 3-30 karakter: huruf kecil, angka, titik, strip, atau garis bawah.', 'err');
        elseif (username_dipakai($user)) pesan('Username sudah dipakai.', 'err');
        elseif ($nip !== '' && !preg_match('/^[0-9 ]{8,25}$/', $nip)) pesan('NIP hanya boleh angka (8-25 digit).', 'err');
        else {
            $a = $AKUN[$role]; $id = id_baru($role); $pw = sandi_acak(); $h = password_hash($pw, PASSWORD_DEFAULT);
            if ($role === 'unit') $ok = ex("INSERT INTO unit_pemohon (id_unit,nama_unit,username_unit,password_unit) VALUES (?,?,?,?)", 'ssss', $id, $nama, $user, $h);
            else                  $ok = ex("INSERT INTO karyawan (id_karyawan,nama,nip,username,password,jabatan) VALUES (?,?,?,?,?,?)", 'ssssss', $id, $nama, $nip !== '' ? $nip : null, $user, $h, $a['jab']);
            if ($ok) { catat('Tambah akun', "$user ({$a['label']})"); pesan("Akun $user ({$a['label']}) dibuat. Kata sandi sementara: $pw  - catat sekarang, tidak akan ditampilkan lagi."); }
            else pesan('Gagal membuat akun.', 'err');
        }
    } elseif (in_array($aksi, ['reset', 'toggle', 'ubah'], true)) {
        $role = $TIPE_ROLE[$_POST['tipe'] ?? ''] ?? null; $id = (string)($_POST['id'] ?? '');
        if (!$role) { pesan('Data tidak valid.', 'err'); ke('kelola-akun.php'); }
        $a = $AKUN[$role];
        $r = q1("SELECT `{$a['nama']}` AS nama, `{$a['user']}` AS user, aktif FROM `{$a['t']}` WHERE `{$a['id']}`=?", 's', $id);
        if (!$r) { pesan('Akun tidak ditemukan.', 'err'); ke('kelola-akun.php'); }
        $diri = ($id === $_SESSION['id'] && $a['t'] === $AKUN[$_SESSION['role']]['t']);
        if ($aksi === 'reset') {
            $pw = sandi_acak();
            ex("UPDATE `{$a['t']}` SET `{$a['pass']}`=?, wajib_ganti=1 WHERE `{$a['id']}`=?", 'ss', password_hash($pw, PASSWORD_DEFAULT), $id);
            ex("DELETE FROM login_gagal WHERE username=?", 's', $r['user']);
            catat('Reset kata sandi', $r['user']);
            pesan("Kata sandi {$r['user']} direset. Kata sandi sementara: $pw  - catat sekarang, tidak akan ditampilkan lagi.");
        } elseif ($aksi === 'toggle') {
            if ($diri) pesan('Anda tidak dapat menonaktifkan akun Anda sendiri.', 'err');
            else {
                $baru = (int)$r['aktif'] ? 0 : 1;
                ex("UPDATE `{$a['t']}` SET aktif=? WHERE `{$a['id']}`=?", 'ss', (string)$baru, $id);
                catat($baru ? 'Aktifkan akun' : 'Nonaktifkan akun', $r['user']);
                pesan("Akun {$r['user']} " . ($baru ? 'diaktifkan.' : 'dinonaktifkan.'));
            }
        } else {
            $nama = trim((string)($_POST['nama'] ?? '')); $nip = trim((string)($_POST['nip'] ?? ''));
            if ($nama === '' || mb_strlen($nama) > 100) pesan('Nama wajib diisi.', 'err');
            elseif ($nip !== '' && !preg_match('/^[0-9 ]{8,25}$/', $nip)) pesan('NIP hanya boleh angka (8-25 digit).', 'err');
            else {
                if ($a['t'] === 'unit_pemohon') ex("UPDATE unit_pemohon SET nama_unit=? WHERE id_unit=?", 'ss', $nama, $id);
                else ex("UPDATE karyawan SET nama=?, nip=? WHERE id_karyawan=?", 'sss', $nama, $nip !== '' ? $nip : null, $id);
                catat('Ubah data akun', $r['user']);
                pesan("Data akun {$r['user']} diperbarui.");
            }
        }
    }
    ke('kelola-akun.php');
}

// Kumpulkan semua akun.
$daftar = [];
foreach (qa("SELECT id_unit AS id, nama_unit AS nama, username_unit AS user, aktif, NULL AS nip FROM unit_pemohon ORDER BY id_unit") as $r) $daftar[] = $r + ['tipe' => 'unit', 'peran' => 'Unit Pemakai'];
foreach (qa("SELECT id_karyawan AS id, nama, username AS user, aktif, nip, jabatan FROM karyawan ORDER BY id_karyawan") as $r) $daftar[] = $r + ['tipe' => 'karyawan', 'peran' => $r['jabatan']];
$q = trim($_GET['q'] ?? '');
if ($q !== '') $daftar = array_values(array_filter($daftar, fn($r) => stripos($r['nama'] . ' ' . $r['user'] . ' ' . $r['peran'], $q) !== false));
[$h, $off, $per, $maks] = hal_info(count($daftar)); $tampil = array_slice($daftar, $off, $per);
$ubah = null;
if (!empty($_GET['ubah']) && strpos($_GET['ubah'], ':') !== false) { [$ut, $ui] = explode(':', $_GET['ubah'], 2); foreach ($daftar as $r) if ($r['tipe'] === $ut && $r['id'] === $ui) $ubah = $r; }
awal('Kelola Akun');
?>
<div class="panel">
  <h3>Daftar Akun</h3>
  <form method="get" class="filter"><input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari nama / username / peran"><button class="btn secondary" type="submit">Cari</button></form>
  <table>
    <tr><th>Nama</th><th>Username</th><th>Peran</th><th>Status</th><th>Aksi</th></tr>
    <?php foreach ($tampil as $r): ?>
      <tr><td><?= e($r['nama']) ?><?= $r['nip'] ? '<br><small class="muted">NIP ' . e($r['nip']) . '</small>' : '' ?></td><td><?= e($r['user']) ?></td><td><?= e($r['peran']) ?></td>
      <td><?= (int)$r['aktif'] ? '<span class="badge b-ok">Aktif</span>' : '<span class="badge b-bad">Nonaktif</span>' ?></td>
      <td class="aksi-sel">
        <a class="btn secondary kecil" href="?ubah=<?= e($r['tipe'] . ':' . $r['id']) ?>#ubah">Ubah</a>
        <form method="post" class="inline" data-konfirm="Reset kata sandi <?= e($r['user']) ?>?"><?= csrf_field() ?><input type="hidden" name="tipe" value="<?= e($r['tipe']) ?>"><input type="hidden" name="id" value="<?= e($r['id']) ?>"><button class="btn secondary kecil" name="aksi" value="reset">Reset Sandi</button></form>
        <form method="post" class="inline" data-konfirm="<?= (int)$r['aktif'] ? 'Nonaktifkan' : 'Aktifkan' ?> akun <?= e($r['user']) ?>?"><?= csrf_field() ?><input type="hidden" name="tipe" value="<?= e($r['tipe']) ?>"><input type="hidden" name="id" value="<?= e($r['id']) ?>"><button class="btn secondary kecil" name="aksi" value="toggle"><?= (int)$r['aktif'] ? 'Nonaktifkan' : 'Aktifkan' ?></button></form>
      </td></tr>
    <?php endforeach; if (!$tampil) echo '<tr><td colspan="5"><i>Tidak ada akun.</i></td></tr>'; ?>
  </table>
  <?= nav_hal($h, $maks) ?>
</div>

<?php if ($ubah): ?>
<form method="post" class="panel" id="ubah">
  <?= csrf_field() ?><input type="hidden" name="aksi" value="ubah"><input type="hidden" name="tipe" value="<?= e($ubah['tipe']) ?>"><input type="hidden" name="id" value="<?= e($ubah['id']) ?>">
  <h3>Ubah Data: <?= e($ubah['user']) ?></h3>
  <div class="grid">
    <div><label>Nama</label><input type="text" name="nama" value="<?= e($ubah['nama']) ?>" maxlength="100" required></div>
    <?php if ($ubah['tipe'] === 'karyawan'): ?><div><label>NIP</label><input type="text" name="nip" inputmode="numeric" value="<?= e($ubah['nip']) ?>" maxlength="25"></div><?php endif; ?>
  </div>
  <button class="btn" type="submit">Simpan Perubahan</button> <a class="btn secondary" href="kelola-akun.php">Batal</a>
</form>
<?php endif; ?>

<form method="post" class="panel" autocomplete="off">
  <?= csrf_field() ?><input type="hidden" name="aksi" value="tambah">
  <h3>Tambah Akun Baru</h3>
  <div class="grid">
    <div><label for="role">Peran</label><select id="role" name="role"><?php foreach ($AKUN as $k => $a) echo '<option value="' . e($k) . '">' . e($a['label']) . '</option>'; ?></select></div>
    <div><label for="nama">Nama (unit / pegawai)</label><input type="text" id="nama" name="nama" maxlength="100" required></div>
    <div><label for="username">Username</label><input type="text" id="username" name="username" maxlength="30" autocapitalize="none" required></div>
    <div><label for="nip">NIP (khusus pegawai BPKAD)</label><input type="text" id="nip" name="nip" inputmode="numeric" maxlength="25"></div>
  </div>
  <p class="hint">Kata sandi sementara dibuat otomatis dan hanya ditampilkan satu kali setelah akun dibuat.</p>
  <button class="btn" type="submit">Buat Akun</button>
</form>
<?php akhir(); ?>
