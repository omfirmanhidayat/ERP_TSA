# Akses lokal dan data demo

Nyalakan MySQL di Laragon, jalankan `php artisan serve` dari folder proyek, lalu buka <http://127.0.0.1:8000/login>. Pilih salah satu akun demo di halaman masuk; username dan kata sandinya terisi sendiri.

Kata sandi semua akun demo: `LocalDemo!2026`

| Username | Role | Yang bisa dilakukan |
| --- | --- | --- |
| `admin.demo` | Super Admin | Semua menu HRIS dan Aset, ditambah **Role & akses**. Akun ini tidak punya data karyawan, jadi tidak bisa absen. |
| `hr.demo` | HR Admin | Karyawan, kehadiran, pengajuan, kasbon, penggajian, dan pengaturan, ditambah absensi dan slip gajinya sendiri. |
| `finance.demo` | Finance, Atasan | Periode gaji, daftar dan ekspor kasbon, melihat aset, dan mencatat depresiasi bulanan. |
| `warehouse.demo` | Warehouse | Modul Aset: aset masuk dan keluar, serah terima ke karyawan, penyesuaian, aset hilang, pengaturan kategori, item, dan cabang, serta menyetujui permintaan aset dari karyawan. |
| `atasan.demo` | Atasan | Kehadiran timnya, menyetujui koreksi dan pengajuan tim, serta absensi dan slip gajinya sendiri. |
| `karyawan.demo` | Karyawan | Absensi dan slip gajinya sendiri. Pengajuan cuti, izin, lembur, kasbon, dan permintaan aset lewat aplikasi Android. Menu Aset saya di web. |

## Role & akses

Menu **Pengaturan > Role & akses** (juga di menu akun kanan atas) hanya muncul untuk Super Admin dan role yang diberi centang *Atur role & akses* oleh Super Admin, misalnya CEO, CFO, atau CTO.

- **Akses per role**: centang menu dan tindakan untuk setiap role, lalu Simpan akses. Role CEO, CFO, dan CTO sudah dibuat dengan akses lihat saja; tambah role lain lewat tombol Tambah role.
- **Akun & role**: beri, ganti, atau cabut role akun lain. Akun tanpa role tetap bisa masuk dan memakai fitur karyawan.
- Hanya Super Admin yang bisa memberi atau mencabut role Super Admin dan role yang bisa mengatur akses. Role akun sendiri tidak bisa diubah.
- HR tetap membuat akun login dan mengatur ulang password di tab Akun karyawan, tetapi tidak lagi memilih role. Akun baru otomatis Karyawan, atau Atasan bila sudah punya bawahan.

Setelah memperbarui kode, jalankan sekali:

```
php artisan migrate
php artisan db:seed --class=RoleSeeder
```

RoleSeeder hanya menambah yang baru dan tidak menimpa akses yang sudah diatur di halaman Role & akses.

## Akun, tampilan, dan notifikasi

- Ganti password: menu akun kanan atas > Ganti password, atau Akun > Ganti password di aplikasi. Setelah diganti, aplikasi di ponsel lain ikut keluar.
- Tampilan Terang, Gelap, atau Otomatis: di halaman masuk dan menu akun (web), serta Akun > Tampilan (aplikasi).
- Notifikasi muncul di lonceng web dan di aplikasi Android: pengajuan yang menunggu persetujuan, keputusan atas pengajuan, koreksi absen, aset yang diserahkan, dan gaji yang sudah dibayar. Aplikasi memeriksa setiap menit saat terbuka dan sekitar 15 menit sekali saat tertutup.

## Mengisi ulang data demo

```
php artisan db:seed --class=DemoSeeder
```

Perintah ini mengisi ulang absensi sampai hari ini, pengajuan, gaji bulan lalu, dan periode gaji bulan berjalan. **Absensi, koreksi, dan pengajuan milik karyawan demo dihapus lalu dibuat baru**, termasuk yang Anda masukkan sendiri saat mencoba. Karyawan di luar data demo (email selain `@demo.tsa.test`) dan alur persetujuan yang sudah Anda ubah tidak disentuh.

Data aset ikut dibuat ulang: kategori, item, dan cabang diperbarui, sedangkan semua unit aset, transaksi, depresiasi, dan permintaan aset dihapus lalu dibuat baru. Untuk mengisi ulang data aset saja, tanpa menyentuh absensi dan pengajuan:

```
php artisan db:seed --class=AssetDemoSeeder
```

## Menyambungkan HP

Lewat wireless debugging, tanpa mengubah server. Ulangi setiap kali wireless debugging terputus:

1. Di HP, buka Opsi pengembang > Wireless debugging dan lihat alamat IP beserta port-nya.
2. Jalankan `adb connect <IP>:<port>`.
3. Jalankan `adb reverse tcp:8000 tcp:8000`.

Lewat Wi-Fi yang sama, tanpa kabel maupun adb:

1. Jalankan `php artisan serve --host=0.0.0.0` dan izinkan PHP di Windows Firewall untuk jaringan privat.
2. Cari IP komputer dengan `ipconfig`.
3. Di halaman masuk aplikasi, ketuk baris "Server" dan isi `http://<IP komputer>:8000/api/mobile`.

Absen hanya diterima di dalam radius lokasi kerja. Koordinat bawaan hanya contoh, jadi sebelum mencoba absen ubah dulu koordinatnya di menu Lokasi kerja sebagai `hr.demo`.

Akun dan data ini hanya untuk pengembangan lokal. `DemoSeeder` menolak berjalan di luar lingkungan lokal; jangan memakai database ini untuk produksi.
