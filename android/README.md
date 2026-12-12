# TSA HRIS untuk Android

Aplikasi Kotlin untuk karyawan, atasan, dan HR. Tampilannya mengikuti web, dan menunya mengikuti role akun yang masuk.

- Semua karyawan: absen dengan GPS dan foto, riwayat dan koreksi absensi, cuti, izin, lembur, kasbon dengan tanda tangan, permintaan aset, slip gaji.
- Atasan dan HR: kehadiran tim, serta menyetujui atau menolak pengajuan dan koreksi.
- Gudang, Finance, dan Super Admin: tab Aset berisi ringkasan, aset tersedia, pencarian dan rincian aset, serta permintaan aset dari karyawan.
- Tab Menu untuk akun yang punya akses lebih dari layanan mandiri (Super Admin, HR, Finance, Gudang, CEO, CFO, CTO). Isinya semua modul, pengaturan, dan laporan yang boleh dibuka akun itu, diambil dari izin di Role & akses (`App\Services\MobileMenu`). Halaman yang belum dibuat native, misalnya data karyawan, penggajian, pengaturan HRIS dan aset, laporan, serta Role & akses, dibuka dari web di dalam aplikasi lewat tautan masuk sekali pakai (`POST /api/mobile/web-link`, berlaku 1 menit). Di aplikasi, halaman web tampil tanpa header dan sidebar. Ekspor Excel disimpan ke folder Download.
- Semua akun: ganti password, tampilan terang atau gelap, dan notifikasi (persetujuan, keputusan, aset, gaji). Notifikasi tidak memakai layanan push: aplikasi memeriksa server tiap menit saat terbuka dan sekitar 15 menit sekali lewat JobScheduler saat tertutup, jadi bisa terlambat beberapa menit.

## Build

Butuh JDK 17. Gradle dan Android SDK sudah ada di `tools` dan `sdk`. Jalankan dari folder `android`:

```
tools\gradle-8.11.1\bin\gradle.bat assembleDebug -PapiBaseUrl=http://127.0.0.1:8000/api/mobile
```

Hasilnya di `app/build/outputs/apk/debug/app-debug.apk`. Pasang dengan:

```
adb install -r app\build\outputs\apk\debug\app-debug.apk
```

Tanpa `-PapiBaseUrl`, build debug memakai `http://10.0.2.2:8000/api/mobile`, yaitu komputer ini dilihat dari emulator, sedangkan build release (`assembleRelease`) memakai server produksi `https://trivohub.tigasinergyabadi.net/api/mobile`. Build release gagal bila `-PapiBaseUrl` bukan `https://`. Alamat `127.0.0.1` di HP membutuhkan `adb reverse tcp:8000 tcp:8000`; langkah lengkapnya ada di [AKSES-LOKAL.md](../AKSES-LOKAL.md).

## Debug dan release

| | Debug | Release |
| --- | --- | --- |
| Akun demo di halaman masuk | Ada | Tidak ada |
| Alamat server | Bisa diganti di halaman masuk | Tetap: `-PapiBaseUrl`, atau server produksi bila kosong |
| HTTP tanpa enkripsi | Boleh | Ditolak, wajib HTTPS |

Build release ditandatangani dengan kunci di `keystore.properties`. Pakai kunci yang sama untuk setiap versi supaya aplikasi bisa diperbarui tanpa dihapus dulu.
