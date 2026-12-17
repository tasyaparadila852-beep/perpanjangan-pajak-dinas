-- ============================================================
-- Database: Perpanjangan Pajak Kendaraan Dinas - Kab. Kuningan (MySQL / MariaDB)
-- Import lewat phpMyAdmin (tab Import) atau HeidiSQL di Laragon.
--
-- PERINGATAN: file ini berisi DROP DATABASE. Hanya untuk instalasi BARU.
-- Semua akun contoh memakai kata sandi awal: 12345
-- ============================================================
DROP DATABASE IF EXISTS db_perpanjangan_pajak;
CREATE DATABASE db_perpanjangan_pajak CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE db_perpanjangan_pajak;

CREATE TABLE unit_pemohon (
  id_unit       VARCHAR(20)  PRIMARY KEY,
  nama_unit     VARCHAR(100) NOT NULL,
  username_unit VARCHAR(30)  NOT NULL UNIQUE,
  password_unit VARCHAR(255) NOT NULL,
  aktif         TINYINT(1)   NOT NULL DEFAULT 1,
  wajib_ganti   TINYINT(1)   NOT NULL DEFAULT 1
);

CREATE TABLE karyawan (
  id_karyawan VARCHAR(20)  PRIMARY KEY,
  nama        VARCHAR(100) NOT NULL,
  nip         VARCHAR(25)  NULL,
  username    VARCHAR(30)  NOT NULL UNIQUE,
  password    VARCHAR(255) NOT NULL,
  jabatan     VARCHAR(50)  NOT NULL,   -- 'Petugas BPKAD' / 'Kepala Sub Bidang' / 'Kepala Bidang' / 'Administrator'
  aktif       TINYINT(1)   NOT NULL DEFAULT 1,
  wajib_ganti TINYINT(1)   NOT NULL DEFAULT 1
);

-- Master kendaraan milik tiap unit. Unit memilih dari daftar ini saat mengajukan.
CREATE TABLE kendaraan (
  id_kendaraan VARCHAR(20) PRIMARY KEY,
  id_unit      VARCHAR(20) NOT NULL,
  no_polisi    VARCHAR(15) NOT NULL UNIQUE,
  merk         VARCHAR(50) NOT NULL,
  tahun        VARCHAR(4)  NOT NULL,
  no_rangka    VARCHAR(30) NOT NULL,
  no_mesin     VARCHAR(30) NOT NULL,
  aktif        TINYINT(1)  NOT NULL DEFAULT 1,
  FOREIGN KEY (id_unit) REFERENCES unit_pemohon(id_unit)
);

CREATE TABLE permohonan (
  no_permohonan  VARCHAR(20) PRIMARY KEY,           -- contoh: PMH-2026-0001
  id_unit        VARCHAR(20) NOT NULL,
  id_kendaraan   VARCHAR(20) NULL,
  merk           VARCHAR(50) NOT NULL,              -- salinan dari master saat diajukan
  tahun          VARCHAR(4)  NOT NULL,
  no_rangka      VARCHAR(30) NOT NULL,
  no_mesin       VARCHAR(30) NOT NULL,
  no_polisi      VARCHAR(15) NOT NULL,
  jatuh_tempo    DATE        NOT NULL,
  tgl_permohonan DATETIME    NOT NULL,
  status         VARCHAR(30) NOT NULL DEFAULT 'Menunggu',
  catatan        VARCHAR(255) NULL,
  FOREIGN KEY (id_unit) REFERENCES unit_pemohon(id_unit),
  FOREIGN KEY (id_kendaraan) REFERENCES kendaraan(id_kendaraan)
);

CREATE TABLE berkas (
  id_berkas     INT AUTO_INCREMENT PRIMARY KEY,
  no_permohonan VARCHAR(20)  NOT NULL,
  jenis         VARCHAR(30)  NOT NULL,
  nama_asli     VARCHAR(150) NOT NULL,
  nama_file     VARCHAR(80)  NOT NULL UNIQUE,
  tipe          VARCHAR(60)  NOT NULL,
  ukuran        INT          NOT NULL,
  tgl_upload    DATETIME     NOT NULL,
  FOREIGN KEY (no_permohonan) REFERENCES permohonan(no_permohonan)
);

CREATE TABLE verifikasi (
  id_verifikasi    INT AUTO_INCREMENT PRIMARY KEY,
  no_permohonan    VARCHAR(20)  NOT NULL UNIQUE,
  petugas          VARCHAR(100),
  tgl_verifikasi   DATE,
  hasil_verifikasi VARCHAR(30),
  keterangan       VARCHAR(255),
  id_karyawan      VARCHAR(20)  NOT NULL,
  FOREIGN KEY (no_permohonan) REFERENCES permohonan(no_permohonan),
  FOREIGN KEY (id_karyawan)   REFERENCES karyawan(id_karyawan)
);

CREATE TABLE surat_pengantar (
  no_permohonan VARCHAR(20)  PRIMARY KEY,
  no_surat      VARCHAR(50)  NOT NULL UNIQUE,       -- contoh: 000.1.7.1 / 402 / Bid. Aset
  tahun         INT          NOT NULL,
  urut          INT          NOT NULL,
  tgl_surat     DATE         NOT NULL,
  id_karyawan   VARCHAR(20)  NOT NULL,
  nama_ttd      VARCHAR(100) NOT NULL,
  nip_ttd       VARCHAR(25)  NULL,
  UNIQUE (tahun, urut),
  FOREIGN KEY (no_permohonan) REFERENCES permohonan(no_permohonan),
  FOREIGN KEY (id_karyawan)   REFERENCES karyawan(id_karyawan)
);

-- Pencatatan perpanjangan oleh Petugas BPKAD, lalu ditandatangani Kepala Bidang.
CREATE TABLE perpanjang_pajak (
  no_permohonan    VARCHAR(20) PRIMARY KEY,
  no_bukti         VARCHAR(50) NOT NULL,            -- nomor STNK baru / SKPD
  nominal          BIGINT      NOT NULL DEFAULT 0,
  berlaku_sampai   DATE,
  tgl_perpanjangan DATE,
  id_karyawan      VARCHAR(20) NOT NULL,            -- petugas yang mencatat
  id_kabid         VARCHAR(20) NULL,                -- kepala bidang yang menandatangani
  tgl_ttd          DATE        NULL,
  FOREIGN KEY (no_permohonan) REFERENCES permohonan(no_permohonan),
  FOREIGN KEY (id_karyawan)   REFERENCES karyawan(id_karyawan),
  FOREIGN KEY (id_kabid)      REFERENCES karyawan(id_karyawan)
);

CREATE TABLE arsip_laporan (
  id_arsip    INT AUTO_INCREMENT PRIMARY KEY,
  tgl_arsip   DATETIME     NOT NULL,
  periode     VARCHAR(60),
  jumlah      INT          NOT NULL,
  isi_laporan TEXT,
  dibuat_oleh VARCHAR(100)
);

CREATE TABLE log_aktivitas (
  id_log      INT AUTO_INCREMENT PRIMARY KEY,
  waktu       DATETIME     NOT NULL,
  role        VARCHAR(20),
  id_pengguna VARCHAR(20),
  nama        VARCHAR(100),
  aksi        VARCHAR(60)  NOT NULL,
  detail      VARCHAR(255),
  ip          VARCHAR(45)
);

CREATE TABLE login_gagal (
  id       INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL,
  ip       VARCHAR(45),
  waktu    DATETIME    NOT NULL
);

CREATE INDEX idx_permohonan_status ON permohonan (status);
CREATE INDEX idx_permohonan_unit   ON permohonan (id_unit);
CREATE INDEX idx_login_gagal       ON login_gagal (username, waktu);
CREATE INDEX idx_log_waktu         ON log_aktivitas (waktu);

-- ===== AKUN AWAL (sandi: 12345) =====
INSERT INTO unit_pemohon (id_unit,nama_unit,username_unit,password_unit) VALUES
 ('U01','Dinas Pendidikan','dinas','$2y$10$7N3X3XcS9eVpXogaqdaw9uU3acJpvnTZF2yznLBR3T/tyBWKGTWYi'),
 ('U02','Kantor Kecamatan Cilimus','cilimus','$2y$10$7N3X3XcS9eVpXogaqdaw9uU3acJpvnTZF2yznLBR3T/tyBWKGTWYi');

INSERT INTO karyawan (id_karyawan,nama,nip,username,password,jabatan) VALUES
 ('K01','Budi Santoso',NULL,'petugas','$2y$10$7N3X3XcS9eVpXogaqdaw9uU3acJpvnTZF2yznLBR3T/tyBWKGTWYi','Petugas BPKAD'),
 ('K02','Yuli Suciawati',NULL,'kasubbid','$2y$10$7N3X3XcS9eVpXogaqdaw9uU3acJpvnTZF2yznLBR3T/tyBWKGTWYi','Kepala Sub Bidang'),
 ('K03','Nama Kepala Bidang',NULL,'kabid','$2y$10$7N3X3XcS9eVpXogaqdaw9uU3acJpvnTZF2yznLBR3T/tyBWKGTWYi','Kepala Bidang'),
 ('K04','Administrator',NULL,'admin','$2y$10$7N3X3XcS9eVpXogaqdaw9uU3acJpvnTZF2yznLBR3T/tyBWKGTWYi','Administrator');

-- Data kendaraan contoh (ganti dengan data asli dari BPKAD)
INSERT INTO kendaraan (id_kendaraan,id_unit,no_polisi,merk,tahun,no_rangka,no_mesin) VALUES
 ('KD01','U01','BE 9999 ZZ','Toyota Innova','2021','MHFXX123456789','1TR-998877'),
 ('KD02','U01','BE 1234 AB','Toyota Avanza','2019','MHFXX987654321','1NR-112233'),
 ('KD03','U02','E 5555 KU','Yamaha 50C (T135HC)/SP','2011','MH350C001BK000001','50C000001');
