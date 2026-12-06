# Daftar Temuan Bug RuangMagang

**Status:** daftar awal untuk ditinjau reviewer. Ini bukan klaim bahwa semua bug sudah pernah dilaporkan pengguna. Pemeriksaan dilakukan pada source code dan endpoint deployment yang dapat diakses; kode belum diubah dan issue GitHub belum dibuat.

## Temuan

### 1. Endpoint lowongan publik membocorkan email dan nomor telepon akun unit
- **Prioritas:** P1
- **Lokasi:** `backend/routes/api.php:20-22`, `backend/app/Http/Controllers/InternshipController.php:13-15`, `backend/app/Models/User.php:44-49`.
- **Masalah:** Route daftar lowongan dapat diakses tanpa autentikasi dan memuat relasi `campusUnit` sebagai model `User`. Email dan telepon tidak disembunyikan dari serialisasi; respons API deployment juga mengembalikan data kontak tersebut.
- **Solusi:** Kembalikan hanya field publik yang diperlukan melalui API Resource/DTO, atau gunakan query kolom terbatas. Jangan sertakan email dan telepon dalam respons lowongan publik.

### 2. API daftar lowongan turut mengembalikan lowongan yang sudah ditutup
- **Prioritas:** P2
- **Lokasi:** `backend/app/Http/Controllers/InternshipController.php:13-27`.
- **Masalah:** Query publik tidak memfilter `is_open`; pemeriksaan endpoint deployment menunjukkan data lowongan tertutup ikut dikirim. Frontend saat ini menyaringnya sendiri, tetapi klien API lain tetap menerima lowongan yang tidak aktif.
- **Solusi:** Filter `is_open = true` untuk daftar publik, dan sediakan filter khusus yang hanya dapat digunakan unit kampus/admin bila perlu melihat lowongan tertutup.

### 3. Kartu dan detail lowongan tidak menampilkan unit yang membuka lowongan
- **Prioritas:** P2
- **Lokasi:** `frontend/src/components/internships/InternshipCard.vue:23-25`, `frontend/src/views/InternshipsView.vue:157-162`.
- **Masalah:** Kedua tampilan hanya menampilkan teks generik “Unit kampus”, padahal respons API memuat relasi unit. Mahasiswa tidak dapat membedakan siapa penyelenggara lowongan.
- **Solusi:** Muat profil unit bersama lowongan dan tampilkan nama unit sebenarnya pada kartu serta detail.

### 4. Pencarian berdasarkan nama unit tidak berfungsi
- **Prioritas:** P2
- **Lokasi:** `frontend/src/views/InternshipsView.vue:21-29`; placeholder pencarian di `frontend/src/components/internships/InternshipsHeading.vue:13`.
- **Masalah:** Placeholder menjanjikan pencarian posisi atau unit, tetapi pencarian hanya memeriksa judul, deskripsi, dan `campus_unit_id`. Nama unit yang ditampilkan kepada pengguna tidak dicari.
- **Solusi:** Sertakan nama unit/profil unit dalam data pencarian dan uji pencarian dengan nama unit yang terlihat pada UI.

### 5. Kuota dapat terlampaui saat pendaftar diterima
- **Prioritas:** P1
- **Lokasi:** `backend/app/Http/Controllers/InternshipApplicationController.php:92-119`.
- **Masalah:** Endpoint mengizinkan unit menerima pendaftar tanpa menghitung jumlah aplikasi berstatus `accepted`; jumlah mahasiswa yang diterima dapat melebihi `internship.quota`.
- **Solusi:** Saat mengubah status menjadi `accepted`, hitung penerimaan secara atomik dan tolak perubahan jika kuota sudah penuh. Gunakan transaksi/locking agar dua penerimaan bersamaan tidak melewati kuota.

### 6. Pendaftaran ganda masih mungkin terjadi pada request bersamaan
- **Prioritas:** P1
- **Lokasi:** `backend/app/Http/Controllers/InternshipApplicationController.php:69-84`; `backend/database/migrations/2026_10_14_111444_create_internship_applications_table.php:14-31`.
- **Masalah:** Duplikasi hanya diperiksa dengan query `exists()` sebelum insert. Tidak ada unique constraint gabungan `internship_id` dan `student_id`, sehingga dua request bersamaan dapat membuat dua lamaran.
- **Solusi:** Tambahkan unique index gabungan pada database dan tangani pelanggaran constraint sebagai respons “sudah mendaftar”.

### 7. CV lamaran tersimpan di disk publik
- **Prioritas:** P1
- **Lokasi:** `backend/app/Http/Controllers/InternshipApplicationController.php:60-62`, `backend/config/filesystems.php:41-47,76-78`.
- **Masalah:** CV disimpan pada disk `public` dan URL file dimasukkan ke data lamaran. Siapa pun yang memperoleh URL dapat membuka dokumen tanpa pemeriksaan hak akses.
- **Solusi:** Simpan CV di disk privat dan layani melalui endpoint terautentikasi yang memeriksa bahwa pemohon atau unit pemilik lamaran berhak mengaksesnya.

### 8. CV terunggah walaupun pengajuan akhirnya ditolak
- **Prioritas:** P2
- **Lokasi:** `backend/app/Http/Controllers/InternshipApplicationController.php:60-76`.
- **Masalah:** File ditulis sebelum pengecekan lowongan masih terbuka dan sebelum pengecekan pendaftaran duplikat. Request yang ditolak meninggalkan file CV tanpa rekaman lamaran.
- **Solusi:** Lakukan seluruh pemeriksaan terlebih dahulu, baru simpan file; bila proses penyimpanan database gagal, hapus file yang sudah dibuat.

### 9. Status lamaran yang sudah diputuskan dapat diubah kembali
- **Prioritas:** P2
- **Lokasi:** `backend/app/Http/Controllers/InternshipApplicationController.php:94-118`.
- **Masalah:** Unit pemilik dapat mengubah status lamaran apa pun menjadi diterima, ditolak, atau dibatalkan. Endpoint tidak membatasi perubahan ke status awal `waiting`, walaupun UI hanya menyediakan aksi untuk lamaran yang masih menunggu.
- **Solusi:** Tegakkan transisi status di backend: hanya `waiting` yang boleh diputuskan; batasi pembatalan sesuai aturan bisnis dan tolak perubahan status final.

### 10. Pengguna tidak dapat menyimpan ulang email miliknya sendiri
- **Prioritas:** P2
- **Lokasi:** `backend/app/Http/Requests/auth/UpdateRequest.php:26-31`, `backend/app/Http/Controllers/AuthController.php:154-159`.
- **Masalah:** Validasi email memakai `unique:users,email` tanpa mengecualikan akun yang sedang login. Mengirim email yang sama dengan email saat ini ditolak sebagai duplikat.
- **Solusi:** Gunakan aturan `unique` yang mengabaikan ID pengguna terautentikasi, sambil tetap menolak email yang dipakai akun lain.

### 11. Perubahan satu tanggal dapat membuat rentang magang tidak valid
- **Prioritas:** P2
- **Lokasi:** `backend/app/Http/Requests/internship/UpdateRequest.php:25-34`.
- **Masalah:** Validasi `end_date` hanya membandingkan dengan `start_date` yang dikirim pada request yang sama. Request yang hanya mengubah salah satu tanggal dapat menghasilkan `end_date < start_date` berdasarkan tanggal yang tersimpan.
- **Solusi:** Validasi rentang tanggal efektif setelah menggabungkan nilai baru dengan nilai tersimpan, lalu tolak pembaruan jika tanggal selesai mendahului tanggal mulai.

## Batas pemeriksaan

URL frontend yang tercantum di README berhasil dibuka pada 16 November 2026, jadi tidak dimasukkan sebagai bug. Temuan nomor 1 dikonfirmasi melalui respons endpoint deployment; temuan nomor 2 juga terlihat pada data yang dikembalikan endpoint tersebut. Temuan lainnya berasal dari penelusuran source code dan perlu direproduksi/dikonfirmasi reviewer sebelum dibuat sebagai issue GitHub. Belum ada perbaikan kode maupun issue GitHub yang dibuat pada tahap daftar awal ini.
