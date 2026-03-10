-- ============================================
-- SIPES - Sistem Informasi Perizinan Siswa
-- Database Schema
-- ============================================

CREATE DATABASE IF NOT EXISTS sipes CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE sipes;

-- Tabel kelas
CREATE TABLE kelas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama_kelas VARCHAR(20) NOT NULL,
    tingkat ENUM('10','11','12') NOT NULL,
    jurusan VARCHAR(50),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Tabel users
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('siswa','guru','admin') NOT NULL,
    nama_lengkap VARCHAR(100) NOT NULL,
    email VARCHAR(100),
    aktif TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Tabel siswa
CREATE TABLE siswa (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    nis VARCHAR(20) NOT NULL UNIQUE,
    kelas_id INT NOT NULL,
    jenis_kelamin ENUM('L','P') NOT NULL,
    no_hp VARCHAR(15),
    alamat TEXT,
    foto VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (kelas_id) REFERENCES kelas(id)
) ENGINE=InnoDB;

-- Tabel izin
CREATE TABLE izin (
    id INT AUTO_INCREMENT PRIMARY KEY,
    siswa_id INT NOT NULL,
    jenis_izin ENUM('sakit','keperluan_keluarga','kegiatan_sekolah','lainnya') NOT NULL,
    tanggal_mulai DATE NOT NULL,
    tanggal_selesai DATE NOT NULL,
    alasan TEXT NOT NULL,
    bukti_file VARCHAR(255),
    status ENUM('pending','disetujui','ditolak') DEFAULT 'pending',
    catatan_guru TEXT,
    diproses_oleh INT,
    diproses_pada TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (siswa_id) REFERENCES siswa(id) ON DELETE CASCADE,
    FOREIGN KEY (diproses_oleh) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Tabel logs
CREATE TABLE logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    aksi VARCHAR(100) NOT NULL,
    keterangan TEXT,
    ip_address VARCHAR(45),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ============================================
-- DATA AWAL
-- ============================================

-- Kelas
INSERT INTO kelas (nama_kelas, tingkat, jurusan) VALUES
('X-RPL-1', '10', 'Rekayasa Perangkat Lunak'),
('X-TKJ-1', '10', 'Teknik Komputer Jaringan'),
('XI-RPL-1', '11', 'Rekayasa Perangkat Lunak'),
('XI-TKJ-1', '11', 'Teknik Komputer Jaringan'),
('XII-RPL-1', '12', 'Rekayasa Perangkat Lunak'),
('XII-TKJ-1', '12', 'Teknik Komputer Jaringan');

-- Users (password: admin123, guru123, siswa123 - bcrypt hash)
INSERT INTO users (username, password, role, nama_lengkap, email) VALUES
('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', 'Administrator BK', 'admin@sipes.sch.id'),
('guru_piket', '$2y$10$8K1p/a0dR1xqM8K2yI1Zl.GwInuXJqn1Sz.GbCj.O3hAFY1v2aw6', 'guru', 'Budi Santoso, S.Pd', 'guru@sipes.sch.id'),
('siswa01', '$2y$10$TKh8h.UHF/BSk4lx8hN1b.rPDDL3fT1Gv2VY7TgUb.tFJfS5wm1q', 'siswa', 'Ahmad Fajar', 'ahmad@student.sch.id'),
('siswa02', '$2y$10$TKh8h.UHF/BSk4lx8hN1b.rPDDL3fT1Gv2VY7TgUb.tFJfS5wm1q', 'siswa', 'Siti Rahayu', 'siti@student.sch.id');

-- ⚠️ SETELAH IMPORT SQL INI:
-- Jalankan http://localhost/sipes/setup_password.php untuk set password berikut:
-- Admin:      admin      / admin123
-- Guru Piket: guru_piket / guru123
-- Siswa:      siswa01    / siswa123
-- Siswa:      siswa02    / siswa123

-- Siswa
INSERT INTO siswa (user_id, nis, kelas_id, jenis_kelamin, no_hp) VALUES
(3, '2024001', 1, 'L', '081234567890'),
(4, '2024002', 1, 'P', '081234567891');

-- Contoh data izin
INSERT INTO izin (siswa_id, jenis_izin, tanggal_mulai, tanggal_selesai, alasan, status) VALUES
(1, 'sakit', '2024-01-15', '2024-01-16', 'Demam tinggi dan perlu istirahat', 'disetujui'),
(1, 'keperluan_keluarga', '2024-01-20', '2024-01-20', 'Acara pernikahan keluarga', 'pending'),
(2, 'sakit', '2024-01-18', '2024-01-18', 'Sakit kepala', 'ditolak');
