<?php
require 'koneksi.php'; wajib();
$b = q1("SELECT b.*, p.id_unit FROM berkas b JOIN permohonan p ON p.no_permohonan=b.no_permohonan WHERE b.id_berkas=?", 's', (string)(int)($_GET['id'] ?? 0));
if (!$b || ($_SESSION['role'] === 'unit' && $b['id_unit'] !== $_SESSION['id'])) { http_response_code(404); die('Berkas tidak ditemukan.'); }
$path = __DIR__ . '/uploads/' . basename($b['nama_file']);
if (!is_file($path)) { http_response_code(404); die('Berkas tidak ditemukan di server.'); }
catat('Lihat berkas', $b['no_permohonan'] . ' / ' . $b['jenis']);
header('Content-Type: ' . $b['tipe']);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $b['nama_asli']) . '"');
header('Cache-Control: private, no-store');
readfile($path);
