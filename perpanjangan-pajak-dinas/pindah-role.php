<?php
require 'koneksi.php';
// Hanya aktif pada DEMO_MODE (config.php). Pada mode sungguhan halaman ini menolak semua permintaan.
if (!DEMO_MODE || empty($_SESSION['role'])) ke(!empty($_SESSION['role']) ? $AKUN[$_SESSION['role']]['home'] : 'login.php');
$role = $_GET['role'] ?? '';
if (!isset($AKUN[$role])) ke($AKUN[$_SESSION['role']]['home']);
$a = $AKUN[$role];
$sql = "SELECT `{$a['id']}` AS id, `{$a['nama']}` AS nama FROM `{$a['t']}` WHERE aktif=1" . ($a['jab'] !== null ? " AND jabatan=?" : '') . " ORDER BY `{$a['id']}` LIMIT 1";
$akun = $a['jab'] !== null ? q1($sql, 's', $a['jab']) : q1($sql);
if (!$akun) { pesan('Akun untuk bagian tersebut belum tersedia.', 'err'); ke($AKUN[$_SESSION['role']]['home']); }
$_SESSION['role'] = $role; $_SESSION['id'] = $akun['id']; $_SESSION['nama'] = $akun['nama'];
catat('Pindah bagian (demo)', $a['label']);
ke($a['home']);
