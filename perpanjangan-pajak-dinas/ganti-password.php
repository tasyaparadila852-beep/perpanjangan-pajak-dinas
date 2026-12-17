<?php
require 'koneksi.php'; wajib();
$a = $AKUN[$_SESSION['role']];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_cek();
    $lama = (string)($_POST['lama'] ?? ''); $baru = (string)($_POST['baru'] ?? ''); $ulang = (string)($_POST['ulang'] ?? '');
    $r = q1("SELECT `{$a['pass']}` AS pass FROM `{$a['t']}` WHERE `{$a['id']}`=?", 's', $_SESSION['id']);
    $h = (string)($r['pass'] ?? '');
    $benar = $h !== '' && (password_get_info($h)['algo'] ? password_verify($lama, $h) : hash_equals($h, $lama));
    if (!$benar) pesan('Kata sandi lama tidak sesuai.', 'err');
    elseif (strlen($baru) < 8 || !preg_match('/[A-Za-z]/', $baru) || !preg_match('/\d/', $baru)) pesan('Kata sandi baru minimal 8 karakter dan memuat huruf serta angka.', 'err');
    elseif ($baru !== $ulang) pesan('Konfirmasi kata sandi baru tidak sama.', 'err');
    elseif ($baru === $lama) pesan('Kata sandi baru harus berbeda dari yang lama.', 'err');
    else {
        ex("UPDATE `{$a['t']}` SET `{$a['pass']}`=?, wajib_ganti=0 WHERE `{$a['id']}`=?", 'ss', password_hash($baru, PASSWORD_DEFAULT), $_SESSION['id']);
        catat('Ganti kata sandi');
        pesan('Kata sandi berhasil diganti.');
        ke($a['home']);
    }
    ke('ganti-password.php');
}
awal('Ganti Kata Sandi');
?>
<form method="post" class="panel form-sempit" autocomplete="off">
  <?= csrf_field() ?>
  <h3>Akun: <?= e($_SESSION['nama']) ?></h3>
  <label for="lama">Kata sandi lama</label><input id="lama" name="lama" type="password" autocomplete="current-password" required>
  <label for="baru">Kata sandi baru</label><input id="baru" name="baru" type="password" autocomplete="new-password" minlength="8" required>
  <label for="ulang">Ulangi kata sandi baru</label><input id="ulang" name="ulang" type="password" autocomplete="new-password" minlength="8" required>
  <p class="hint">Minimal 8 karakter, memuat huruf dan angka.</p>
  <button class="btn btn-primary" type="submit">Simpan Kata Sandi</button>
</form>
<?php akhir(); ?>
