# Data demo untuk pemeriksaan tampilan

Database khusus bernama `wms_ui_demo`, terpisah dari database kerja. Suite tes menolak database ini, jadi isinya tidak ikut terhapus.

## Memulihkan data (satu perintah)

```
php artisan wms:demo-pulihkan
```

Perintah ini membuat `wms_ui_demo` bila belum ada, menghapus seluruh isinya, mengisi ulang data dummy, lalu memeriksa invarian. Ia menolak berjalan bila aplikasi berstatus production. Nama database demo tertulis tetap di kode; `.env` tidak perlu diubah.

## Menyalakan server demo (port 8894)

```
php artisan wms:demo-server
```

Buka `http://127.0.0.1:8894`. Akun masuk mengikuti `database/seeders/UserSeeder.php`. Hentikan dengan Ctrl+C.

## Isi

- Retur pembelian: nota menunggu, disetujui, ditolak, retur dibalik, dan retur yang pembalikannya menunggu persetujuan.
- LPB dan pemakaian barang yang pembalikannya menunggu persetujuan.
- Nota diskon pembelian: menunggu, disetujui (tiga jenis), dibalik, batal. PPN impor. Revisi PO.
- Penjualan: faktur banyak baris, retur jual (nota menunggu, disetujui, ditolak), saldo pelanggan, faktur lunas, sebagian, belum dibayar, draf, surat jalan draf dan sudah dikirim.
- Pemeriksaan Consider, transfer gudang, pelepasan aset.
- Teks sangat panjang (pemasok, pelanggan, bahan, alasan) dan data kosong (pemasok, pelanggan, gudang, bahan tanpa transaksi).

## Belum terisi

Lampiran dokumen (berkasnya disimpan di `storage` yang dipakai bersama aplikasi kerja), kapitalisasi aset, dan kompensasi kerugian fiskal.

## Kode

- `database/seeders/UiDemoSeeder.php`: data dibuat lewat route aplikasi, jadi jurnal dan stok mengikuti aturan yang sama dengan pemakaian biasa. Seeder menolak database selain `wms_ui_demo`.
- `app/Console/Commands/PulihkanDataDemo.php` dan `JalankanServerDemo.php`.
