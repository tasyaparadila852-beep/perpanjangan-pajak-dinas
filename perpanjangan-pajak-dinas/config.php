<?php
// ============================================================
// PENGATURAN APLIKASI - ubah sesuai kebutuhan instansi
// ============================================================

// --- Database (Laragon default: root tanpa sandi) ---
// Untuk server sungguhan: buat user MySQL khusus aplikasi dengan sandi kuat.
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'db_perpanjangan_pajak');

// --- Mode demo ---
// true  = menu "pindah bagian" aktif tanpa login ulang & tidak wajib ganti sandi
//         (hanya untuk presentasi/PKL di satu perangkat).
// false = mode sungguhan: setiap orang wajib login dengan akunnya sendiri.
define('DEMO_MODE', true);

// --- Ganti kata sandi ---
// false = tidak ada paksaan ganti sandi awal dan menu "Ganti Sandi" disembunyikan.
// true  = sandi awal wajib diganti saat login pertama (disarankan untuk pemakaian sungguhan).
define('WAJIB_GANTI_SANDI', false);

// --- Identitas instansi (dipakai di kop surat & bukti) ---
define('INSTANSI',        'PEMERINTAH KABUPATEN KUNINGAN');
define('UNIT_KERJA',      'BADAN PENGELOLAAN KEUANGAN DAN ASET DAERAH');
define('ALAMAT_INSTANSI', 'Jalan Siliwangi No. 88 Telp (0232) 871046 Fax (0232) 871068 Kuningan 45612');
define('KOTA_SURAT',      'Kuningan');
define('UNIT_KERJA_TTD',  'Badan Pengelolaan Keuangan dan Aset Daerah');
define('JABATAN_TTD',     'Kepala Sub Bidang Pengendalian dan Pengamanan Aset');
define('JABATAN_KABID',   'Kepala Bidang Pengendalian dan Pengamanan Aset'); // sesuaikan dengan jabatan resmi
// Nomor surat pengantar. %d diisi nomor urut otomatis.
// Contoh hasil: 000.1.7.1 / 402 / Bid. Aset
define('NOMOR_SURAT_FORMAT', '000.1.7.1 / %d / Bid. Aset');
define('NOMOR_URUT_AWAL',    402);   // nomor pertama yang dibuat sistem (401 sudah dipakai surat contoh)
define('TUJUAN_SURAT',       'Kantor Samsat');
define('TUJUAN_UB',          'ub. Pelayanan Pajak Kendaraan Bermotor Daerah Wilayah Kabupaten Kuningan');

// --- Keamanan & batas ---
define('SESI_TIMEOUT',      1800);   // detik tidak aktif sebelum otomatis keluar (30 menit)
define('LOGIN_MAX_GAGAL',   5);      // percobaan login gagal sebelum diblokir sementara
define('LOGIN_BLOKIR_MENIT', 15);
define('UPLOAD_MAKS_BYTE',  2 * 1024 * 1024);   // 2 MB per berkas
define('PER_HALAMAN',       10);     // baris per halaman pada tabel

date_default_timezone_set('Asia/Jakarta');
