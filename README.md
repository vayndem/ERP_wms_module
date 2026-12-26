<div align="center">

# 🏭 ERP · Modul WMS

### Procure-to-Pay · Order-to-Cash · Make-to-Order, dalam satu modul ERP

Warehouse • Procurement • Sales • Production • Finance • Accounting — satu alur terkontrol, langsung terintegrasi ke jurnal akuntansi.

[![Laravel](https://img.shields.io/badge/Laravel-12.69-FF2D20?style=for-the-badge&logo=laravel&logoColor=white)](https://laravel.com)
[![PHP](https://img.shields.io/badge/PHP-8.3-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://php.net)
[![MySQL](https://img.shields.io/badge/MySQL-Database-4479A1?style=for-the-badge&logo=mysql&logoColor=white)](https://www.mysql.com)
[![Tailwind](https://img.shields.io/badge/Tailwind%20%2B%20daisyUI%20%2B%20Alpine-UI-38BDF8?style=for-the-badge&logo=tailwindcss&logoColor=white)](https://tailwindcss.com)
[![Tests](https://img.shields.io/badge/tests-380%20passed-22C55E?style=for-the-badge&logo=php&logoColor=white)](#-pengujian)

</div>

<br>

> 🧩 **Bukan WMS berdiri sendiri.** Setiap pergerakan gudang — terima barang, pakai barang, retur, opname — langsung memengaruhi hutang dan general ledger secara real-time (*perpetual inventory*), bukan sekadar catatan administratif yang diserahkan ke sistem finansial lain.

<br>

## 📋 Daftar Isi

| | | | |
|---|---|---|---|
| [📦 Gambaran Umum](#-gambaran-umum) | [🏗️ Standar Arsitektur](#️-standar-arsitektur) | [🔀 Alur Bisnis](#-alur-bisnis) | [🔄 Lifecycle Dokumen](#-lifecycle-dokumen) |
| [🧩 Modul Aktif](#-modul-aktif) | [🏬 Multi Gudang](#-multi-gudang) | [🏭 Gudang Produksi](#-gudang-produksi) | [👥 Role & Akses](#-role--akses) |
| [🔑 Akun Development](#-akun-development) | [⚙️ Menjalankan Lokal](#️-menjalankan-secara-lokal) | [✅ Pengujian](#-pengujian) | [🚀 Deployment](#-catatan-deployment) |
| [🎬 Alur Per User](#-alur-per-user-dari-awal-sampai-akhir) | | | |

<br>

## 📦 Gambaran Umum

**ERP · Modul WMS** menghubungkan proses:

<div align="center">

**Beli:** `📝 Request` → `🛒 PO` → `📥 LPB` → `🏬 Multi Gudang` → `🔧 NPK` → `🧾 Faktur Pembelian` → `💳 Pembayaran`

**Jual:** `👤 Pelanggan` → `📋 Pesanan Penjualan` → `🚚 Surat Jalan` → `🧾 Faktur Penjualan` → `💰 Penerimaan` → `⏳ Umur Piutang`

**Produksi:** `📋 Pesanan Penjualan` → `🏭 Perintah Kerja` → `🔧 NPK ke WIP` → `✅ Selesai` → `🚚 Surat Jalan`  ·  standar `🧩 BOM` → `📐 Varians Pemakaian`

`📚 Semuanya bermuara ke Jurnal Akuntansi`

</div>

Dokumen operasional tidak berhenti sebagai catatan administratif — LPB, NPK, surat jalan, faktur, pembayaran, perintah kerja, dan stock opname ikut memengaruhi stok, nilai persediaan, hutang, piutang, barang dalam proses, dan general ledger **di saat yang sama**.

<br>

## 🏗️ Standar Arsitektur

- 🗂️ Route dipisahkan per domain — `routes/auth.php`, `warehouse.php`, `procurement.php`, `finance.php`, `accounting.php`, `assets-and-services.php`, `sales.php`.
- 🎯 Controller = HTTP orchestration saja; validasi wajib di `app/Http/Requests`, proses lintas model di `app/Services`.
- 🔐 Policy ditemukan otomatis lewat konvensi Laravel. Gate hanya untuk capability lintas model.
- 🔡 Nama class dan file mengikuti PSR-4 dengan casing identik.
- 🏷️ Nama tabel plural `snake_case`; foreign key baru memakai pola `<model>_id`.
- 🔢 Kuantitas `DECIMAL(18,6)`, unit cost `DECIMAL(18,4)`, uang `DECIMAL(18,2)`, tarif `DECIMAL(8,4)` — tidak ada floating point untuk data bisnis.
- 🔒 Status database selalu machine code UPPERCASE. Label Bahasa Indonesia hanya di presentation layer.
- 🚫 Dokumen posted tidak diedit/dihapus — koreksi lewat void/reversal + audit metadata + jurnal pembalik.

> Architecture test menjaga aturan ini agar nama legacy, floating point data bisnis, inline validation, route monolitik, dan class/file mismatch tidak masuk kembali.

Pemeriksaan casing yang sama dengan runner Linux, dijalankan dari Windows:

```bash
composer test:case-sensitive
```

Menjalankan strict PSR-4 Composer + membandingkan casing class, import `App\...`, nama file lokal, dan path yang benar-benar disimpan Git.

<br>

## 🔀 Alur Bisnis

### Diagram alur

```mermaid
flowchart LR
    A["📝 Request Barang"] --> B["✅ Approval"]
    B --> C["🛒 Purchase Order"]
    C --> D["📥 LPB / Penerimaan"]
    D --> E["🏬 Stok + Layer FIFO"]
    E --> F["🔧 NPK / Pemakaian"]
    D --> G["🧾 Faktur Pembelian"]
    G --> H["🕵️ Approval Manager"]
    H --> I["💳 Pembayaran"]
    F --> J["📚 Jurnal Akuntansi"]
    I --> J

    L["👤 Pelanggan"] --> M["📋 Pesanan Penjualan"]
    M --> N["🏭 Perintah Kerja"]
    F --> N
    N --> O["🔨 Barang Dalam Proses"]
    E --> P["🚚 Surat Jalan"]
    M --> P
    O --> P
    P --> Q["🧾 Faktur Penjualan"]
    Q --> R["💰 Penerimaan Pembayaran"]
    P --> J
    Q --> J
    R --> J

    J --> K["📊 Laporan Keuangan"]

    style A fill:#38BDF8,color:#0B1120
    style B fill:#FBBF24,color:#0B1120
    style C fill:#818CF8,color:#0B1120
    style D fill:#34D399,color:#0B1120
    style E fill:#34D399,color:#0B1120
    style F fill:#F472B6,color:#0B1120
    style G fill:#FB923C,color:#0B1120
    style H fill:#FBBF24,color:#0B1120
    style I fill:#FB923C,color:#0B1120
    style J fill:#A78BFA,color:#0B1120
    style K fill:#22C55E,color:#0B1120
    style L fill:#38BDF8,color:#0B1120
    style M fill:#818CF8,color:#0B1120
    style N fill:#F472B6,color:#0B1120
    style O fill:#F472B6,color:#0B1120
    style P fill:#34D399,color:#0B1120
    style Q fill:#FB923C,color:#0B1120
    style R fill:#FB923C,color:#0B1120
```

### Tabel alur

| # | Tahap | Aktor | Dokumen/Aksi | Output |
|:-:|---|---|---|---|
| 1 | 📝 Request | Semua role *kecuali* Purchasing | Material Request | Kebutuhan tercatat, status `PENDING` |
| 2 | ✅ Approval | Purchasing / Accounting | — | Status `APPROVED`; bahan baru otomatis dibuat kalau belum ada di master |
| 3 | 🛒 Purchase Order | Purchasing / Accounting | PO | Komitmen pembelian ke supplier |
| 4 | 📥 Penerimaan | Warehouse / Purchasing | LPB / BAP | Stok + layer FIFO terbentuk, jurnal Persediaan ↔ GRNI |
| 5 | 🔧 Pemakaian | Warehouse / Produksi | NPK | Layer FIFO berkurang, jurnal Beban ↔ Persediaan |
| 6 | 🧾 Invoice | Purchasing / Accounting | Faktur Pembelian | GRNI → Hutang Usaha, status `PENDING_APPROVAL` |
| 7 | 🕵️ Approval Invoice | **Accounting Manager** | — | Invoice diposting ke jurnal, siap dibayar (maker-checker) |
| 8 | 💳 Pembayaran | Finance | Pembayaran Faktur | Hutang berkurang, jurnal Kas/Bank, PPh dipotong |
| 9 | 📊 Pelaporan | Accounting | Laporan Keuangan | Lima laporan PSAK 1 (Laba Rugi, Neraca, Arus Kas, Perubahan Ekuitas, CALK) plus Neraca Saldo & Buku Besar — HTML/PDF/Excel |

<br>

## 🎬 Alur Per User: dari awal sampai akhir

Enam lembar animasi di bawah menggambarkan satu perjalanan utuh, dari akun pertama sampai laporan keuangan. Setiap kotak memuat nama dokumen dan **role yang boleh mengerjakannya**. Siapa boleh apa dibaca dari policy di `app/Policies` dan gate di `app/Providers/AuthServiceProvider.php`; kalau dokumen dan kode berbeda, kode yang benar. Sumber gambar: `docs/alur/alur.js`, dirender ulang setiap alur atau hak akses berubah.

### Lembar 1: Persiapan

![Persiapan: akun, gudang, master](docs/alur/setup.gif)

| Langkah | Role | Yang dikerjakan |
|:-:|---|---|
| 1 | 👑 Super Admin | Membuat, mengubah, dan menonaktifkan akun. Policy `UserPolicy` menolak semua role lain. |
| 2 | 👑 Super Admin | Memberi satu role (0 sampai 6) ke tiap akun. |
| 3 | 📦 Warehouse | Membuat gudang dan membagi gudang ke operator (**Pembagian Gudang**). Operator baru mulai dengan nol gudang. |
| 4 | 🛍️ Purchasing | Mengisi master supplier. Master bahan boleh diisi Purchasing, Warehouse, atau Accounting. |
| 5 | 📊 Accounting | Menyiapkan bagan akun (COA), mapping, tarif pajak, dan kunci periode. |

### Lembar 2: Alur beli

![Alur beli: dari request sampai bayar](docs/alur/beli.gif)

| # | Dokumen | Dibuat / dikerjakan oleh | Disetujui / dilanjutkan oleh |
|:-:|---|---|---|
| 1 | Request barang | Semua role **kecuali** Purchasing | |
| 2 | Persetujuan request | Purchasing, Accounting | |
| 3 | PO | Purchasing, Accounting | |
| 4 | LPB (penerimaan) | Warehouse, Purchasing | langsung `POSTED`, stok FIFO terbentuk |
| 5 | Faktur pembelian | Purchasing, Accounting | status `PENDING_APPROVAL` |
| 6 | Persetujuan faktur | 🕵️ Accounting Manager | hanya dia |
| 7 | Pembayaran | 💳 Finance | hanya dia; faktur belum disetujui tidak bisa dibayar |
| 8 | Jurnal | otomatis | persediaan ↔ GRNI, GRNI → hutang, hutang ↔ kas |

### Lembar 3: Alur jual dan produksi

![Alur jual dan produksi](docs/alur/jual.gif)

| # | Dokumen | Dibuat / dikerjakan oleh | Catatan |
|:-:|---|---|---|
| 1 | Pelanggan | Purchasing, Accounting | Finance hanya melihat |
| 2 | Pesanan penjualan | Purchasing, Accounting | plafon kredit dicek; hanya Super Admin yang boleh menembusnya, dengan alasan tertulis |
| 3 | Perintah kerja | 🏭 Produksi, Purchasing | hanya Produksi yang menyelesaikannya dan mencatat jam kerja |
| 4 | NPK ke WIP | Warehouse, Produksi, Purchasing, Accounting | NPK yang ditandai ke perintah kerja menumpuk di barang dalam proses |
| 5 | Surat jalan | Draft: Warehouse, Produksi, Purchasing. Posting: Warehouse atau Produksi sesuai gudang yang ditugaskan | posting mengurangi stok FIFO dan menjurnal HPP |
| 6 | Faktur penjualan | Draft: Accounting, Finance. Posting: **hanya** Accounting | piutang dan PPN keluaran; faktur ber-PPN wajib NSFP |
| 7 | Penerimaan pembayaran | 💳 Finance | kelebihan bayar menjadi uang muka pelanggan |
| 8 | Retur penjualan | 📊 Accounting | stok kembali sebagai layer baru |

### Lembar 4: Kontrol

![Kontrol: opname, jurnal manual, pembalikan](docs/alur/kontrol.gif)

| # | Proses | Pembuat | Pemutus |
|:-:|---|---|---|
| 1 | Stock opname | Warehouse, Produksi (menyiapkan dan mengajukan) | 📊 Accounting (setuju, tolak, posting) |
| 2 | Jurnal manual | 📊 Accounting | 🕵️ Accounting Manager, **bukan pembuatnya sendiri** |
| 3 | Pembalikan LPB, NPK, retur, dan perubahan COA | 📊 Accounting | 🕵️ Accounting Manager lewat antrean persetujuan |
| 4 | Kunci periode | 📊 Accounting | periode terkunci menolak posting baru |
| 5 | Laporan keuangan | 📊 Accounting (Accounting Manager membaca dashboard eksekutif) | |

### Lembar 5: Di dalam gudang

![Di dalam gudang: periksa, simpan, ambil, pindah](docs/alur/gudang.gif)

| # | Proses | Dikerjakan oleh | Catatan |
|:-:|---|---|---|
| 1 | QC, putaway, reservasi, picking | Warehouse dan Produksi, hanya di gudang yang ditugaskan | satu gate, `operateWarehouse`; barang yang ditahan QC tidak bisa dipakai |
| 2 | Hasil picking | Warehouse, Produksi | menjadi NPK `DRAFT`; stok FIFO baru berkurang saat NPK diposting |
| 3 | Transfer gudang | Warehouse, Produksi | `DRAFT` → `DIAJUKAN` → `DIKIRIM` → `DITERIMA`; saat dikirim nilainya parkir di akun 1304 |
| 4 | Pemeriksaan Consider, master gudang, pembagian gudang | **hanya** Warehouse | Produksi tidak mengelola gudang |
| 5 | Kit, cross dock, gelombang pengambilan, subkontrak | Warehouse, Produksi | Purchasing boleh melihat pengiriman subkontrak |
| 6 | Pembalikan LPB, NPK, retur; biaya tambahan (landed cost) | Accounting | lewat antrean persetujuan Accounting Manager |
| 7 | Pencocokan faktur dengan LPB (3-way match) | Purchasing, Accounting | |

### Lembar 6: Jasa, pajak, dan aset tetap

![Jasa, pajak, dan aset tetap](docs/alur/jasa.gif)

| # | Dokumen | Dibuat / dikerjakan oleh | Catatan |
|:-:|---|---|---|
| 1 | Pesanan jasa | Purchasing, Accounting | tidak bisa diubah setelah punya BAP |
| 2 | BAP (penerimaan jasa) | Warehouse, Purchasing, Accounting | dibatalkan oleh Purchasing atau Accounting selama belum dipakai faktur |
| 3 | Faktur jasa | Purchasing, Accounting | menunggu Accounting Manager, sama seperti faktur barang |
| 4 | Pembayaran | Finance | memotong PPh 23 atau 4(2) final bila ada |
| 5 | Bukti potong | Finance, Accounting | satu per pembayaran; terbit setelah nomor Coretax diisi |
| 6 | Kapitalisasi jasa ke aset | otomatis saat faktur jasa diposting | jasa yang menambah masa manfaat tidak menjadi beban |
| 7 | Aset, penyusutan, pelepasan | Accounting | penyusutan bulanan terjadwal; tidak bisa dua kali untuk satu aset dan periode |

> Hak akses per role (siapa boleh apa) ada di tabel [Role & Akses](#-role--akses).

<br>

## 🔄 Lifecycle Dokumen

| Dokumen | Lifecycle standar |
|---|---|
| 📝 Material Request | `PENDING` → `APPROVED` / `REJECTED` → `FULFILLED` (otomatis saat semua item sudah di-PO-kan penuh) |
| 🛒 Purchase Order | `OPEN` → `CLOSED` |
| 📥 LPB / BAP | `DRAFT` → `POSTED` → `REVERSED` atau `CANCELLED` |
| 🔧 NPK | `DRAFT` → `POSTED` → `REVERSED` |
| 🧾 Invoice Supplier | `PENDING_APPROVAL` → `UNPAID` → `PARTIALLY_PAID` → `PAID` atau `VOID` |
| 💳 Pembayaran Invoice | `POSTED` → `VOID` |
| ↩️ Retur Pembelian | `POSTED` → `REVERSED` (mengurangi hutang invoice atau jadi uang muka supplier bila sudah lunas) |
| 🚚 Transfer Gudang | `DRAFT` → `DIAJUKAN` → `DIKIRIM` → `DITERIMA` atau `DIBATALKAN` |
| 📋 Stock Opname | `DRAFT` → `SUBMITTED` → `APPROVED` → `POSTED` atau `REJECTED` |
| 📋 Pesanan Penjualan | `OPEN` → `CLOSED` (otomatis saat seluruh baris terkirim penuh) atau `DIBATALKAN` |
| 🚚 Surat Jalan | `DRAFT` → `POSTED` → `REVERSED` — posting mengurangi stok FIFO dan membentuk jurnal harga pokok |
| 🧾 Faktur Penjualan | `DRAFT` → `POSTED` → `PARTIALLY_PAID` → `PAID` atau `VOID` |
| 💰 Penerimaan Pembayaran | `POSTED` → `VOID` |
| ↩️ Retur Penjualan | `POSTED` — stok kembali sebagai layer baru, faktur berkurang |
| 🏭 Perintah Kerja | `DRAFT` → `DIRILIS` → `SELESAI` → `DITUTUP` atau `DIBATALKAN`. **Setelah `SELESAI` tidak menerima biaya baru** — harga pokok per unit sudah dikunci |
| 🗳️ Permintaan Persetujuan | `PENDING` → `APPROVED` / `REJECTED` — pemohon tidak boleh menyetujui permintaannya sendiri |

<br>

## 🧩 Modul Aktif

| Area | Modul | Fungsi Utama |
|---|---|---|
| 🗃️ Master | Supplier | Data pemasok, termin, kontak |
| 🗃️ Master | Bahan | Kategori, gudang, satuan utama/kecil, planning |
| 🛍️ Procurement | Request | Pengajuan kebutuhan + approval (terbuka untuk semua role kecuali Purchasing) |
| 🛍️ Procurement | PO Barang | Pembelian barang, realisasi request, histori revisi |
| 📦 Warehouse | Penerimaan Barang (LPB) | Penerimaan barang terhadap PO |
| 📦 Warehouse | Pemakaian Barang (NPK) | Pemakaian barang, pengurangan layer FIFO |
| 📦 Warehouse | Retur Pembelian | Retur sebelum *atau sesudah* invoice/pembayaran posting, otomatis jadi uang muka bila perlu |
| 📦 Warehouse | Multi Gudang | Saldo per gudang, transfer, mutasi, planning, Consider, Rusak |
| 📦 Warehouse | Subkontrak | Kirim persediaan ke vendor lewat Gudang Subkontrak dan terima kembali; barang tetap milik sendiri |
| 🧾 Accounting | Data Pelaporan DJP | Faktur keluaran dan bukti potong per masa pajak, plus ekspor XML yang masih harus dipetakan ke template Coretax |
| 📦 Warehouse | Stock Opname | Hitung fisik, approval accounting, koreksi stok |
| 💰 Finance | Faktur Pembelian | Penggabungan LPB/BAP jadi tagihan, PPN Impor, referensi mata uang asing |
| 💰 Finance | Pembayaran | Pembayaran parsial/penuh, PPh 23/22/4(2) Final, biaya bank, materai, uang muka |
| 📊 Accounting | Bagan Akun (COA) & Mapping | Mapping persediaan, beban, GRNI, akun global |
| 📊 Accounting | Jurnal | Jurnal otomatis, jurnal manual, reversal |
| 📊 Accounting | Approval Invoice | Maker-checker — role **Accounting Manager** khusus approve invoice sebelum posting |
| 📊 Accounting | Laporan Keuangan | Neraca Saldo, Buku Besar, Laba Rugi, Neraca, Arus Kas, Perubahan Ekuitas, CALK — export PDF & Excel (**lima laporan PSAK 1 lengkap**) |
| 📊 Accounting | Antrean Persetujuan | Maker-checker untuk jurnal manual, pembalikan dokumen, dan perubahan bagan akun/mapping |
| 🛒 Purchasing | Lacak Pembelian | Sebaran nilai satu penerimaan: masih stok, jadi beban, terjual, selisih opname, retur |
| 🛒 Purchasing | Kartu Skor Supplier | Lead time, ketepatan terhadap target, nilai belanja, rasio retur, rasio reject QC |
| 💰 Sales | Pelanggan | Master pelanggan: termin, plafon kredit **yang ditegakkan**, eksposur dan sisa plafon |
| 💰 Sales | Uang Muka Pelanggan | Kelebihan bayar diparkir sebagai liabilitas dan dipakai melunasi faktur berikutnya |
| 💰 Sales | Pesanan Penjualan | Pesanan pelanggan dengan DPP/PPN, ditarik jadi surat jalan |
| 💰 Sales | Surat Jalan | Pengeluaran barang: konsumsi FIFO + jurnal harga pokok penjualan per gudang |
| 💰 Sales | Faktur Penjualan | Piutang usaha + PPN Keluaran, NSFP wajib untuk faktur ber-PPN |
| 💰 Sales | Penerimaan & Retur | Pelunasan piutang bertahap dan retur penjualan yang mengembalikan stok |
| 💰 Sales | Umur Piutang | Sisa tagihan per pelanggan dalam lima ember umur, bisa ditarik per tanggal acuan, dengan tie-out ke buku besar |
| 💰 Sales | Kinerja Sales | Pesanan, penjualan, retur, dan piutang beredar per sales pemegang pelanggan |
| 🏭 Produksi | Perintah Kerja | Job costing aktual: material dan jasa menumpuk di Barang Dalam Proses, dilepas saat pengiriman |
| 🏭 Produksi | BOM | Komponen standar per bahan hasil, satu BOM aktif per bahan |
| 🏭 Produksi | Varians Pemakaian | Pemakaian aktual perintah kerja versus standar BOM — boros, hemat, atau di luar BOM |
| 📊 Accounting | Dashboard Eksekutif | Tren nilai persediaan, aging hutang, top supplier, biaya per kategori (chart) |
| 📊 Accounting | Kontrol | Kunci periode, tarif pajak, rekonsiliasi |
| 🏢 Asset | Aset Tetap | Perolehan, penyusutan (garis lurus & saldo menurun, manual/otomatis), pelepasan |
| 🧰 Jasa | Pesanan & Penerimaan Jasa (BAP) | Jasa operasional/produksi, progress BAP |
| 🧰 Jasa | Kapitalisasi Jasa ke Aset | Jasa yang menambah masa manfaat masuk nilai tercatat aset (PSAK 16), bukan beban |
| 🧰 Jasa | Barang Keluar ke Vendor | Gate pass: barang kita keluar untuk diperbaiki lalu kembali — catatan kustodian, tanpa jurnal |
| 🧰 Jasa | Barang Titipan Vendor | Unit pinjaman vendor selama perbaikan — di luar neraca, bukan persediaan maupun aset |
| 🏢 Asset | Tukar Tambah (Trade-in) | Pelepasan aset via barter: PPN Keluaran atas nilai wajar, nilainya jadi uang muka supplier |
| 🛰️ WMS Control | Traceability | Bin, lot, serial, expiry, block/release |
| 🛰️ WMS Control | Warehouse Execution | QC, putaway, reservation, FEFO/FIFO picking |
| 🛰️ WMS Control | Financial Control | Three-way match, landed cost, controlled reversal |
| 🛰️ WMS Control | Planning | Reorder point, safety stock, replenishment suggestion |
| 🛰️ WMS Control | Antrean Kerja Operator | "Tugas saya": QC, putaway, picking, terima transfer, opname — dibatasi gudang yang boleh diakses |
| 🛰️ WMS Control | Gelombang Pengambilan | Wave/batch picking: gabungkan banyak perintah ambil jadi satu gelombang, urut jalur bin |
| 🛰️ WMS Control | Slotting ABC | Saran pemindahan bin: barang cepat bergerak ke bin dekat jalur ambil |
| 🛰️ WMS Control | Kitting & Bundling | Rakit/urai kit dari beberapa bahan, nilai FIFO komponen pindah utuh ke kit |
| 🛰️ WMS Control | Cross Dock | Barang yang baru diterima langsung dikunci untuk pesanan penjualan yang menunggu, tanpa lewat penyimpanan |
| 📦 Warehouse | Cycle Count ABC | Hitung fisik parsial per kelas ABC — A bulanan, B triwulan, C tahunan |
| 📈 Semua Dashboard | Task Grid + Chart | Setiap role melihat seluruh tugas outstanding-nya sebagai kartu yang bisa diklik, plus grafik ringkasan |

<br>

## 🏬 Multi Gudang

Jenis gudang aktif:

| Jenis | Arti |
|---|---|
| 🟢 `NORMAL` | Gudang operasional biasa |
| 🟡 `CONSIDER` | Karantina / status belum pasti |
| 🔴 `RUSAK` | Barang rusak, final |

**Aturan penting:**

- LPB masuk ke gudang tujuan PO.
- NPK mengurangi stok dari gudang asal yang dipilih.
- Transfer antar gudang mempertahankan nilai layer (FIFO cost ikut berpindah).
- Gudang Consider diproses lewat pemeriksaan Consider.
- Gudang Rusak bersifat final.
- **Akses gudang dibatasi per orang.** Super Admin melihat semua gudang; operator Warehouse dan Produksi hanya melihat gudang yang ditugaskan lewat **Pembagian Gudang**. Operator baru mulai tanpa gudang dan harus ditugaskan lebih dulu.

Transfer memakai standar `DRAFT → DIAJUKAN → DIKIRIM → DITERIMA`. Saat dikirim, barang berada di layer `IN_TRANSIT`; saldo global perusahaan **tidak berubah** sampai diterima. Selisih penerimaan dipertahankan sebagai exception rekonsiliasi.

Standar transaksi inventory lainnya:

- ✅ Dokumen posted bersifat immutable.
- ✅ Koreksi LPB/NPK lewat controlled reversal, bukan edit/delete.
- ✅ Setiap reversal memulihkan saldo, FIFO, komitmen PO, dan jurnal dalam satu transaksi.
- ✅ Transfer memakai idempotency key untuk menolak request ganda.
- ✅ NPK hanya mengonsumsi layer `AVAILABLE`, tidak blocked, belum expired.
- ✅ Picking mengurutkan lot dengan FEFO lalu FIFO.
- ✅ Rekonsiliasi wajib: master quantity = gudang + transit; saldo gudang = layer; nilai layer = GL persediaan.
- ✅ Invoice supplier lewat three-way matching PO–LPB–Invoice sebelum jurnal hutang diposting.
- ✅ Landed cost dikapitalisasi ke layer aktif, diposting seimbang ke GL.
- ✅ Kapasitas bin dicek dua arah: total unit **dan** volume (kalau dimensi bin dan volume bahan terisi).
- ✅ Perakitan kit mengonsumsi komponen FIFO dan memindahkan nilainya utuh ke kit — nilai tidak diciptakan.

📍 Pusat operasional fitur ini: menu **Multi Gudang → WMS Control Center**.

<br>

## 🏭 Gudang Produksi

- `Gudang Utama → Gudang Produksi` lewat `Transfer Gudang`. Sejak 2026-09-16 perpindahan internal ini **membentuk jurnal** yang netral secara total — nilainya pindah antar dimensi gudang, bukan bertambah atau berkurang.
- `NPK` dari `Gudang Produksi` adalah titik mulai pemakaian bahan.
- `Stock Opname` tetap per gudang, termasuk gudang produksi.

**Serapan tenaga kerja dan overhead (sejak 2026-10-01).** Pusat kerja menyimpan tarif tenaga kerja dan overhead per jam; mencatat jam pada sebuah perintah kerja langsung mendebit Barang Dalam Proses dan mengkredit akun serapan, sekaligus menulis barisnya di subledger WIP.

**Job costing (sejak 2026-09-16).** NPK yang ditandai ke sebuah **Perintah Kerja** tidak langsung jadi beban: biayanya menumpuk di `Barang Dalam Proses` bersama biaya jasa subkontrak yang dialokasikan ke perintah kerja yang sama. Saat produksi dilaporkan selesai, harga pokok per unit dikunci dan perintah kerja **berhenti menerima biaya**. Setiap pengiriman melepas WIP secara proporsional ke Beban Pokok Penjualan.

Produksi di sini selalu untuk pesanan pelanggan, jadi keluarannya **tidak dibukukan sebagai stok barang jadi** — nilainya tetap di WIP sampai dikirim. NPK **tanpa** perintah kerja perilakunya tidak berubah sama sekali.

**Standar dan varians (sejak 2026-09-18).** `BOM` menyimpan komponen standar per bahan hasil — satu BOM aktif per bahan. Laporan **Varians Pemakaian** membandingkan pemakaian NPK aktual sebuah perintah kerja dengan standarnya, dan menandai tiap baris sebagai boros, hemat, sesuai, atau **di luar BOM** untuk bahan yang tidak pernah direncanakan. Varians ini **murni pelaporan dan tidak menjurnal apa pun**: costing sudah berbasis pemakaian aktual, jadi menjurnal varians akan menghitung ganda.

Seeder default membuat: `Gudang Utama`, `Gudang Produksi`, `Gudang Consider`, `Gudang Rusak`.

<br>

## 👥 Role & Akses

Role disimpan di tabel `user_roles`, direferensikan oleh kolom `users.type`.

| Type | Role | Akses Utama |
|:-:|---|---|
| 0 | 👑 SuperAdmin | Akses penuh tanpa pengecualian (`Gate::before`) |
| 1 | 🛍️ Purchasing | Supplier, persetujuan request, PO, LPB, faktur pembelian, jasa, pelanggan, pesanan penjualan, perintah kerja, analitik pengadaan |
| 2 | 💳 Finance | Melihat invoice, mencatat/void pembayaran supplier, menerima pembayaran pelanggan, bukti potong, umur piutang |
| 3 | 📦 Warehouse | Operasional gudang **sesuai assignment gudang** termasuk posting surat jalan, tanpa visibilitas finansial sensitif |
| 4 | 📊 Accounting | COA, mapping, jurnal, pajak, period lock, rekonsiliasi, approval opname, aset, faktur penjualan, retur penjualan; juga PO, faktur pembelian, jasa, pelanggan, pesanan penjualan, dan pembalikan dokumen |
| 5 | 🏭 Produksi | Transfer, NPK, saldo stok, mutasi, opname, dan posting surat jalan sesuai assignment gudang, serta perintah kerja, BOM, dan pusat kerja |
| 6 | 🕵️ Accounting Manager | **Maker-checker**: approve invoice supplier, jurnal manual, pembalikan dokumen, dan perubahan COA/mapping |

**Catatan:**

- `SuperAdmin` melewati semua policy lewat `Gate::before`.
- `Warehouse` **dan** `Produksi` sama-sama dibatasi ke gudang yang di-assign di `pembagian_gudangs` (sejak 2026-09-13; sebelumnya `Warehouse` otomatis mendapat semua gudang aktif).
- Operator yang belum punya assignment tidak melihat gudang manapun — ini disengaja, agar akses lintas lokasi harus diberikan secara sadar.
- Semua role *kecuali Purchasing* sekarang bisa mengajukan Material Request; setiap user bisa melacak status request miliknya sendiri.
- **Pemohon tidak boleh menyetujui permintaannya sendiri.** Aturan itu ditegakkan di service, bukan hanya policy, sehingga `SuperAdmin` pun tidak bisa melewatinya lewat `Gate::before`.

<br>

## 🔑 Akun Development

Seeder default membuat akun berikut (khusus development/demo):

| Role | Email | Password |
|---|---|---|
| 👑 SuperAdmin | `superadmin@wms.local` | `Wms12345!` |
| 🛍️ Purchasing | `purchasing@wms.local` | `Wms12345!` |
| 💳 Finance | `finance@wms.local` | `Wms12345!` |
| 📦 Warehouse | `warehouse@wms.local` | `Wms12345!` |
| 📊 Accounting | `accounting@wms.local` | `Wms12345!` |
| 🏭 Produksi | `produksi@wms.local` | `Wms12345!` |
| 🕵️ Accounting Manager | `accounting-manager@wms.local` | `Wms12345!` |

> ⚠️ Kredensial ini **hanya** untuk development/demo — jangan pernah dipakai di production.

<br>

## ⚙️ Menjalankan Secara Lokal

### Prasyarat

- 🐘 PHP 8.2 atau lebih baru — **wajib**, bukan anjuran. `vendor/composer/platform_check.php` menolak booting di bawah itu, dan `composer` pun harus dipanggil dengan binary PHP yang sama (dikembangkan di PHP 8.3.26)
- 📦 Composer
- 🟢 Node.js dan npm
- 🗄️ MySQL

### Instalasi

```bash
composer install
npm install
```

Buat file `.env` lokal sesuai konfigurasi Laravel, isi koneksi database.

```bash
php artisan key:generate
php artisan migrate --seed
npm run build
php artisan serve
```

Untuk frontend development:

```bash
npm run dev

# dua proses ini juga perlu jalan agar notifikasi dan penjadwalan aktif
php artisan queue:work
php artisan schedule:work
```

> ⚙️ **Skeleton Laravel 12.** Sejak 2026-09-18 aplikasi memakai skeleton Laravel 11/12: tidak ada lagi `app/Http/Kernel.php`, `app/Console/Kernel.php`, `app/Exceptions/Handler.php`, maupun stub di `app/Http/Middleware/`. Middleware, exception, penjadwalan, dan pemuatan route dikonfigurasi di `bootstrap/app.php`; daftar provider ada di `bootstrap/providers.php`.

> 💡 `php artisan migrate --seed` membuat master data **sekaligus** data demo — pakai untuk development/test saja. Untuk production, hindari `DatabaseSeeder` penuh.

<br>

## ✅ Pengujian

<div align="center">

![Tests](https://img.shields.io/badge/tests-380%20passed-22C55E?style=flat-square)
![Assertions](https://img.shields.io/badge/assertions-5%2C350-38BDF8?style=flat-square)
![Case Sensitive](https://img.shields.io/badge/case--sensitivity-verified-A78BFA?style=flat-square)

</div>

```bash
npm install && npm run build                  # wajib: tanpa manifest Vite semua halaman 500
php artisan test                              # full suite
php artisan test --filter=TestClassName       # satu class
composer test:case-sensitive                  # cek casing ala Linux CI, dari Windows
```

Suite saat ini mencakup:

- 🔐 policy role, multi-warehouse policy, stock opname policy
- 🧮 keamanan mapping COA, payment allocation, konversi satuan, inventory cost calculation
- 🏢 asset dan service policy
- 🔑 basic feature auth
- 🛰️ WMS control, transfer in-transit, reservation/picking, three-way match, landed cost, reversal, rekonsiliasi
- 💰 PPh multi-tipe (23/22/4(2) Final), penyusutan otomatis, retur pasca-invoice, maker-checker invoice
- 📊 request workflow lintas role, dashboard per role, dashboard eksekutif, export Excel
- 📒 lima laporan PSAK 1 — Arus Kas dan Perubahan Ekuitas punya tie-out sendiri ke buku besar dan ke neraca
- 🛡️ maker-checker jurnal manual, pembalikan dokumen, dan perubahan COA/mapping
- 🏬 dimensi gudang pada baris jurnal: nilai persediaan per gudang cocok dengan nilai layer-nya
- 💰 penjualan end-to-end lewat HTTP: pesanan → surat jalan → faktur → pelunasan, plus retur penjualan
- 🏭 produksi: akumulasi WIP dari NPK, penguncian harga pokok, pelepasan proporsional saat kirim, dan invarian WIP vs buku besar
- ⏳ umur piutang: penempatan ember, tanggal acuan mundur, tie-out subledger vs buku besar, dan sales yang ikut tersalin ke faktur
- 🔁 cross dock: reservasi saat ditandai, pelepasan saat surat jalan diposting, dan pemecahan tanda saat kirim sebagian
- 🧩 BOM dan varians pemakaian, termasuk perintah kerja tanpa BOM
- 🎨 konsistensi tema: tak ada warna mati di seluruh sumber, grafik mengikuti tema, kontras WCAG kedua tema
- 🛡️ setiap route mutasi wajib menolak tamu; aksi destruktif tak boleh dipicu lewat GET
- 🗂️ CRUD master data lewat HTTP: buat–ubah–hapus, policy per role, dan validasi duplikat

> ⚠️ Jalankan `npm install && npm run build` sebelum `php artisan test`. Tanpa manifest Vite, setiap halaman melempar 500 dan suite gagal massal tanpa ada cacat kode.

<br>

## 🚀 Catatan Deployment

- 📁 Arahkan document root ke `public/`.
- 🔓 Pastikan `storage/` dan `bootstrap/cache/` writable.
- 🐛 Gunakan `APP_DEBUG=false` di production.
- ⚡ Jalankan `php artisan optimize` setelah konfigurasi production siap.
- 🔒 Jangan commit `.env`, password, token, atau secret apa pun.

PHP di server harus versi 8.2 sampai 8.4; `phpoffice/phpspreadsheet` menolak 8.5.

### Urutan rilis

1. Pastikan kode akun `1105` belum dipakai, atau namanya persis `PPh 23 Dibayar di Muka`. Kalau dipakai akun lain, bereskan dulu; migrasi akan menolak.
2. `php artisan down`, lalu hentikan proses `queue:work` dan `schedule:work` (atau entri cron-nya).
3. Cadangkan database, folder `storage/app/lampiran`, dan `APP_KEY`. `APP_KEY` adalah rahasia: simpan terpisah dari cadangan lain dan jangan masukkan ke repo atau pesan. Uji pulihkan cadangan ke database lain sebelum lanjut.
4. Pasang kode versi baru, lalu `composer install --no-dev`, `npm ci`, `npm run build`.
5. `php artisan migrate --force` (tanpa `--seed`).
6. `php artisan optimize`.
7. Periksa data:
   - `php artisan wms:periksa-invarian`: 11 invarian harus valid; kode keluar bukan nol berarti berhenti.
   - `php artisan wms:periksa-harga-penerimaan`, `php artisan wms:periksa-retur-lunas`, `php artisan wms:periksa-plafon`: ketiganya selalu keluar dengan kode 0, jadi hasilnya harus dibaca orang.
8. Jalankan lagi `queue:work` dan `schedule:work`, lalu `php artisan up`.

### Cara mundur

Transaksi yang dibuat sesudah cadangan ikut hilang, jadi putuskan mundur sebelum pengguna masuk lagi. **Jangan** memakai `php artisan migrate:rollback`.

1. `php artisan down`, lalu hentikan `queue:work` dan `schedule:work` (atau entri cron-nya).
2. Pulihkan kode versi lama.
3. `composer install --no-dev`, `npm ci`, `npm run build`.
4. Pulihkan database ke database kosong (bukan ditimpakan ke database yang sudah dimigrasi, karena tabel baru akan tertinggal dan `migrate` berikutnya gagal) dan pulihkan `storage/app/lampiran`, dengan `APP_KEY` yang sama.
5. `php artisan optimize`.
6. `php artisan wms:periksa-invarian`.
7. Jalankan lagi `queue:work` dan `schedule:work`.
8. `php artisan up`.

Di server, jangan menjalankan perintah `wms:demo-*`, dan pastikan `APP_DEBUG=false`.

**Dua proses wajib berjalan, bukan opsional (sejak 2026-09-12):**

- ⚙️ **`php artisan queue:work`** — notifikasi persetujuan dan pengingat dikirim lewat antrean. Tanpa worker, notifikasinya mengendap di tabel `jobs` dan tidak pernah sampai. `QUEUE_CONNECTION` harus driver nyata (`database`), bukan `sync`.
- ⏰ **`php artisan schedule:work`** (atau satu entri cron) — replenishment harian, pengingat tenggat, pemeriksaan invarian rekonsiliasi, klasifikasi ABC mingguan, dan penyusutan bulanan semuanya terjadwal. Tanpa ini sistem kembali "baru sadar kalau ada yang klik".
- 🚨 **`php artisan wms:periksa-invarian`** bisa dipanggil sendiri sebagai health check: keluar dengan kode bukan nol kalau salah satu dari 11 invarian rekonsiliasi menyimpang, dan memberi tahu Akuntansi.
- 💾 Lampiran dokumen disimpan di disk privat `storage/app/lampiran` dan hanya keluar lewat route berotorisasi. Pindah ke S3 memerlukan paket `league/flysystem-aws-s3-v3` (belum terpasang), isian `AWS_*` di `.env`, dan `LAMPIRAN_DISK=s3`; lampiran lama harus dipindahkan sendiri.

<br>

## 📚 Dokumentasi Lanjutan

Lihat **[feed.MD](feed.MD)** untuk:

- 🏗️ arsitektur aplikasi
- 🗄️ struktur database
- 🔐 policy dan otorisasi
- 🔀 flow inventory dan akuntansi
- 🌱 seeder dan akun demo
- 🛠️ technical debt dan rekomendasi pengembangan

---

<div align="center">

Made by **vayndem** with ❤️

</div>
