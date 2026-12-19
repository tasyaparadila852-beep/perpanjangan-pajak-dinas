<?php
// Koneksi database, sesi aman, dan fungsi umum aplikasi.
require __DIR__ . '/config.php';
mysqli_report(MYSQLI_REPORT_OFF);

// ---------- Sesi & header keamanan ----------
if (session_status() !== PHP_SESSION_ACTIVE) {
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('PAJAKDINAS');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self'; frame-ancestors 'none'; form-action 'self'");

// ---------- Database ----------
$db = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($db->connect_error) {
    http_response_code(500);
    die('Koneksi database gagal. Pastikan MySQL aktif, database tersedia, dan pengaturan di config.php benar.');
}
$db->set_charset('utf8mb4');

// Peta peran -> tabel akun.
$AKUN = [
    'unit'     => ['t'=>'unit_pemohon','id'=>'id_unit',    'nama'=>'nama_unit',    'user'=>'username_unit',  'pass'=>'password_unit',  'jab'=>null,                'label'=>'Unit Pemakai',     'home'=>'pengajuan-perpanjangan.php',  'prefix'=>'U'],
    'petugas'  => ['t'=>'karyawan',    'id'=>'id_karyawan','nama'=>'nama',         'user'=>'username',       'pass'=>'password',       'jab'=>'Petugas BPKAD',     'label'=>'Petugas BPKAD',    'home'=>'verifikasi-berkas.php',       'prefix'=>'K'],
    'kasubbid' => ['t'=>'karyawan',    'id'=>'id_karyawan','nama'=>'nama',         'user'=>'username',       'pass'=>'password',       'jab'=>'Kepala Sub Bidang', 'label'=>'Kepala Subbidang', 'home'=>'validasi-surat-pengantar.php','prefix'=>'K'],
    'kabid'    => ['t'=>'karyawan',    'id'=>'id_karyawan','nama'=>'nama',         'user'=>'username',       'pass'=>'password',       'jab'=>'Kepala Bidang',     'label'=>'Kepala Bidang',    'home'=>'ttd-surat-perpanjangan.php','prefix'=>'K'],
    'admin'    => ['t'=>'karyawan',    'id'=>'id_karyawan','nama'=>'nama',         'user'=>'username',       'pass'=>'password',       'jab'=>'Administrator',     'label'=>'Administrator',    'home'=>'kelola-akun.php',             'prefix'=>'K'],
];

// Sesi tidak aktif terlalu lama -> keluar otomatis.
if (!empty($_SESSION['role'])) {
    if (time() - ($_SESSION['aktif_terakhir'] ?? time()) > SESI_TIMEOUT) {
        keluar_paksa('Sesi berakhir karena tidak ada aktivitas. Silakan masuk kembali.');
    }
    $_SESSION['aktif_terakhir'] = time();
}

// ---------- Query singkat (selalu prepared statement) ----------
function qa($sql, $types = '', ...$p) {      // semua baris
    global $db;
    $st = $db->prepare($sql); if (!$st) return [];
    if ($types !== '') $st->bind_param($types, ...$p);
    if (!$st->execute()) return [];
    $r = $st->get_result();
    return $r ? $r->fetch_all(MYSQLI_ASSOC) : [];
}
function q1($sql, $types = '', ...$p) { $r = qa($sql, $types, ...$p); return $r[0] ?? null; }   // satu baris
function ex($sql, $types = '', ...$p) {      // INSERT/UPDATE/DELETE -> true/false
    global $db;
    $st = $db->prepare($sql); if (!$st) return false;
    if ($types !== '') $st->bind_param($types, ...$p);
    return (bool)$st->execute();
}

// ---------- Umum ----------
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function ip() { return substr($_SERVER['REMOTE_ADDR'] ?? '-', 0, 45); }
function pesan($teks, $tipe = 'ok') { $_SESSION['pesan'] = $teks; $_SESSION['pesan_tipe'] = $tipe; }
function ke($url) { header('Location: ' . $url); exit; }
function bulan_nama($m) { return ['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'][(int)$m]; }
function tgl_indo($d) {
    if (!$d || $d === '0000-00-00') return '-';
    $t = strtotime($d); if (!$t) return '-';
    return date('j', $t) . ' ' . bulan_nama(date('n', $t)) . ' ' . date('Y', $t);
}
function tgl_waktu($d) { $t = strtotime((string)$d); return $t ? date('d/m/Y H:i', $t) : '-'; }
function romawi($m) { return ['','I','II','III','IV','V','VI','VII','VIII','IX','X','XI','XII'][(int)$m]; }
function rupiah($n) { return 'Rp ' . number_format((int)$n, 0, ',', '.'); }
function badge($s) {
    $k = ['Menunggu'=>'wait','Terverifikasi'=>'info','Disetujui'=>'ok','Menunggu TTD Kabid'=>'info','Sudah Diperpanjang'=>'done','Dikembalikan'=>'warn','Ditolak'=>'bad'];
    return '<span class="badge b-' . ($k[$s] ?? 'wait') . '">' . e($s) . '</span>';
}

// ---------- CSRF ----------
function csrf_token() { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function csrf_field() { return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">'; }
function csrf_cek() {
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['_csrf'] ?? ''))) {
        http_response_code(400);
        die('Permintaan tidak valid atau sesi sudah berakhir. Muat ulang halaman lalu coba lagi.');
    }
}

// ---------- Log aktivitas ----------
function catat($aksi, $detail = '', $oleh = null) {
    ex("INSERT INTO log_aktivitas (waktu,role,id_pengguna,nama,aksi,detail,ip) VALUES (?,?,?,?,?,?,?)", 'sssssss',
       date('Y-m-d H:i:s'), $_SESSION['role'] ?? '-', $_SESSION['id'] ?? '-', $oleh ?? ($_SESSION['nama'] ?? '-'),
       $aksi, mb_substr((string)$detail, 0, 250), ip());
}

// ---------- Akses ----------
function keluar_paksa($teks) {
    $_SESSION = [];
    session_regenerate_id(true);
    pesan($teks, 'err');
    ke('login.php');
}
function wajib(...$roles) {
    global $AKUN;
    if (empty($_SESSION['role']) || !isset($AKUN[$_SESSION['role']])) ke('login.php');
    $r = $_SESSION['role']; $a = $AKUN[$r];
    $row = q1("SELECT aktif, wajib_ganti FROM `{$a['t']}` WHERE `{$a['id']}`=?", 's', $_SESSION['id']);
    if (!$row || !(int)$row['aktif']) keluar_paksa('Akun Anda tidak aktif. Hubungi administrator.');
    if (WAJIB_GANTI_SANDI && !DEMO_MODE && (int)$row['wajib_ganti'] && basename($_SERVER['SCRIPT_NAME']) !== 'ganti-password.php') {
        pesan('Demi keamanan, silakan ganti kata sandi awal Anda terlebih dahulu.', 'err');
        ke('ganti-password.php');
    }
    if ($roles && !in_array($r, $roles, true)) {
        pesan('Anda tidak memiliki akses ke halaman tersebut.', 'err');
        ke($a['home']);
    }
}

// ---------- Pagination ----------
function hal_info($total, $per = PER_HALAMAN) {
    $maks = max(1, (int)ceil($total / $per));
    $h = min(max(1, (int)($_GET['hal'] ?? 1)), $maks);
    return [$h, ($h - 1) * $per, $per, $maks];
}
function nav_hal($h, $maks) {
    if ($maks <= 1) return '';
    $q = $_GET; unset($q['hal']);
    $link = function ($n, $teks, $off) use ($q) {
        if ($off) return '<span class="off">' . $teks . '</span>';
        return '<a href="?' . e(http_build_query($q + ['hal' => $n])) . '">' . $teks . '</a>';
    };
    return '<div class="pager">' . $link($h - 1, '&laquo; Sebelumnya', $h <= 1) . '<span>Halaman ' . $h . ' dari ' . $maks . '</span>' . $link($h + 1, 'Berikutnya &raquo;', $h >= $maks) . '</div>';
}

// ---------- Unggah berkas ----------
function simpan_upload($f, $jenis) {
    // Mengembalikan [true, data] atau [false, pesan]. Berkas dipindahkan ke uploads/ dengan nama acak.
    if (!isset($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE) return [false, 'Berkas belum dipilih.'];
    if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) return [false, "Berkas $jenis terlalu besar (maksimal " . (UPLOAD_MAKS_BYTE / 1048576) . ' MB).'];
    if ($f['error'] !== UPLOAD_ERR_OK) return [false, "Berkas $jenis gagal diunggah. Silakan coba lagi."];
    if ($f['size'] > UPLOAD_MAKS_BYTE) return [false, "Berkas $jenis terlalu besar (maksimal " . (UPLOAD_MAKS_BYTE / 1048576) . ' MB).'];
    $izin = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!isset($izin[$ext])) return [false, "Berkas $jenis harus berformat PDF, JPG, atau PNG."];
    $mime = function_exists('finfo_open') ? finfo_file(finfo_open(FILEINFO_MIME_TYPE), $f['tmp_name']) : $izin[$ext];
    if ($mime !== $izin[$ext]) return [false, "Isi berkas $jenis tidak sesuai dengan format {$ext}."];
    $dir = __DIR__ . '/uploads';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $nama = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], "$dir/$nama")) return [false, "Berkas $jenis gagal disimpan di server."];
    return [true, ['jenis' => $jenis, 'nama_asli' => mb_substr(basename($f['name']), 0, 150), 'nama_file' => $nama, 'tipe' => $mime, 'ukuran' => (int)$f['size']]];
}

// ---------- Kerangka halaman ----------
function awal($judul, $menu = true) {
    global $AKUN;
    $role = $menu ? ($_SESSION['role'] ?? null) : null;
    $nama = $_SESSION['nama'] ?? 'Pengguna';
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow">';
    echo '<meta name="theme-color" content="#102f52"><title>' . e($judul) . ' | Sistem Pajak Kendaraan Dinas</title><link rel="stylesheet" href="style.css"></head><body>';
    echo '<header class="topbar"><a class="brand" href="' . ($role ? e($AKUN[$role]['home']) : 'login.php') . '"><img class="brand-logo" src="logo-kuningan.jpg" alt="Logo Kabupaten Kuningan"><span class="brand-copy"><strong>' . e(INSTANSI) . '</strong><small>Sistem Permohonan Perpanjangan Pajak Kendaraan Dinas</small></span></a>';
    if ($role) echo '<div class="user-area"><div class="user-meta"><strong>' . e($nama) . '</strong><small>' . e($AKUN[$role]['label']) . '</small></div><a class="logout" href="logout.php">Keluar</a></div>';
    echo '</header>';
    if ($role) {
        $item = [];
        if (DEMO_MODE) {
            foreach ($AKUN as $k => $a) $item[] = [$a['label'], 'pindah-role.php?role=' . $k, $k === $role && basename($_SERVER['SCRIPT_NAME']) === $a['home']];
        }
        $menuPeran = [
            'unit'     => [['Pengajuan', 'pengajuan-perpanjangan.php']],
            'petugas'  => [['Verifikasi Berkas', 'verifikasi-berkas.php'], ['Perpanjangan Pajak', 'perpanjangan-pajak.php'], ['Laporan', 'laporan-perpanjangan.php']],
            'kasubbid' => [['Validasi Surat', 'validasi-surat-pengantar.php']],
            'kabid'    => [['Tanda Tangan Surat', 'ttd-surat-perpanjangan.php']],
            'admin'    => [['Kelola Akun', 'kelola-akun.php'], ['Data Kendaraan', 'kelola-kendaraan.php'], ['Log Aktivitas', 'log-aktivitas.php'], ['Cadangan Data', 'cadangan.php']],
        ];
        if (DEMO_MODE) { if ($role === 'petugas') $item[] = ['Laporan', 'laporan-perpanjangan.php', basename($_SERVER['SCRIPT_NAME']) === 'laporan-perpanjangan.php']; }
        else foreach ($menuPeran[$role] as $m) $item[] = [$m[0], $m[1], basename($_SERVER['SCRIPT_NAME']) === $m[1]];
        if (WAJIB_GANTI_SANDI) $item[] = ['Ganti Sandi', 'ganti-password.php', basename($_SERVER['SCRIPT_NAME']) === 'ganti-password.php'];
        echo '<nav class="menu"><div class="menu-inner"><span class="menu-label">' . (DEMO_MODE ? 'MODE DEMO' : 'MENU') . '</span>';
        foreach ($item as $m) echo '<a class="' . (!empty($m[2]) ? 'aktif' : '') . '" href="' . e($m[1]) . '">' . e($m[0]) . '</a>';
        echo '</div></nav>';
    }
    echo '<main class="isi"><div class="page-heading"><div><span class="eyebrow">PELAYANAN ADMINISTRASI DAERAH</span><h1>' . e($judul) . '</h1><p>Pengelolaan perpanjangan pajak kendaraan dinas Kabupaten Kuningan</p></div></div>';
    if (!empty($_SESSION['pesan'])) {
        echo '<div class="pesan ' . (($_SESSION['pesan_tipe'] ?? 'ok') === 'err' ? 'err' : '') . '" role="status">' . e($_SESSION['pesan']) . '</div>';
        unset($_SESSION['pesan'], $_SESSION['pesan_tipe']);
    }
}
function akhir() { echo '<footer class="footer">' . e(INSTANSI) . ' <span>&bull;</span> Sistem Administrasi Pajak Kendaraan Dinas</footer></main><script src="app.js"></script></body></html>'; }

// Halaman cetak mandiri (surat & bukti): kertas A4 tanpa menu.
function awal_cetak($judul) {
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>' . e($judul) . '</title><link rel="stylesheet" href="style.css"></head><body class="cetak">';
}
function akhir_cetak() { echo '<script src="app.js"></script></body></html>'; }
function kop_surat() {
    echo '<div class="kop"><img src="logo-kuningan.jpg" alt="Logo"><div><div class="k1">' . e(INSTANSI) . '</div><div class="k2">' . e(UNIT_KERJA) . '</div><div class="k3">' . e(ALAMAT_INSTANSI) . '</div></div></div>';
}

// Daftar berkas milik satu permohonan (tautan aman lewat berkas.php).
function daftar_berkas($no) {
    $b = qa("SELECT id_berkas,jenis,nama_asli,ukuran FROM berkas WHERE no_permohonan=? ORDER BY id_berkas", 's', $no);
    if (!$b) return '<p class="muted">Tidak ada berkas terunggah.</p>';
    $o = '<ul class="berkas">';
    foreach ($b as $x) $o .= '<li><a href="berkas.php?id=' . (int)$x['id_berkas'] . '" target="_blank" rel="noopener">' . e($x['jenis']) . ': ' . e($x['nama_asli']) . '</a> <small class="muted">(' . round($x['ukuran'] / 1024) . ' KB)</small></li>';
    return $o . '</ul>';
}
function jumlah_berkas($no) { return (int)(q1("SELECT COUNT(*) AS n FROM berkas WHERE no_permohonan=?", 's', $no)['n'] ?? 0); }
