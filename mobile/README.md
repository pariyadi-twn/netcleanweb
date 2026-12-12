# NetClean Staff

Aplikasi Android staf NetClean memakai Flutter, Riverpod, Drift, dan secure storage.

## Local verification

```bash
flutter pub get
flutter analyze
flutter test
flutter build apk --debug --dart-define=API_BASE_URL=http://10.0.2.2:8000/api/v1
```

Build APK UAT staging:

```bash
flutter build apk --release --dart-define=API_BASE_URL=https://staging.netclean.id/api/v1
```

APK universal tersedia di `build/app/outputs/flutter-apk/app-release.apk`. CI memverifikasi arsip APK sebelum mengunggah artifact `netclean-staff-staging-release`. Naikkan build number di `pubspec.yaml` untuk setiap APK baru yang akan dipasang sebagai pembaruan. Keystore, `key.properties`, dan `local.properties` tidak boleh dimasukkan ke repository.

## Scan kamera

- Tombol **Scan kamera** tersedia di layar Scan, layar Operasi, dan dialog serah terima bag.
- Izin kamera diminta saat scanner pertama kali dibuka. Jika ditolak, gunakan **Masukkan manual** atau aktifkan izin dari Setelan aplikasi.
- Scanner menerima QR nota dan label bag. QR tracking pelanggan tidak dipakai untuk membuka data internal.
- Di perangkat tanpa kamera, input manual tetap menjadi fallback.

## Pembayaran saat pengambilan

Order dapat dibuat tanpa pembayaran dan struk awal dicetak dengan status belum dibayar. Setelah produksi selesai, kasir atau supervisor membuka detail pesanan atau layar Operasi, lalu menekan **Catat pembayaran**.

- **Tunai** memerlukan shift kas terbuka; aplikasi menampilkan kembalian.
- **Transfer** tidak memerlukan shift kas.
- **QRIS** memakai standee fisik di outlet. Kasir menunjukkan standee, memverifikasi notifikasi pembayaran pelanggan, mengisi ID transaksi QRIS bila ada, lalu menekan konfirmasi.
- Handover tetap diblokir sampai saldo nol. Jika pengguna tidak berhak mencatat pembayaran, arahkan ke kasir atau supervisor.
- QRIS statis dicatat sebagai `qris_manual` dan tidak membuat cash entry; settlement otomatis belum tersedia.
- QRIS memerlukan migration dan deploy backend terbaru. APK ini tetap dapat memakai tunai/transfer pada backend lama, tetapi QRIS baru aktif setelah backend diperbarui.

## Printer thermal

Printer P0 yang didukung: Eppos 80 mm, Smartcom portable 80 mm, dan Eppos 58 mm. Koneksi P0 memakai Bluetooth Classic. Plugin printer meminta izin `BLUETOOTH_CONNECT` dan `BLUETOOTH_SCAN` pada Android 12+; aplikasi tidak meminta izin lokasi.

1. Nyalakan printer dan pasangkan lewat **Setelan Bluetooth Android**.
2. Buka **Pengaturan printer** dari pratinjau nota.
3. Izinkan **Nearby devices** saat diminta.
4. Pilih printer, pilih lebar 80 mm atau 58 mm, lalu tekan **Tes cetak**.
5. Dari detail pesanan atau nota, tekan **Pratinjau & cetak** untuk memeriksa nota sebelum mencetak.

Printer default dan lebar kertas disimpan di secure storage perangkat. Cetak ulang membuat attempt baru dan tidak membuat order atau pembayaran baru. Jika Bluetooth mati, printer belum dipasangkan, atau kertas habis, aplikasi menampilkan pesan dan mencatat attempt gagal bila permintaan cetak sudah dikirim.

Catatan: ML Kit menggunakan model bundled agar scan tetap bekerja tanpa unduhan pertama; ukuran APK bertambah sekitar 3–10 MB.
