# PRD Aplikasi Inventory dan Keuangan

**Versi 2.3 · 18 Des 2026 · Lutvie**
Menggantikan PRD versi 1 (16 Des 2026, file docx). Semua keputusan dari sesi wireframe (layar 1 sampai 44) sudah dimasukkan.

> Aplikasi web internal tanpa API marketplace: CS menginput order Shopee dan TikTok Shop sekali, lalu gudang langsung punya antrean packing, stok terpotong, dan penjualan serta laba tercatat.

**Catatan membaca dokumen ini**
- Angka contoh di PRD ini dibuat untuk menjelaskan rumus. Itu bukan data nyata.
- Nilai persentase dan biaya (22,5%, 1.250, 600, 11%, 9%, 13%, dan lainnya) hanya nilai awal. Semuanya dibaca dari halaman Pengaturan, tidak ditulis mati di program.
- Wireframe acuan: kanvas "Wireframe Inventory dan Keuangan (layar 1-49)". Pemetaan layar ada di Lampiran A.

---

## Ringkasan perubahan dari versi 1 (16 Des)

| # | Perubahan | Bagian |
|---|-----------|--------|
| 1 | Biaya tetap Rp1.850 dipecah jadi **biaya tetap marketplace Rp1.250** dan **biaya packing Rp600** | 3, 9 |
| 2 | **Cadangan retur 9% dihapus dari laba per order.** 9% retur dan 11% iklan hanya **patokan** untuk harga saran, laporan, dan ambang peringatan | 3, 8 |
| 3 | Laba per order memakai **potongan biaya iklan proporsional omzet toko**, hanya bila spend sudah diinput (sebelumnya estimasi tetap 11%) | 3, 8 |
| 4 | Input spend iklan punya **Tanggal iklan** (hari terjadinya spend), terpisah dari tanggal input | 8, 9 |
| 5 | **Aturan retur final**: omzet batal, HPP dipotong hanya jika barang tidak kembali atau tidak layak jual, packing Rp600 selalu rugi, biaya marketplace Rp1.250 tidak memotong, ongkir retur hanya jika salah penjual, stok bertambah hanya jika layak jual | 7 |
| 6 | Audit "Cadangan retur" diganti **"Realisasi retur vs patokan 9%"** | 8 |
| 7 | Ambang peringatan margin order: **33%** sebelum spend diinput, **22%** sesudahnya (dihitung dari parameter) | 3 |
| 8 | Istilah tingkat periode: **laba pesanan selesai** dan **laba pesanan sedang dikirim** (menggantikan terealisasi dan estimasi). Tingkat order tetap "estimasi" sampai spend tersinkron | 8 |
| 9 | Serah terima gudang: **scan nomor pesanan** lalu tombol massal **Tandai Diterima Kurir (n)** | 6 |
| 10 | Antrean gudang: tab = filter status (Semua, Menunggu Packing, Proses Packing, Diterima Kurir) dan kolom Produk (ringkas) | 6 |
| 11 | Aturan tampilan: halaman penuh anak menu memakai **breadcrumb**, pop up tidak | 6 |
| 12 | Ubah status massal CSV/XLSX **per toko** | 8 |
| 13 | Operator Iklan mendapat halaman **Rekap Toko** (baca saja, satu baris per toko, ekspor dibuka) | 2, 8 |
| 14 | Ekspor dan rekap mengikuti logika aplikasi. Google Sheet rekap iklan akan disesuaikan di sesi terpisah | 11 |
| 15 | **Kebijakan HPP barang masuk**: harga terakhir; sistem hanya menyarankan, admin menekan Terapkan; HPP order tidak pernah dihitung ulang | 4, 5, 8, 9 |
| 16 | **Masa Sementara retur 20 hari** (parameter); klik dan pesanan iklan ikut tanggal iklan | 3, 8 |
| 18 | **Layar baru 45-49**: Kurir dan Alias, Riwayat Serah Terima dengan pembatalan admin, Ganti Password, Kondisi Kosong, Kondisi Error | 2, 5, 6, 10 |
| 17 | **Bulk Order per toko** (satu impor satu toko, sama seperti Ubah Status Massal); kolom Produk (ringkas) juga di layar Packing | 5, 6 |

---

## 1. Tujuan dan ruang lingkup

Satu input order dari CS dipakai untuk tiga hal sekaligus: perintah kerja gudang, pemotongan stok, dan pencatatan penjualan serta laba. Tidak ada integrasi API marketplace, jadi semua data masuk lewat input manual dan unggah CSV/XLSX.

| Hal | Keputusan |
|-----|-----------|
| Platform | Shopee dan TikTok Shop (toko lain bisa ditambah admin) |
| Gudang | 1 gudang |
| Skala target | 7 CS, 35 toko (bertahap), kurang dari 1.000 SKU, target 3.000 pesanan per hari (dicapai bertahap) |
| Hosting | VPS sendiri |
| Perangkat gudang | HP atau tablet, scanner barcode, printer label |
| Di luar lingkup | API marketplace, pembayaran online, pajak |

**Indikator keberhasilan**
- CS cukup input sekali; gudang tidak perlu menyalin ulang order.
- Laba per order, per toko, dan per CS terlihat otomatis tanpa rekap manual.
- Salah kirim dan order ganda turun karena ada scan barcode dan pengecekan nomor pesanan.

---

## 2. Peran dan hak akses

Ada 4 peran: **Admin, CS, Tim Gudang, dan Operator Iklan**. Satu CS bisa memegang banyak toko. Satu toko hanya dipegang satu CS dan satu operator iklan (aturan di layar Pengguna dan Toko). Karena itu perlu relasi pengguna ke toko.

| Kemampuan | Admin | CS | Tim Gudang | Operator Iklan |
|-----------|-------|----|-----------|----------------|
| Kelola pengguna, toko, parameter biaya | Ya | Tidak | Tidak | Tidak |
| Lihat katalog, stok, rak | Ya | Ya | Ya | Tidak |
| Lihat HPP per produk | Ya | Ya | Ya | Tidak |
| Ubah HPP, tier grosir, data produk | Ya | Tidak | Tidak | Tidak |
| Buat order satu per satu dan bulk CSV | Ya | Hanya toko miliknya | Tidak | Tidak |
| Batalkan order | Ya | Miliknya, sebelum dipacking | Tidak | Tidak |
| Lihat harga jual dan laba per order | Semua toko | Toko miliknya | Tidak (default, bisa diubah admin) | Tidak |
| Antrean order, Rincian Barang, packing, resi | Ya | Lihat status saja | Ya | Tidak |
| Barang masuk, stock opname, penyesuaian stok | Ya | Tidak | Ya | Tidak |
| Laporan keuangan global dan audit log | Ya | Tidak | Tidak | Tidak |
| Input biaya iklan nyata | Ya | Hanya lihat toko miliknya | Tidak | Ya (toko yang ditugaskan) |
| Rekap Toko (ringkasan per toko, baca saja) | Ya | Laporan Toko miliknya | Tidak | Ya (toko yang ditugaskan) |
| Ubah status pesanan marketplace (diproses, dikirim, selesai, retur) | Ya | Hanya toko miliknya | Tidak (hanya menandai Diterima Kurir) | Tidak |

**Aturan akses**
- Login dengan username dan password; reset password dilakukan admin (password sementara wajib diganti saat login pertama).
- **Ganti password sendiri** tersedia untuk semua peran lewat menu nama pengguna: password lama, baru, dan ulangi. Syarat: minimal 8 karakter, ada huruf dan angka, berbeda dari password lama dan username. Salah password lama dibatasi 5 percobaan, lalu akun dikunci 15 menit. Ada opsi mengeluarkan akun dari perangkat lain. Perubahan tercatat di audit log tanpa menyimpan password.
- Menu dan data difilter di server, bukan hanya disembunyikan di tampilan.
- Gudang boleh melihat HPP. Harga jual dan laba tetap disembunyikan dari gudang secara default.
- Setiap petugas gudang memakai akun sendiri, agar scan, packing, dan serah terima kurir tercatat per petugas.

**Operator Iklan** adalah karyawan yang menginput biaya iklan harian sesuai SOP jam kerja 08.00 sampai 16.00 WIB. Operator bisa:
- membuka halaman **Iklan** (spend, klik, pesanan iklan, pagu budget, tanggal iklan);
- membuka **Dashboard iklan** (ROAS Real, rekomendasi, peringatan);
- memakai **impor CSV spend** dan **input manual dengan tanggal iklan**;
- membuka **Rekap Toko**: ringkasan baca-saja, satu baris per toko yang ditugaskan admin, berisi omzet, HPP total, rincian potongan, laba bersih, retur, dan ROAS Real, bisa diganti Hari/Minggu/Bulan/Tahun, dan boleh diekspor.

Operator **tidak** bisa membuat atau mengubah order, produk, HPP, stok, maupun parameter. Operator tidak punya laporan order per pesanan. HPP per produk tetap tersembunyi; yang terlihat hanya total HPP dan laba per toko. Admin menentukan toko mana yang boleh dilihat tiap operator.

---

## 3. Aturan harga jual dan laba

### 3.1 Dua hal yang dipisah

1. **Harga saran** adalah alat perencanaan harga. Ia memakai semua patokan (platform, iklan, retur, target margin).
2. **Laba aktual per order** adalah hasil hitung dari kejadian nyata. Ia hanya memuat biaya yang benar-benar terjadi.

Patokan iklan 11% dan patokan retur 9% **hanya dipakai untuk harga saran, laporan, dan ambang peringatan**. Keduanya tidak dipotong dari laba per order.

### 3.2 Harga jual saran (HPP di atas atau sama dengan batas grosir)

```
Harga saran = (HPP + biaya tetap) ÷ (1 − platform − patokan iklan − patokan retur − target margin)
```

Dengan nilai awal: biaya tetap = 1.250 + 600 = 1.850, dan pembagi = 1 − (0,225 + 0,11 + 0,09 + 0,13) = 0,445.

```
Harga saran = (HPP + 1.850) ÷ 0,445
```

Contoh: HPP Rp50.000 memberi harga saran Rp116.500 (dibulatkan ke Rp100 terdekat, seperti pada kalkulator rujukan). Margin 13% adalah 13% dari harga jual.

### 3.3 Laba aktual per order

CS mengisi harga jual aktual di marketplace karena bisa berbeda akibat diskon, voucher, atau flash sale. Biaya tetap dihitung sekali per pesanan, bukan per item. Persentase dihitung dari total harga jual pesanan.

```
Laba order = Total jual
           − Σ (HPP × qty)
           − Potongan platform (22,5% × Total jual)
           − Biaya tetap marketplace (Rp1.250)
           − Biaya packing (Rp600)
           − Potongan biaya iklan   (hanya bila spend sudah diinput)
           − Kerugian retur         (hanya bila order diretur, lihat bagian 7)
```

**Potongan biaya iklan** dibagi proporsional omzet toko pada hari yang sama:

```
Potongan biaya iklan order = (Spend iklan toko pada tanggal iklan ÷ Omzet toko pada tanggal itu) × Total jual order
```

Yang tampil di rincian order:
- Sebelum spend diinput: **"Potongan biaya iklan: Rp0 (menunggu input data iklan)"**.
- Sesudah spend diinput: nilai proporsional dengan catatan **"spend iklan tgl xx tersinkron"**.
- Kata "alokasi iklan 11%" tidak dipakai lagi di layar mana pun.

**Tanggal iklan.** Saat operator menginput spend, ada pilihan **Tanggal iklan** (hari terjadinya spend), terpisah dari tanggal input otomatis. Spend tanggal 9 Des yang diinput tanggal 10 Des memotong order toko tersebut pada 9 Des.

**Contoh (angka buatan, untuk rumus saja).** HPP Rp50.000 dijual Rp100.000 (kena diskon):
- Sebelum spend iklan: 100.000 − 50.000 − 22.500 − 1.250 − 600 = **Rp25.650** (margin 25,65%).
- Bila potongan iklan yang tersinkron Rp11.000 (11% dari total jual): laba menjadi **Rp14.650** (14,65%).

### 3.4 Ambang peringatan margin order

Ambang dihitung dari parameter, bukan angka tetap:

| Kondisi order | Ambang peringatan (nilai awal) | Cara hitung |
|---------------|-------------------------------|-------------|
| Spend iklan **belum** diinput | margin di bawah **33%** | target margin 13% + patokan iklan 11% + patokan retur 9% |
| Spend iklan **sudah** tersinkron | margin di bawah **22%** | target margin 13% + patokan retur 9% |

Perilaku di form dan daftar:
- **Laba negatif**: kotak merah, **alasan wajib diisi** sebelum order bisa disimpan.
- **Margin di bawah ambang tetapi masih positif**: peringatan kuning, order tetap bisa disimpan.
- Order yang ditandai muncul di daftar khusus **Order Peringatan** untuk admin.

### 3.5 Harga grosir bertingkat (HPP di bawah batas grosir, awal Rp2.000)

Untuk produk murah, biaya tetap terlalu besar jika ditanggung satu pcs. Sistem menyarankan **Tier 2 dengan minimal order 3 pcs** sebagai harga utama dan menampilkan Tier 1 (1 pcs) sebagai pembanding. Pembagi biaya tetap (n): Tier 1 = 1, Tier 2 = 2, Tier 3 = 5, Tier 4 = 10. Tier 1 dan 2 dibulatkan ke Rp100 terdekat, Tier 3 dan 4 dibulatkan **ke atas** ke Rp100. Tier 2 sengaja memakai pembagi 2 padahal minimal order 3 pcs, sehingga ada penyangga laba.

```
Harga per pcs tier = (HPP + 1.850 ÷ n) ÷ 0,445
```

| Tier | Rentang qty | n | Pembulatan | HPP Rp500 | HPP Rp1.000 | HPP Rp1.800 |
|------|-------------|---|-----------|-----------|-------------|-------------|
| Tier 1 | 1 pcs | 1 | Terdekat | Rp5.300 | Rp6.400 | Rp8.200 |
| Tier 2 (disarankan) | 1 sampai 4 pcs, minimal order 3 pcs | 2 | Terdekat | Rp3.200 | Rp4.300 | Rp6.100 |
| Tier 3 | 5 sampai 9 pcs | 5 | Ke atas | Rp2.000 | Rp3.100 | Rp4.900 |
| Tier 4 | 10 pcs atau lebih | 10 | Ke atas | Rp1.600 | Rp2.700 | Rp4.500 |

Rumus dan pembulatan ini cocok dengan ke-12 harga pada kalkulator rujukan. Jumlah tier, pembagi, pembulatan, dan minimal order tiap tier disimpan di Pengaturan dan bisa diubah admin tanpa mengubah program.

**Contoh laba (HPP Rp1.000, angka dihitung ulang dengan aturan baru, sebelum dan sesudah potongan iklan 11%):**

| Penjualan | Total jual | Laba sebelum iklan | Laba sesudah iklan 11% |
|-----------|-----------|--------------------|------------------------|
| 3 pcs, Tier 2 (Rp4.300) | Rp12.900 | Rp5.147 (39,9%) | Rp3.728 (28,9%) |
| 5 pcs, Tier 3 (Rp3.100) | Rp15.500 | Rp5.162 (33,3%) | Rp3.457 (22,3%) |
| 10 pcs, Tier 4 (Rp2.700) | Rp27.000 | Rp9.075 (33,6%) | Rp6.105 (22,6%) |

Jika CS menjual di bawah minimal order tier yang dipakai (misalnya 1 pcs dengan harga Tier 2), laba bisa negatif dan form menampilkan peringatan merah.

### 3.6 Parameter biaya (tidak ditulis mati)

Admin mengatur parameter per toko atau per platform. Nilai awal:

| Parameter | Nilai awal | Cakupan |
|-----------|-----------|---------|
| Biaya tetap marketplace per pesanan | Rp1.250 | Per toko atau platform |
| Opsi: biaya tetap marketplace dikembalikan saat retur | Ya | Per platform |
| Biaya packing per pesanan | Rp600 | Global, bisa per toko |
| Potongan platform | 22,5% | Per toko |
| Patokan iklan | 11% | Per toko |
| Patokan retur | 9% | Per toko |
| Target margin | 13% | Per toko |
| Batas HPP untuk saran grosir | Rp2.000 | Global |
| Tier saran default | Tier 2, min 3 pcs | Global |
| Batas hari Perlu Dipantau (status Sedang Dikirim) | 7 hari | Global |
| Batas paket siap sebelum sesi jemputan | 1 jam | Global, bisa per kurir |
| Jadwal sesi jemputan | 12.00 dan 16.00 | Per kurir |
| Pagu budget iklan harian | Diisi admin | Per toko dan total |
| Peringatan retur harian | Di atas 10% pesanan | Global |
| Peringatan lonjakan CPC | Di atas 50% | Global |
| Peringatan stok produk terlaris | Kurang dari 5 hari penjualan | Global |
| Batas hari barang retur dianggap tidak sampai | 14 hari | Global |
| Masa Sementara retur (angka berlabel Sementara sebelum Final) | 20 hari | Global |
| Ambang margin order (turunan) | 33% / 22% | Dihitung dari parameter di atas |

**Snapshot.** Setiap order menyimpan salinan (snapshot) HPP dan semua parameter saat dibuat. Jika HPP atau fee berubah bulan depan, laporan lama tidak berubah. Perubahan parameter hanya memengaruhi saran harga dan peringatan berikutnya, bukan order yang sudah tersimpan.

---

## 4. Master produk

HPP diatur manual oleh admin, dan setiap perubahan HPP tercatat di riwayat. Varian (warna, ukuran) dibuat sebagai SKU terpisah. Semua HPP, stok, dan harga memakai satuan pcs. Jika harga beli berupa lusin atau dus, admin mengisi harga beli dan isi per kemasan, lalu sistem menghitung HPP per pcs. Perubahan HPP tidak mengubah order lama karena order menyimpan snapshot HPP.

### 4.1 Kebijakan HPP saat barang masuk

- **HPP barang masuk = harga terakhir.** HPP baru yang disarankan adalah harga beli per pcs pada penerimaan barang terakhir (bukan rata-rata tertimbang).
- **Sistem hanya menyarankan, admin yang menerapkan.** Saat gudang mencatat barang masuk, kolom HPP baru dan HPP lama tampil berdampingan, tetapi HPP produk **tidak berubah otomatis**. Admin menekan **Terapkan** pada saran itu. Alasannya: HPP memengaruhi seluruh data keuangan, jadi perubahannya harus disengaja dan tercatat.
- Penerapan HPP tercatat di riwayat HPP (HPP lama, HPP baru, siapa, kapan, sumber nota barang masuk) dan di audit log.
- **Order lama tidak terpengaruh** karena HPP disimpan sebagai snapshot di tiap order.
- **Nilai persediaan** di dashboard (stok fisik × HPP) memakai **HPP aktif**, bukan snapshot. Ini sengaja, tetapi angka nilai persediaan akan bergeser saat admin menerapkan HPP baru; dashboard menampilkan tanggal penerapan terakhir agar pergeseran bisa dijelaskan.

| Field | Keterangan |
|-------|-----------|
| SKU | Unik, wajib |
| Nama, kategori, foto | Foto membantu gudang mengenali barang |
| Barcode | Dari barcode pabrik atau dibuat otomatis (Code 128), bisa dicetak sebagai label |
| HPP | Diatur manual oleh admin |
| Harga jual saran | Otomatis dari HPP; untuk HPP di bawah batas grosir tampil harga Tier 2 |
| Tier grosir | Daftar minimal qty dan harga per pcs; tier 2 default 3 pcs |
| Stok fisik | Jumlah barang nyata di gudang |
| Stok dipesan | Sudah diorder CS tetapi belum dikirim |
| Stok tersedia | Stok fisik dikurangi stok dipesan |
| Stok minimum | Batas peringatan stok menipis |
| Lokasi rak | Format zona-rak-level, misalnya A-03-2 |
| Satuan, berat, dimensi | Berguna untuk packing dan estimasi ongkir |
| Catatan packing | Misalnya rapuh atau perlu bubble wrap |
| Status | Aktif atau nonaktif (produk nonaktif tidak bisa diorder) |

**Tampilan katalog**
- Pencarian cepat berdasarkan nama, SKU, atau scan barcode; filter kategori, rak, dan stok menipis.
- CS melihat foto, nama, HPP, stok tersedia, rak, dan harga saran (termasuk tier grosir). Gudang melihat foto, nama, rak, barcode, stok, dan HPP.
- Produk dengan stok tersedia 0 tetap tampil dengan label habis, tidak bisa dipilih di form order.

**Manajemen stok** oleh gudang atau admin: barang masuk (jumlah, HPP beli, supplier, tanggal, nomor nota), stock opname (selisih fisik dan sistem dengan alasan), penyesuaian stok (rusak atau hilang, alasan wajib), pindah rak, dan kartu stok per produk yang mencatat setiap mutasi.

---

## 5. Order dari CS

Setiap order tersimpan sebagai satu pesanan marketplace dengan satu atau banyak item. Begitu disimpan, stok tersedia berkurang, order masuk antrean gudang, dan penjualan tercatat.

### 5.1 Order satu per satu

1. Pilih toko (hanya toko milik CS yang login).
2. Isi nomor pesanan marketplace. Wajib dan unik per toko; jika sudah ada, sistem menolak dan menampilkan order lama.
3. Cari atau scan produk, isi qty. Item bisa lebih dari satu. Layar **Buat Order dengan Scan** tersedia untuk input cepat.
4. Isi harga jual aktual per pcs di marketplace. Di sebelahnya tampil harga saran dan tombol "pakai harga saran".
5. Isi nama penerima, kurir, nomor resi (jika sudah ada), dan catatan.
6. Panel di sisi form menampilkan total jual, HPP, biaya, **estimasi laba**, dan margin secara langsung, lengkap dengan peringatan merah atau kuning (ambang bagian 3.4). Potongan biaya iklan tampil Rp0 dengan catatan menunggu input data iklan.
7. Simpan. Status gudang Menunggu Packing, status pesanan Sedang Diproses.

**Validasi**: stok tersedia cukup, produk aktif, qty lebih dari 0, harga jual lebih dari 0, nomor pesanan tidak ganda.

Setelah disimpan, CS bisa mengedit atau membatalkan order selama belum masuk Proses Packing. Order yang sudah dipacking hanya bisa diubah admin (layar Koreksi Order, masuk audit log dengan nilai sebelum dan sesudah).

**Aturan HPP saat order diedit (Edit Order oleh CS atau Koreksi Order oleh admin)**
- Item lama yang tetap: HPP **tetap snapshot lama**. HPP item yang sudah ada **tidak pernah dihitung ulang**, termasuk saat qty atau harga jualnya diubah.
- Item baru yang ditambahkan: memakai **HPP aktif saat itu**, lalu disimpan sebagai snapshot item tersebut.
- Item yang dihapus dari order: snapshotnya ikut hilang dari perhitungan; riwayat perubahan tetap ada di audit log.
- Parameter biaya (persentase, biaya tetap) di order yang diedit juga tidak dihitung ulang; tetap snapshot asli.

### 5.2 Bulk order lewat CSV

Alur:
1. CS memilih **satu toko** dari dropdown (hanya toko yang ia kelola). **Satu impor hanya satu toko.**
2. Mengunduh template dari halaman Bulk Order (tanpa kolom toko), mengisi, lalu mengunggah file.
3. Sistem memvalidasi semua baris untuk toko terpilih dan menampilkan pratinjau: baris valid berwarna normal, baris bermasalah berwarna merah dengan alasannya.
4. CS memperbaiki file atau menekan konfirmasi untuk mengimpor baris yang valid ke toko tersebut.
5. Hasil: ringkasan berapa order berhasil dan gagal, plus unduhan file berisi baris yang gagal beserta alasannya.

Satu baris adalah satu item. Baris dengan nomor pesanan yang sama digabung menjadi satu order di toko terpilih. Satu order bersifat utuh: jika salah satu barisnya gagal, seluruh order itu tidak diimpor.

```
no_pesanan,sku,qty,harga_jual,nama_penerima,kurir,no_resi,catatan
2412160001,SKU-001,2,125000,Budi,SPX,,
2412160001,SKU-014,1,89000,Budi,SPX,,
5810099221,SKU-001,1,119000,Sari,J&T,JP123456,Hadiah
2412160777,SKU-020,3,15000,Rina,JNE,,
```

| Kolom | Wajib | Aturan |
|-------|-------|--------|
| toko | Tidak | Dipilih di dropdown sebelum unggah, jadi tidak wajib di file. Jika kolom ini ada dan berbeda dari toko terpilih, baris itu gagal |
| no_pesanan | Ya | Unik per toko; tidak boleh sudah ada di sistem |
| sku | Ya | Harus terdaftar dan aktif |
| qty | Ya | Bilangan bulat lebih dari 0; tidak melebihi stok tersedia |
| harga_jual | Ya | Angka per pcs, tanpa titik atau simbol Rp; lebih dari 0 |
| nama_penerima | Ya | Sama untuk semua baris dalam satu no_pesanan |
| kurir | Ya | Dari daftar kurir mitra marketplace (misalnya SPX, JNE, J&T, SiCepat, AnterAja, Ninja Xpress, ID Express, Pos Indonesia, GoSend, GrabExpress); daftar dan alias nama dikelola admin di **Pengaturan › Kurir dan Alias** (bagian 6.4a), huruf besar kecil diabaikan; sama dalam satu no_pesanan |
| no_resi | Tidak | Jika diisi, unik |
| catatan | Tidak | Teks bebas, maksimal 200 karakter |

**Ketentuan file**
- Format .csv dan .xlsx didukung; pemisah koma atau titik koma dikenali otomatis karena Excel Indonesia sering memakai titik koma.
- Encoding UTF-8, baris pertama adalah header, maksimal 2.000 baris per unggahan.
- Jika kolom harga_jual dikosongkan, CS bisa memilih opsi "isi otomatis dengan harga saran" sebelum impor.
- Setiap unggahan tercatat di riwayat impor (siapa, kapan, **toko**, berapa berhasil dan gagal).

---

## 6. Alur gudang

Tim gudang bekerja dari antrean order yang diperbarui otomatis. Tampilan dibuat responsif untuk HP dan tablet, dengan tombol besar dan kolom input yang siap menerima scanner barcode.

### 6.1 Antrean order

- Kolom: nomor pesanan, toko, kurir, **Produk (ringkas)**, jumlah item, waktu masuk, status.
- **Produk (ringkas)**: SKU dan nama produk dalam satu baris (item pertama, lalu "+n item"), dipotong dengan ellipsis; tooltip berisi daftar penuh. Gaya yang sama dipakai di layar Packing (satu item per baris: SKU · nama, di HP dengan rak di baris kedua).
- **Tab status sekaligus filter**: Semua · Menunggu Packing · Proses Packing · Diterima Kurir (selesai packing), masing-masing dengan jumlah order. Dropdown status terpisah tidak ada.
- Filter lain: toko, kurir, tanggal. Urutan default dari yang paling lama.
- Setiap baris punya kotak centang, ditambah "pilih semua" untuk halaman yang tampil dan opsi memilih semua hasil filter, karena volume bisa mencapai 3.000 order per hari. Hanya order berstatus Menunggu Packing atau Proses Packing yang bisa dicentang.
- Tiga status gudang yang diubah tim gudang: **Menunggu Packing** (order baru dari CS), **Proses Packing** (sedang diambil dan dipacking), dan **Diterima Kurir** (paket sudah diserahkan ke kurir). Order Diterima Kurir keluar dari antrean aktif dan tersimpan di tab riwayat.

### 6.2 Rincian Barang (picking list), berupa pop up

Tombol aktif saat satu atau lebih order dicentang dan menampilkan jumlah order yang dipilih. Tanpa centang, tombol nonaktif.

- Muncul **pop up** berisi akumulasi barang dari seluruh order yang dicentang: nama produk dan total qty. Produk yang sama dari beberapa order dijumlahkan.
- Kolom: foto, nama produk, SKU, lokasi rak, total qty. Urutan berdasarkan lokasi rak agar rute pengambilan efisien.
- Bagian bawah: jumlah order, jumlah jenis barang, total pcs.
- Tombol Cetak atau simpan PDF, tab "Per Pesanan" untuk pecahan qty tiap order, dan tombol "Mulai Packing" yang mengubah semua order terpilih menjadi Proses Packing.
- Data dihitung ulang setiap pop up dibuka, sehingga order yang dibatalkan CS setelah dicentang tidak ikut terhitung.

### 6.3 Packing dan pengiriman

1. Petugas mengambil barang sesuai Rincian Barang, lalu menekan Mulai Packing (status Proses Packing).
2. Di layar **Packing pesanan {no. pesanan}** (halaman penuh dengan breadcrumb "Antrean › {no. pesanan}"), petugas scan barcode tiap barang. Sistem mencocokkan SKU dan qty; salah barang atau kelebihan qty memunculkan peringatan.
3. Setelah semua item cocok, cetak label atau slip packing (toko, nomor pesanan, isi paket, nama penerima) dan tempel di paket.
4. Isi atau scan nomor resi jika belum diisi CS.
5. Letakkan paket di area kurir yang sesuai, menunggu sesi jemputan. Status tetap Proses Packing sampai paket diserahkan.

### 6.4 Serah terima ke kurir

Gudang bekerja dalam dua gelombang packing, sekitar pukul 12.00 dan 16.00, tetapi waktu jemput sebenarnya mengikuti kebijakan tiap kurir (sebagian hanya sore). Jadwal jemputan diatur per kurir oleh admin (12.00, 16.00, atau keduanya). Menu **Serah Terima** dikelompokkan per kurir. Antrean menampilkan sesi jemputan terdekat dengan hitung mundur. Paket yang belum selesai dipacking 1 jam sebelum sesi ditandai kuning (batas waktu diatur admin).

**Cara utama: scan nomor pesanan setelah packing selesai** (scanner barcode atau kamera HP):
1. Petugas scan barcode nomor pesanan (atau resi). Alat scan memakai mode keyboard (mengetik lalu Enter), kolom scan selalu terfokus.
2. Setiap scan masuk ke **Daftar scan sesi ini** dan divalidasi:

| Hasil | Arti |
|-------|------|
| Siap diserahkan | Sudah selesai packing dan kurir sesuai sesi |
| Belum selesai packing | Ditolak |
| Kurir tidak sesuai sesi | Peringatan, misalnya paket J&T di sesi SPX |
| Sudah diserahkan | Ditolak |
| Duplikat | Hanya berbunyi, tidak masuk dua kali |
| Tanpa nomor resi | Ditolak |

3. Petugas memilih (atau pilih semua) baris berstatus Siap lalu menekan **Tandai Diterima Kurir (n)** secara massal.
4. Efek: stok fisik berkurang, status pesanan otomatis **Sedang Dikirim** di menu Penjualan, tercatat per petugas, kurir, dan sesi jemputan (12.00 atau 16.00).
5. Setelah dikonfirmasi, **hanya admin** yang dapat membatalkan.

**Cadangan bila scan gagal** (barcode rusak, kamera sulit fokus, scanner error): (1) ketik atau tempel nomor pesanan atau resi di kolom pencarian (sistem juga mencocokkan 4 digit terakhir resi); (2) centang paket dari daftar lalu tekan Tandai Diterima Kurir; (3) **Tandai Manual** dengan alasan wajib. Setiap penandaan mencatat caranya (Scan, Ketik, atau Manual); penandaan Manual muncul di laporan admin agar bisa dicek.

Sebelum kurir pergi, gudang melihat daftar paket Proses Packing yang belum diserahkan agar tidak tertinggal ke sesi berikutnya.

**Riwayat Serah Terima dan pembatalan oleh admin** (Laporan › Riwayat Serah Terima, hanya admin):
- Daftar semua penandaan Diterima Kurir: jam, sesi, kurir, nomor pesanan, resi, petugas, cara (Scan, Ketik, Manual beserta alasan), status. Filter: tanggal, kurir, sesi, petugas, cara, pencarian nomor pesanan atau resi. Ekspor CSV.
- Ringkasan: jumlah diserahkan hari itu, jumlah Manual (perlu dicek), jumlah dibatalkan admin.
- **Batalkan serah terima** (hanya admin, alasan wajib): stok fisik dan stok dipesan dikembalikan, status gudang kembali Proses Packing, status pesanan kembali Sedang Diproses, tercatat di audit log. Tidak bisa dibatalkan bila pesanan sudah Pesanan Selesai atau Retur (gunakan Koreksi Order). Petugas gudang dan CS tidak melihat tombol ini.

**6.4a Kurir dan Alias Nama** (Pengaturan, admin): tabel kurir dengan nama resmi, alias nama (dipakai saat impor CSV), jadwal jemputan (12.00, 16.00, atau keduanya), batas paket siap sebelum sesi (default 1 jam), dan status. Alias harus unik di seluruh kurir. Kurir tidak dihapus, hanya dinonaktifkan. Impor CSV dengan kurir yang tidak ada di nama atau alias gagal dengan alasan "kurir tidak dikenali". Perubahan tercatat di audit log dan tidak mengubah order lama.

### 6.5 Scan lewat HP (Android dan iPhone)

Scan memakai kamera lewat halaman web aplikasi tanpa instal, sehingga cara kerjanya sama di Android dan iPhone. Layar HP tersedia untuk Serah Terima dan Packing (breadcrumb ringkas "‹ Antrean › {no. pesanan}").

- Browser: Chrome di Android dan Safari di iPhone, versi terbaru. Aplikasi bisa ditambahkan ke layar utama agar tampil layar penuh.
- Pembaca barcode memakai pustaka JavaScript (misalnya ZXing) yang berjalan di semua browser, bukan fitur pembaca bawaan browser yang tidak tersedia di semua perangkat.
- **Wajib HTTPS** dengan sertifikat valid; izin kamera diminta sekali saat pertama dipakai.
- Mode scan beruntun: kamera tetap terbuka dan tiap barcode yang terbaca langsung tercatat tanpa menekan tombol. Nomor yang sama tidak dihitung dua kali.
- Umpan balik tiap scan: suara dan kilatan warna (hijau berhasil, merah gagal atau paket bukan milik kurir yang sedang diserahkan). Getar hanya tambahan di Android.
- Format: Code 128 (resi umum), QR, dan EAN-13. Tombol senter tampil jika perangkat mendukung.
- **Syarat lolos uji sebelum rilis**: dites di minimal satu HP Android dan satu iPhone, memakai resi cetak asli dari setiap kurir mitra, termasuk label kusut dan cahaya redup. Target: terbaca sekitar 2 detik pada pencahayaan gudang normal.

Barang masuk dan stock opname dikerjakan gudang dari menu Stok, lengkap dengan scan barcode lewat kamera HP atau scanner.

### 6.6 Aturan tampilan: breadcrumb dan pop up

- **Halaman penuh anak menu** memakai breadcrumb di atas judul (contoh: "Antrean › 2412160001"; "Penjualan › Koreksi Order 2412160102").
- **Pop up** (Rincian Barang, Rincian Order CS, Rincian Order admin, Tandai Retur, Buat Order dengan Scan) **tidak** memakai breadcrumb: cukup judul, baris identitas order, dan tombol Tutup, dengan latar yang digelapkan.

### 6.7 Kondisi kosong dan error

Semua layar memakai pola yang sama.
- **Kondisi kosong**: ikon, judul pendek, satu kalimat penjelasan, dan satu tombol bila ada tindakan yang masuk akal. Contoh: antrean tanpa order, hasil filter kosong (tombol Reset filter), daftar scan kosong, katalog belum berisi produk, belum ada spend iklan (potongan biaya iklan masih Rp0), operator belum punya toko, tidak ada retur menunggu, tidak ada order peringatan.
- **Kondisi error**: pesan menyebut apa yang terjadi dan apa yang bisa dilakukan, tanpa menyalahkan pengguna. Mencakup: login gagal (dengan hitungan percobaan), koneksi terputus (perubahan dan scan tidak dicatat saat offline), 403 tidak punya akses, 404 tidak ditemukan atau bukan milik toko pengguna, sesi berakhir, resi tidak ditemukan saat scan (cadangan: ketik 4 digit terakhir atau Tandai Manual), file impor tidak bisa dibaca, dan 500 kesalahan server dengan kode yang bisa disalin untuk admin.

---

## 7. Status order, stok, dan penjualan

Setiap order punya dua status yang berjalan paralel: **status gudang** (diubah tim gudang) dan **status pesanan marketplace** (dipantau dan diubah CS, mengikuti Shopee atau TikTok Shop). Keduanya bertemu saat gudang menandai Diterima Kurir: status pesanan otomatis menjadi Sedang Dikirim. Stok tersedia berkurang saat order dibuat; stok fisik berkurang saat Diterima Kurir.

### 7.1 Status gudang (diubah tim gudang)

| Status | Arti | Efek pada stok |
|--------|------|----------------|
| Menunggu Packing | Order baru dari CS, antre di gudang | Stok dipesan bertambah, stok tersedia berkurang |
| Proses Packing | Sedang diambil dan dipacking | Tidak berubah |
| Diterima Kurir | Paket sudah diserahkan ke kurir pada sesi jemputan | Stok fisik dan stok dipesan sama-sama berkurang |

### 7.2 Status pesanan marketplace (dipantau dan diubah CS)

| Status | Arti | Efek pada penjualan dan laba | Diubah oleh |
|--------|------|------------------------------|-------------|
| Sedang Diproses | Order dibuat, paket belum diserahkan ke kurir | Penjualan tercatat, laba estimasi | Otomatis saat order disimpan |
| Sedang Dikirim | Paket sudah di tangan kurir | Tidak berubah | Otomatis saat gudang menandai Diterima Kurir |
| Pesanan Selesai | Pembeli menerima dan pesanan selesai di marketplace | Laba menjadi final | CS toko tersebut atau admin |
| Retur | Dikembalikan atau dibatalkan pembeli setelah dikirim | Pendapatan batal, kerugian retur tercatat | CS toko tersebut atau admin |
| Dibatalkan | Batal sebelum Diterima Kurir | Stok dilepas, order keluar dari laporan | CS (sebelum Proses Packing) atau admin |

Alur normal: gudang Menunggu Packing, Proses Packing, Diterima Kurir; bersamaan itu pesanan Sedang Diproses, Sedang Dikirim, lalu Pesanan Selesai atau Retur. Pembatalan hanya bisa sebelum Diterima Kurir; Retur hanya setelahnya.

**Aturan tambahan**
- Setiap perubahan status di kedua jalur tercatat (siapa, kapan, dari status apa) dan terlihat di detail order.
- CS hanya mengubah status pesanan toko miliknya. Sedang Dikirim terisi otomatis dari gudang dan tidak diubah manual oleh CS; koreksi hanya oleh admin dengan alasan.
- Order yang sudah Diterima Kurir tidak bisa dibatalkan, hanya diretur.
- Pesanan Selesai terkunci; hanya admin yang bisa membukanya kembali.
- Koreksi order oleh admin masuk audit log dengan nilai sebelum dan sesudah.

### 7.3 Retur

Saat CS menandai Retur (pop up Tandai Retur), form meminta **alasan retur**, **penanggung ongkir retur**, dan nominal ongkir jika ditanggung penjual. Order muncul di daftar **Retur Masuk** gudang. Gudang mengonfirmasi kondisi barang: **kembali dan layak jual**, **kembali tetapi tidak layak jual**, atau **tidak sampai**. Barang yang belum kembali setelah batas hari tertentu (14 hari, diatur admin) dianggap tidak sampai.

**Aturan keuangan retur (final)**

| Komponen | Perlakuan pada order retur |
|----------|----------------------------|
| Pendapatan (harga jual) | **Dibatalkan** dari omzet; komisi platform ikut batal |
| HPP barang | Dipotong **hanya jika** barang tidak kembali atau kembali tetapi tidak layak jual |
| Biaya packing Rp600 | **Selalu menjadi kerugian** |
| Biaya tetap marketplace Rp1.250 | **Tidak memotong** laba (dikembalikan marketplace; opsi Pengaturan "dikembalikan saat retur" = Ya) |
| Ongkir retur | Dipotong **hanya jika** kesalahan penjual |
| Stok | Bertambah **hanya jika** barang kembali dalam kondisi layak jual |
| Tanggal pembukuan | Kerugian retur dibukukan pada **tanggal order asli** |

```
Kerugian retur = Rp600 (packing)
               + HPP × qty      (jika barang tidak kembali atau tidak layak jual)
               + Ongkir retur   (jika kesalahan penjual)
```

Contoh (angka buatan): order dengan HPP Rp15.000, barang tidak kembali, salah kirim namun ongkir belum diisi → kerugian Rp15.600 (HPP 15.000 + packing 600); ongkir retur Rp0 dengan penanda "ongkir belum diisi".

**Penanggung ongkir retur (default)**

| Alasan retur | Penanggung ongkir (default) |
|--------------|-----------------------------|
| Gagal COD atau pembeli menolak, dengan tag penanggungan ongkir dari marketplace | Marketplace |
| Salah kirim variasi atau ukuran | Penjual |
| Barang kurang atau tidak lengkap | Penjual |
| Indikasi palsu atau KW | Penjual |
| Pesanan tanpa tag penanggungan ongkir dari marketplace | Penjual |
| Barang rusak atau alasan lain | CS memilih |

Aturan default mengikuti ketentuan Shopee dan berlaku sama untuk TikTok Shop; admin bisa mengubahnya per platform. CS bisa mengubah penanggung ongkir manual; perubahan dari default tercatat di audit log.

Ongkir retur yang ditanggung penjual diinput di kolom **Ongkir retur ditanggung penjual (Rp)** oleh CS toko tersebut atau admin. Besarannya belum diketahui: saat kosong dihitung Rp0 dan order diberi penanda "ongkir belum diisi", sehingga laporan menandai profit toko tersebut belum lengkap. Ongkir yang ditanggung marketplace tidak mengurangi laba.

**Laporan retur** menampilkan jumlah dan nilai retur per alasan, per toko, dan total kerugian, dengan rincian HPP, packing, dan ongkir. Retur karena salah kirim atau barang kurang membantu menilai ketelitian packing.

---

## 8. Dashboard dan laporan

### 8.1 Menu Penjualan (CS dan admin)

Status pesanan marketplace ditempatkan satu halaman dengan data penjualan, bernama **Penjualan**, karena keduanya berasal dari order yang sama. Urutan menu CS: Dashboard, Katalog Produk, Buat Order, Bulk Order, Penjualan, Laporan Toko. Admin memakai halaman Penjualan yang sama untuk seluruh toko dan CS.

- **Kartu ringkasan**: jumlah order, omzet, **laba pesanan selesai** dan **laba pesanan sedang dikirim** sesuai filter aktif.
- **Tab status** dengan angka: Semua, Sedang Diproses, Sedang Dikirim, Pesanan Selesai, Retur, dan Perlu Dipantau.
- **Filter**: toko (CS memilih satu atau semua tokonya), rentang tanggal, kurir, pencarian nomor pesanan atau resi. Admin menambah filter CS.
- **Tabel**: nomor pesanan, toko, tanggal, kurir dan resi, status gudang (hanya baca), status pesanan, total jual, laba, dan umur status dalam hari.
- **Ubah status**: pilihan per baris, atau centang banyak baris lalu pilih status.
- **Ubah Status Massal CSV/XLSX, per toko**: CS memilih **satu toko** dari dropdown (hanya toko yang ia kelola), lalu mengunggah file dengan dua kolom `no_pesanan` dan `status`. Satu impor hanya satu toko. Sistem mencocokkan `no_pesanan` di file dengan order toko terpilih lalu mengubah statusnya; nomor di luar toko itu **gagal**. Riwayat impor menampilkan kolom Toko.
- **Kelompokkan** berdasarkan Toko atau CS (admin) dengan baris subtotal omzet, laba, dan jumlah order per status. Untuk CS, kelompok per toko saja.
- **Detail order**: pop up Rincian Order (item, harga, rincian biaya dan laba, riwayat status di kedua jalur).
- Tab **Perlu Dipantau**: order Sedang Dikirim lebih dari 7 hari (batas diatur admin), dan order yang masih Menunggu Packing atau Proses Packing melewati sesi jemputan.

**Istilah laba**
- **Tingkat periode** (Penjualan, Dashboard CS, Laporan Toko, Laporan dan Audit, Koreksi Order): **laba pesanan selesai** (order Pesanan Selesai, final) dan **laba pesanan sedang dikirim** (order Sedang Diproses dan Sedang Dikirim, belum final). Retur memakai nilai dikoreksi.
- **Tingkat order** (Rincian Order): memakai "estimasi" sampai spend iklan tersinkron; sesudahnya muncul catatan "spend iklan tgl xx tersinkron".

### 8.2 Dashboard Admin

Omzet, HPP, biaya (potongan platform, biaya tetap marketplace, packing, iklan, kerugian retur), laba bersih, dan margin untuk hari ini, minggu ini, dan bulan ini, dengan filter rentang tanggal. Perbandingan per toko, per CS, per platform, dan per produk. Produk terlaris, produk margin rendah atau minus, order dengan laba negatif. Stok menipis dan nilai persediaan (stok fisik dikali **HPP aktif**, bukan snapshot; lihat 4.1). Ekspor ke CSV dan Excel.

### 8.3 Dashboard CS

Order hari ini dan statusnya per toko yang dipegang. Omzet dan laba toko sendiri. Daftar order yang perlu tindakan: dibatalkan karena stok habis, laba negatif, atau resi belum terisi, serta order di tab Perlu Dipantau.

### 8.4 Laporan Toko (CS)

Per toko milik CS. Tile atas: omzet bersih (setelah retur) · Total HPP · laba pesanan selesai · laba pesanan sedang dikirim · rasio retur. Tabel per toko memuat kolom kerugian retur dan kartu rumus laba.

### 8.5 Dashboard Gudang

Jumlah order Menunggu Packing, Proses Packing, dan Diterima Kurir hari ini, dikelompokkan per kurir dan sesi jemputan (12.00 dan 16.00). Stok menipis dan tugas hari ini. Harga jual dan laba tidak tampil.

### 8.6 Biaya iklan nyata per toko

Sistem rekap iklan "Rekap Iklan & Profit Bersih Marketplace" diterapkan langsung di aplikasi, tidak disambung ke Google Sheet. HPP, jumlah pesanan, omset, dan retur sudah ada di aplikasi dari order CS, sehingga yang masih diketik manual hanya tiga angka dari pengelola iklan marketplace: **biaya iklan (spend), jumlah klik, dan pesanan iklan**, plus **tanggal iklan**. Aplikasi mulai dari data kosong dan tanpa API pihak ketiga.

**Logika yang dipakai adalah logika aplikasi.** Bila berbeda dengan Google Sheet (potongan per pesanan dan sistem cadangan retur), yang berlaku adalah logika aplikasi di PRD ini.

**Pemetaan sheet ke aplikasi**

| Di Google Sheet | Di aplikasi |
|-----------------|-------------|
| Tanggal, nama toko | Dipilih dari toko milik pengguna; ditambah **Tanggal iklan** |
| Biaya iklan, jumlah klik, pesanan iklan | Input manual per toko per hari, atau impor CSV |
| Total pesanan, omset kotor (GMV), total HPP | Otomatis dari order hari itu (harga jual dan HPP snapshot) |
| Pesanan dan omset batal atau retur | Otomatis dari order berstatus Retur atau Dibatalkan, dicatat pada tanggal order dibuat |
| Platform, tarif admin, biaya proses dan packing | Otomatis dari Pengaturan per toko (pengganti sheet Master); biaya dipecah 1.250 dan 600 |
| Cadangan retur / Cadangan COD | **Dihapus** dari laba; diganti realisasi retur vs patokan 9% |
| CPC, omset bersih, profit bersih, ROAS Gross, ROAS Real, margin, rasio retur | Dihitung otomatis |
| Rekomendasi keputusan (Scale Up, Pertahankan, Cut Loss) | Otomatis dari ambang ROAS |
| Catatan evaluasi | Kolom catatan |
| Sheet Dashboard & Ringkasan | Dashboard Admin, termasuk realisasi retur vs patokan |

**Rumus**

```
Omzet bersih = GMV − Omzet retur
Profit bersih = Omzet bersih
              − HPP terjual (pesanan yang tidak diretur)
              − Potongan platform (22,5%)
              − Biaya tetap marketplace (1.250 × (pesanan − pesanan retur))
              − Biaya packing (600 × semua pesanan)
              − Spend iklan
              − Kerugian retur (HPP tak kembali/tak layak + ongkir retur penjual)

ROAS Real  = Omzet bersih ÷ Spend iklan
ROAS Gross = GMV ÷ Spend iklan
```

Keputusan iklan memakai **ROAS Real**, bukan ROAS Gross. Packing Rp600 pada order retur ada di kolom packing, bukan dihitung dua kali di kerugian retur pada rekap ini. Laporan Retur (bagian 7.3) menampilkan total kerugian per retur *termasuk* packing agar terlihat utuh.

**Sementara dan Final.** Retur dicatat pada tanggal order dibuat. Karena CS baru memantau status order sekitar 7 hari kemudian (dan masa Sementara retur diatur **20 hari**), angka terbaru berstatus **Sementara** dan bisa berubah saat retur masuk; setelah masa pantau lewat, hari itu ditandai **Final**. Keputusan iklan sebaiknya bersandar pada tren yang sudah Final.

### 8.7 Patokan 9% dan realisasi retur

Patokan retur 9% **tidak dipotong di muka** dari laba. Ia dipakai untuk harga saran, ambang margin order, dan sebagai pembanding laporan. Yang masuk ke laba hanya kerugian retur yang benar-benar terjadi (bagian 7.3).

**Realisasi retur vs patokan 9%** per toko membandingkan kerugian retur nyata dengan 9% × omzet kotor, lalu menampilkan status **Di bawah patokan** atau **Di atas patokan**. Hasil berlabel **Sementara** sampai masa Sementara retur (20 hari, parameter) lewat. Menggantikan "Audit cadangan retur" (surplus/defisit) pada versi 1.

| Kondisi retur | Stok | Pengurangan laba |
|---------------|------|------------------|
| Barang kembali dan layak jual | Stok bertambah | Packing Rp600 (+ ongkir bila salah penjual) |
| Barang kembali tetapi tidak layak jual | Dicatat barang rusak | HPP + packing (+ ongkir bila salah penjual) |
| Barang tidak sampai gudang | Tidak ada | HPP + packing (+ ongkir bila salah penjual) |

### 8.8 Ambang ROAS dihitung dari parameter

Di sheet, angka 9,09x dan 4,17x tertulis tetap di dalam rumus. Di aplikasi keduanya dihitung dari Pengaturan:

```
Target prima = 1 ÷ patokan iklan                    = 1 ÷ 0,11         = 9,09
BEP          = 1 ÷ (patokan iklan + target margin)  = 1 ÷ (0,11+0,13) = 4,17
```

| ROAS Real | Rekomendasi |
|-----------|-------------|
| Sama dengan atau di atas target prima | Scale Up: naikkan budget 15% tiap 3 hari |
| Antara BEP dan target prima | Pertahankan dan optimasi |
| Di bawah BEP | Evaluasi atau Cut Loss: pangkas spend atau matikan iklan boros |

### 8.9 Fitur halaman Iklan

- **Input spend**: pilih toko, **tanggal iklan**, isi spend, klik, dan pesanan iklan. **Klik dan pesanan iklan ikut tanggal iklan**: ketiganya disimpan per toko per tanggal iklan dan dipakai bersama untuk CPC, ROAS, dan impor CSV. Operator Iklan mengisi toko yang ditugaskan admin, CS hanya melihat toko miliknya, admin bisa semuanya. Data tanggal lampau terkunci kecuali oleh admin.
- Begitu spend tersimpan, order toko pada tanggal iklan itu **disinkronkan**: potongan biaya iklan terhitung dan label order berubah dari "menunggu input data iklan" ke "spend iklan tgl xx tersinkron".
- **Impor CSV** spend harian (kolom: tanggal iklan, toko, spend, klik, pesanan iklan).
- **Pagu budget harian** per toko dan total; peringatan saat spend melewati pagu.
- **Peringatan otomatis** (pengganti pelaporan manual di SOP): realisasi retur melebihi patokan 9%, toko rugi 2 hari berturut-turut, retur harian di atas 10% pesanan, lonjakan CPC di atas 50%, dan stok produk terlaris kurang dari 5 hari penjualan. Semua ambang bisa diubah admin.
- **Realisasi retur vs patokan 9%** per toko (bagian 8.7).
- **Laporan mingguan otomatis** (7 hari): spend, GMV bersih, laba bersih, ROAS Real, varian retur, serta perbandingan Shopee dan TikTok Shop, siap diunduh untuk laporan Senin pagi.
- **Pengecekan silang**: kolom opsional "omset menurut marketplace" untuk membandingkan dengan GMV dari order di aplikasi, sehingga order yang belum diinput CS ketahuan.

**Rilis**: Fase 2. Karena inputnya hanya tiga angka per toko per hari, bagian ini bisa dimajukan ke Fase 1 jika diperlukan.

### 8.10 Rekap Toko (Operator Iklan)

Satu layar baca-saja, **satu baris per toko** yang ditugaskan ke operator. Tidak ada laporan order per pesanan.

| Kolom | Isi |
|-------|-----|
| Order | Jumlah order |
| Omzet kotor | GMV |
| Retur | Jumlah order retur dan nilainya |
| Omzet bersih | Omzet kotor − omzet retur |
| HPP | Total HPP pesanan yang tidak diretur |
| Rincian potongan | Platform 22,5% · biaya tetap marketplace Rp1.250 · packing Rp600 · biaya iklan (spend) |
| Kerugian retur | HPP tak kembali/tak layak dan ongkir penjual |
| Laba bersih | Nilai dan margin |
| ROAS Real | Omzet bersih ÷ spend |

- Tampilan nilai bisa diganti **Hari / Minggu / Bulan / Tahun** dengan panah pindah periode.
- Filter **Toko** dan **Platform**; kolom bisa disort.
- **Ekspor dibuka** (CSV/Excel); urutan kolom mengikuti tabel ini agar mudah ditempel ke rekap lain.
- Operator melihat total HPP dan laba per toko; HPP per produk tetap tersembunyi.

---

## 9. Skema data

Tabel utama dan isinya. Nama tabel bersifat usulan dan dapat disesuaikan tim pengembang.

| Tabel | Isi utama | Catatan |
|-------|-----------|---------|
| users | Nama, username, password (hash), peran, status aktif | Peran: admin, cs, gudang, operator_iklan |
| stores | Nama toko, platform, status aktif | Platform: Shopee, TikTok Shop, lainnya |
| user_stores | Relasi pengguna ke toko | Banyak ke banyak; satu toko satu CS dan satu operator iklan |
| fee_settings | Per toko: **biaya tetap marketplace (1.250), flag dikembalikan saat retur, biaya packing (600)**, persen platform (tarif, gratis ongkir, cashback), **patokan iklan, patokan retur**, target margin | Menyimpan tanggal berlaku |
| products | SKU, nama, kategori, barcode, HPP, stok fisik, stok dipesan, stok minimum, rak, satuan, berat, dimensi, catatan | SKU dan barcode unik |
| product_price_tiers | Produk, nomor tier, minimal qty, harga per pcs | Tier 2 default min 3 pcs |
| hpp_history | Produk, HPP lama, HPP baru, siapa (admin yang menerapkan), kapan, sumber (manual atau saran dari barang masuk), nomor nota | HPP saran dari barang masuk baru berlaku setelah admin menekan Terapkan |
| locations | Kode rak (zona, rak, level) | Satu gudang |
| stock_movements | Produk, jenis (masuk, dipesan, lepas, keluar, penyesuaian, retur), qty, saldo, referensi, pengguna, alasan | Dasar kartu stok |
| orders | Toko, no_pesanan, CS, penerima, kurir, resi, status, total jual, total HPP, biaya, **potongan iklan, tanda iklan tersinkron**, laba, margin, penanda peringatan, alasan | Unik pada toko dan no_pesanan |
| order_items | Order, produk, qty, harga jual per pcs, HPP saat itu | Snapshot HPP per item |
| order_status_logs | Order, jalur (gudang atau pesanan), status lama, status baru, pengguna, waktu | Riwayat status |
| handover_logs | Order, sesi jemputan, kurir, petugas, cara (scan, ketik, manual), alasan manual, waktu, pembatalan oleh admin (siapa, kapan, alasan) | Usulan baru untuk scan nomor pesanan |
| couriers | Nama resmi, alias (unik), jadwal jemputan, batas paket siap, status aktif | Dikelola admin |
| bulk_imports | Pengguna, **toko**, jenis (order baru atau ubah status), nama file, jumlah berhasil dan gagal, file error | Riwayat impor |
| ad_costs | Toko, **tanggal iklan, tanggal input**, spend, klik, pesanan iklan, pagu harian, sumber (manual atau impor), pengguna | Biaya iklan nyata |
| stock_opnames | Tanggal, produk, stok sistem, stok fisik, selisih, alasan | Fase 2 |
| returns | Order, alasan, penanggung ongkir (marketplace atau penjual), nominal ongkir retur, ada tag marketplace, kondisi barang (layak jual, tidak layak jual, tidak sampai gudang), **kerugian HPP, kerugian packing, kerugian ongkir**, stok kembali atau rusak | Fase 2 penuh; retur sederhana Fase 1. Dibukukan pada tanggal order asli |
| audit_logs | Pengguna, aksi, tabel, nilai sebelum dan sesudah, waktu | Untuk HPP, stok, parameter, status |

**Snapshot di order** menyimpan: HPP tiap item, biaya tetap marketplace, biaya packing, serta persentase platform, patokan iklan, dan patokan retur yang berlaku saat order dibuat.

Tabel `orders` menyimpan dua status terpisah: status gudang (menunggu_packing, proses_packing, diterima_kurir) dan status pesanan (sedang_diproses, sedang_dikirim, selesai, retur, dibatalkan), beserta waktu tiap perubahan, sesi jemputan (12.00 atau 16.00), dan alasan retur.

**Aturan integritas**
- `order_items.hpp_snapshot` tidak pernah ditulis ulang oleh perubahan HPP produk. Pada edit atau koreksi order, hanya item baru yang mengambil HPP aktif.
- Pembuatan order, pelepasan stok, dan pengiriman berjalan dalam satu transaksi database dengan penguncian baris stok, supaya dua CS yang order bersamaan tidak membuat stok minus.
- Stok dipesan tidak boleh melebihi stok fisik, dan stok tersedia tidak boleh negatif.
- Data tidak dihapus permanen; produk, toko, dan pengguna dinonaktifkan.
- Saat spend iklan tersimpan atau diubah, potongan iklan order pada tanggal iklan dihitung ulang dan tercatat di audit log.
- Impor status massal menolak `no_pesanan` yang tidak ada di toko terpilih.

---

## 10. Teknis dan non-fungsional

Bagian ini adalah rekomendasi; stack final bisa ditentukan bersama pengembang.

| Aspek | Rekomendasi |
|-------|-------------|
| Hosting | VPS sendiri, minimal 4 vCPU dan 8 GB RAM untuk sampai 3.000 pesanan per hari, 7 CS, 35 toko, kurang dari 1.000 SKU; database diberi indeks pada toko, no_pesanan, status, dan tanggal, laporan berat memakai tabel ringkasan harian |
| Aplikasi | Web app responsif (satu kode untuk laptop, HP, tablet); contoh stack Laravel atau Next.js |
| Penerapan | Docker, Nginx sebagai reverse proxy, HTTPS wajib (kamera browser untuk scan hanya jalan di HTTPS) |
| Backup | Cadangan database otomatis setiap malam (di luar jam kerja gudang) ke lokasi di luar VPS, simpan 14 hari, uji pemulihan berkala |
| Keamanan | Password di-hash, pembatasan percobaan login, sesi kedaluwarsa, hak akses diperiksa di server, audit log |
| Scanner barcode | Semua jenis scanner didukung selama mengirim hasil scan sebagai ketikan (mode keyboard atau HID): USB berkabel, USB nirkabel 2,4 GHz, dan Bluetooth, 1D maupun 2D. Scanner HP memakai kamera lewat browser di Android dan iPhone (butuh HTTPS), membaca Code 128, EAN-13, UPC, dan QR. Scanner yang hanya bermode serial (SPP) perlu dipindah ke mode HID |
| Printer label | Printer thermal lewat fitur cetak browser, dengan pilihan ukuran di pengaturan (layar Pengaturan Ukuran Cetak). Label resi: 100x150 mm (A6) atau 80x100 mm. Label harga, barcode, dan SKU produk: 58x40 mm, 40x30 mm, dan 30x20 mm. Slip packing: roll 80 mm atau 58 mm. Rincian Barang: A4 PDF. Merek yang umum: Xprinter, Codeshop, Eppos (E-POS), dan TSC; semuanya perlu diuji pada printer yang dipakai. Cetak dari iPhone terbatas pada printer yang mendukung AirPrint atau aplikasi bawaan printer, jadi cetak label sebaiknya dari komputer di meja packing |
| Bahasa dan format | Bahasa Indonesia, zona waktu WIB, format Rupiah tanpa desimal, desimal persen dengan koma |
| Performa | Pencarian produk dan antrean gudang di bawah 2 detik (antrean dipaginasi 50 baris); Rincian Barang untuk 500 order terpilih di bawah 3 detik; pratinjau CSV 2.000 baris di bawah 15 detik; sesi scan massal ratusan nomor pesanan tidak menghambat input berikutnya |
| Ketersediaan | Jam operasional 08.00 sampai 19.00 WIB; pemeliharaan dijadwalkan di luar jam itu. Perlu internet di gudang; mode offline tidak termasuk lingkup |

---

## 11. Fase rilis, asumsi, dan pertanyaan terbuka

### 11.1 Fase rilis

| Fase | Isi |
|------|-----|
| Fase 1 (MVP) | Login dan 4 peran; master produk dengan rak dan barcode; barang masuk dan penyesuaian stok; parameter biaya per toko; harga saran dan tier grosir; order satu per satu dan bulk CSV; antrean gudang dengan Rincian Barang; scan barcode saat packing dan cetak label; status gudang (3 status) dan status pesanan marketplace oleh CS; menu Penjualan; serah terima kurir dengan scan nomor pesanan; retur sederhana; laba per order dengan aturan baru; dashboard dasar; audit log |
| Fase 2 | Retur lengkap (biaya retur dan bukti); stock opname lengkap; biaya iklan nyata per toko (spend dengan tanggal iklan, Rekap Toko operator, realisasi retur vs patokan 9%); laporan lengkap dan ekspor; rekonsiliasi pencairan dana lewat unggah laporan penghasilan marketplace |
| Fase 3 | Bundle produk; notifikasi dalam aplikasi; target CS; penambahan gudang |

### 11.2 Asumsi yang dipakai

| Asumsi | Jika berbeda |
|--------|--------------|
| Rumus tier grosir: (HPP + 1.850 dibagi n) dibagi 0,445 dengan n = 1, 2, 5, 10, cocok pada 12 harga dari tiga contoh HPP | Pembagi dan pembulatan tiap tier bisa diubah di pengaturan |
| Pembulatan ke Rp100: terdekat untuk Tier 1 dan 2, ke atas untuk Tier 3 dan 4 | Bisa diubah ke rupiah penuh atau pembulatan ke atas |
| Parameter biaya awal sama untuk Shopee dan TikTok, tetapi disimpan per toko | Nilai dibedakan per platform di pengaturan |
| Order dengan margin di bawah ambang boleh disimpan dengan peringatan; laba negatif wajib alasan | Sudah dikonfirmasi: cukup peringatan dan alasan, tanpa persetujuan admin |
| Nomor resi opsional saat CS input; gudang bisa mengisi atau scan saat pengiriman | Resi wajib dari CS |
| Gudang melihat HPP, tetapi tidak melihat harga jual dan laba | Gudang melihat semuanya atau hanya nama dan rak |
| Retur sederhana masuk Fase 1 (CS menandai Retur, gudang konfirmasi barang kembali); retur lengkap di Fase 2 | Retur lengkap dimajukan ke Fase 1 |
| Biaya tetap dihitung sekali per pesanan (marketplace Rp1.250 dan packing Rp600) | Dihitung per item |
| Potongan iklan per order dibagi proporsional omzet toko pada tanggal iklan | Dibagi rata per order |
| HPP barang masuk = harga terakhir; hanya saran, admin yang Terapkan (sudah diputuskan) | Rata-rata tertimbang |
| Masa Sementara retur 20 hari (sudah diputuskan, parameter) | Diubah di Pengaturan |
| Biaya tetap marketplace Rp1.250 dikembalikan saat retur | Pengaturan bisa diubah per platform |
| Ambang margin order 33% (sebelum spend) dan 22% (sesudah), dihitung dari parameter | Ambang dikunci manual di Pengaturan |
| Operator Iklan melihat total HPP dan laba per toko yang ditugaskan, bukan HPP per produk dan bukan laporan per order | Operator hanya melihat omzet dan spend |

### 11.3 Pertanyaan terbuka

1. **Ongkir retur**: besaran yang ditanggung penjual belum diketahui. Kolom input sudah disiapkan; aturan hitung ditentukan setelah ada data nyata dari beberapa retur.
2. **Google Sheet "Rekap Iklan & Profit Bersih Marketplace"**: sudah diputuskan mengikuti logika aplikasi. Penyesuaian sheet dikerjakan di sesi terpisah. Rencana: pecah Biaya Proses & Packing jadi 1.250 × (pesanan − retur) dan 600 × pesanan; hapus Cadangan Risiko COD 8% dan Surplus/Defisit; tambah kolom kerugian retur; baca semua tarif dari satu area Pengaturan; ubah KPI dan tabel audit menjadi "Realisasi retur vs patokan 9%". Perlu: tautan sheet, izin salin atau ubah langsung, dan apakah kolom "Total HPP Produk" mengecualikan order retur.
3. **Masa Sementara 20 hari**: perlu dipastikan apakah sama untuk Shopee dan TikTok Shop.
4. **Packing pada order retur di laporan**: Rekap Toko menaruh packing di kolom packing, Laporan Retur menampilkan total termasuk packing. Perlu dipastikan keduanya cukup jelas bagi pengguna.

---

## Lampiran A. Pemetaan layar wireframe (1–49)

| No | Layar | Peran |
|----|-------|-------|
| 1 | Buat Order | CS |
| 2 | Antrean Gudang (tab status, Produk ringkas) | Gudang |
| 3 | Rincian Barang (pop up) | Gudang |
| 4 | Penjualan | CS |
| 5 | Serah Terima (scan nomor pesanan, bulk) | Gudang |
| 6 | Bulk Order | CS |
| 7 | Packing (breadcrumb) | Gudang |
| 8 | Dashboard | Admin |
| 9 | Iklan | Admin / Operator |
| 10 | Katalog Produk | Admin |
| 11 | Stok | Gudang |
| 12 | Retur Masuk | Gudang |
| 13 | Pengaturan | Admin |
| 14 | Dashboard | CS |
| 15 | Dashboard | Gudang |
| 16 | Preview Produk | Admin |
| 17 | Login | Semua |
| 18 | Pengguna dan Toko | Admin |
| 19 | Laporan Toko | CS |
| 20 | Laporan dan Audit | Admin |
| 21 | Scan Serah Terima (HP) | Gudang |
| 22 | Rincian Order (pop up) | CS |
| 23 | Order Peringatan | Admin |
| 24 | Ubah Produk | Admin |
| 25 | Packing (HP) | Gudang |
| 26 | Laporan Mingguan Iklan | Admin |
| 27 | Rekonsiliasi Pencairan (Fase 2) | Admin |
| 28 | Tandai Retur (pop up) | CS |
| 29 | Koreksi Order (halaman penuh, breadcrumb) | Admin |
| 30 | Laporan Retur | Admin |
| 31 | Pratinjau Cetak | Gudang |
| 32 | Ubah Status Massal CSV (per toko) | CS |
| 33 | Penyesuaian Stok dan Pindah Rak | Gudang |
| 34 | Dashboard | Operator Iklan |
| 35 | Edit Order | CS |
| 36 | Input / Impor CSV Spend | Operator Iklan |
| 37 | Barang Masuk | Gudang |
| 38 | Retur Lengkap (Fase 2) | Gudang |
| 39 | Pengaturan Ukuran Cetak | Admin |
| 40 | Buat Order dengan Scan (pop up) | CS |
| 41 | Rincian Order, spend tersinkron (pop up) | CS |
| 42 | Rincian Order (pop up) | Admin |
| 43 | Input Manual Spend dengan Tanggal Iklan | Operator Iklan |
| 44 | Rekap Toko | Operator Iklan |
| 45 | Kurir dan Alias Nama (Pengaturan) | Admin |
| 46 | Riwayat Serah Terima dan Pembatalan | Admin |
| 47 | Ganti Password | Semua peran |
| 48 | Kondisi Kosong (8 contoh) | Semua |
| 49 | Kondisi Error (8 contoh) | Semua |

**Catatan cakupan wireframe**
- Belum ada layar: Notifikasi, Bundle produk, dan multi-gudang (semuanya Fase 3).
- Layar daftar kurir dan alias, riwayat serah terima beserta pembatalan, ganti password, serta kondisi kosong dan error sudah ada (layar 45-49).
- Layar 6 (Bulk Order per toko) dan layar 7 dan 25 (Produk ringkas) sudah disamakan.
- Angka di wireframe adalah contoh buatan dan belum semuanya dihitung ulang; belum ada pemeriksaan tampilan visual.
