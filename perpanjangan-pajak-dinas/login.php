<?php
require 'koneksi.php';
if (!empty($_SESSION['role']) && isset($AKUN[$_SESSION['role']])) ke($AKUN[$_SESSION['role']]['home']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_cek();
    $user = strtolower(trim($_POST['username'] ?? ''));
    $pass = (string)($_POST['password'] ?? '');
    $batas = date('Y-m-d H:i:s', time() - LOGIN_BLOKIR_MENIT * 60);
    $gagal = q1("SELECT COUNT(*) AS n FROM login_gagal WHERE username=? AND waktu>?", 'ss', $user, $batas);
    if ($user === '' || $pass === '') {
        pesan('Isi NIP/username dan kata sandi.', 'err');
    } elseif ((int)($gagal['n'] ?? 0) >= LOGIN_MAX_GAGAL) {
        catat('Login diblokir', "terlalu banyak percobaan: $user", $user);
        pesan('Terlalu banyak percobaan login gagal. Coba lagi dalam ' . LOGIN_BLOKIR_MENIT . ' menit.', 'err');
    } else {
        $akun = null;
        foreach ($AKUN as $role => $a) {
            $sql = "SELECT `{$a['id']}` AS id, `{$a['nama']}` AS nama, `{$a['pass']}` AS pass FROM `{$a['t']}` WHERE `{$a['user']}`=? AND aktif=1";
            $r = $a['jab'] !== null ? q1($sql . ' AND jabatan=?', 'ss', $user, $a['jab']) : q1($sql, 's', $user);
            if (!$r) continue;
            $h = (string)$r['pass'];
            // Sandi lama (belum ter-hash) tetap diterima sekali, lalu otomatis di-hash.
            $cocok = (password_get_info($h)['algo'] ? password_verify($pass, $h) : hash_equals($h, $pass));
            if ($cocok) {
                if (!password_get_info($h)['algo'] || password_needs_rehash($h, PASSWORD_DEFAULT)) {
                    ex("UPDATE `{$a['t']}` SET `{$a['pass']}`=? WHERE `{$a['id']}`=?", 'ss', password_hash($pass, PASSWORD_DEFAULT), $r['id']);
                }
                $akun = ['id' => $r['id'], 'nama' => $r['nama'], 'role' => $role];
            }
            break;
        }
        if (!$akun) password_verify($pass, '$2y$10$7N3X3XcS9eVpXogaqdaw9uU3acJpvnTZF2yznLBR3T/tyBWKGTWYi'); // samakan waktu proses
        if ($akun) {
            ex("DELETE FROM login_gagal WHERE username=?", 's', $user);
            session_regenerate_id(true);
            $_SESSION['role'] = $akun['role']; $_SESSION['id'] = $akun['id']; $_SESSION['nama'] = $akun['nama'];
            $_SESSION['aktif_terakhir'] = time();
            catat('Masuk', $AKUN[$akun['role']]['label']);
            ke($AKUN[$akun['role']]['home']);
        }
        ex("INSERT INTO login_gagal (username,ip,waktu) VALUES (?,?,?)", 'sss', mb_substr($user, 0, 50), ip(), date('Y-m-d H:i:s'));
        catat('Login gagal', $user, $user);
        pesan('Login belum berhasil. Periksa kembali NIP/username dan kata sandi.', 'err');
    }
}
awal('Masuk ke Sistem', false);
?>
<section class="login-wrap"><form method="post" class="panel login-card" autocomplete="on">
  <?= csrf_field() ?>
  <div class="login-brand"><img src="logo-kuningan.jpg" alt="Logo Kabupaten Kuningan"><span class="eyebrow"><?= e(INSTANSI) ?></span><h2>Sistem Pajak Kendaraan Dinas</h2><p>Permohonan dan pengelolaan perpanjangan pajak kendaraan dinas daerah</p></div>
  <label for="username">NIP / Username</label><input id="username" name="username" type="text" placeholder="Masukkan NIP atau username" autocomplete="username" autocapitalize="none" required>
  <label for="password">Kata Sandi</label><div class="password-wrap"><input id="password" name="password" type="password" placeholder="Masukkan kata sandi" autocomplete="current-password" required><button class="show-pass" type="button" data-toggle-pass="password">Lihat</button></div>
  <button class="btn btn-primary login-submit" type="submit">Masuk ke Sistem</button>
  <p class="login-note">Gunakan akun yang diberikan oleh administrator aplikasi.</p>
  <?php if (DEMO_MODE): ?><p class="hint">Mode demo aktif. Akun contoh: dinas, cilimus, petugas, kasubbid, kabid, admin (kata sandi 12345).</p><?php endif; ?>
</form></section>
<?php akhir(); ?>
