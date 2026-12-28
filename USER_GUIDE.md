# MaPOS User Guide (v1.1.4)

**MaPOS** is a retail Point of Sale (POS) and store management application with two modes:

- **Web App (MySQL):** Central office interface for managing products, staff, reports, store branding, QRIS, and viewing synced sales.
- **Windows Desktop App (SQLite):** Local cashier workstation that works offline using `%APPDATA%\mapos\database\database.sqlite` and syncs back to the Web server.

This guide uses the exact Indonesian menu, button, and field names shown inside the app so you can pinpoint every feature immediately.

---

## Quick Feature Map

| Feature | Role | Navigation Path (Sidebar) | Route |
|---|---|---|---|
| **Dashboard Manajemen** | Admin | `Utama > Dashboard` | `/admin/dashboard` |
| **Master Produk** | Admin | `Referensi > Master Produk` | `/admin/produk` |
| **Add / Edit Product** | Admin | `Master Produk > Tambah / Edit / Duplicate` | `/admin/produk/create` |
| **Kategori Produk** | Admin | `Referensi > Kategori Produk` | `/admin/golongan` |
| **Generator & Validasi Barcode** | Admin | `Referensi > Generator Barcode` | `/admin/barcode` |
| **Cetak Label Barcode Produk** | Admin | `Referensi > Cetak Label Barcode` | `/admin/barcode/print-label` |
| **Layar Kasir (POS)** | Admin, Kasir | `Operasional / Menu Kasir > Layar Kasir` | `/kasir/pos` |
| **Riwayat Transaksi Saya** | Kasir | `Menu Kasir > Riwayat Transaksi Saya` | `/kasir/riwayat` |
| **Retur Pelanggan** | Kasir | `Menu Kasir > Retur Pelanggan` | `/kasir/retur` |
| **Pembelian & Restock Barang** | Admin | `Operasional > Pembelian & Kulakan` | `/admin/pembelian` |
| **Input Faktur Pembelian** | Admin | `Pembelian & Kulakan > Input Faktur` | `/admin/pembelian/create` |
| **Pengeluaran & Kasbon** | Admin | `Operasional > Pengeluaran & Kasbon` | `/admin/pengeluaran` |
| **Pelanggan, Member & Piutang** | Admin | `Operasional > Pelanggan & Piutang` | `/admin/pelanggan` |
| **Retur Barang (Sales & Purchase)** | Admin | `Operasional > Retur Barang` | `/admin/retur` |
| **Master Jabatan** | Admin | `Kepegawaian > Master Jabatan` | `/admin/jabatan` |
| **Data Karyawan & Kasir** | Admin | `Kepegawaian > Data Karyawan` | `/admin/karyawan` |
| **Penggajian Karyawan** | Admin | `Kepegawaian > Penggajian Karyawan` | `/admin/penggajian` |
| **Penyesuaian Stok (Opname)** | Admin | `Manajemen Stok > Penyesuaian Stok` | `/admin/stok/penyesuaian` |
| **Buku Kartu Stok** | Admin | `Manajemen Stok > Buku Kartu Stok` | `/admin/stok/riwayat` |
| **Laporan Penjualan** | Admin | `Laporan > Laporan Penjualan` | `/admin/laporan/penjualan` |
| **Laporan Stok & Evaluasi Aset** | Admin | `Laporan > Laporan Stok & Aset` | `/admin/laporan/stok` |
| **Akun Pengguna & Kasir** | Admin | `Pengaturan > Akun Pengguna` | `/admin/pengguna` |
| **Profil Toko & Struk Kasir** | Admin | `Pengaturan > Profil Toko` | `/admin/profil-toko` |
| **Sinkronisasi & Cadangan Data** | Admin | `Pengaturan > Sinkronisasi & Cadangan Data` | `/admin/sinkronisasi` |
| **Pengaturan Akun (Self)** | Admin, Kasir | User Menu (bottom-left / top-right mobile) `> Pengaturan Akun` | `/settings/profile` |

---

## 1. Login, Roles & Personal Account Settings

### 1.1 Sign In & Default Landing Page
- Open the app and log in with your registered email and password.
- **Admin** accounts land on **Dashboard Manajemen** (`/admin/dashboard`).
- **Kasir** accounts land on **Layar Kasir** (`/kasir/pos`).

### 1.2 Personal Settings (`User Menu > Pengaturan Akun`)
- **Profil:** Update your display name. Email editing is locked so Web and Desktop accounts remain matched during sync.
- **Ubah Kata Sandi:** Enter your current password, then the new password (minimum 6 characters) and confirmation.
- **Tampilan:** Switch between **Terang** (Light), **Gelap** (Dark), and **Sistem** (follows OS theme).
- **Keluar:** Sign out from the bottom of the user menu.

---

## 2. Cashier & POS Features

### 2.1 Layar Kasir (`/kasir/pos`)
**Location:** `Operasional > Layar Kasir` (Admin) or `Menu Kasir > Layar Kasir` (Kasir).

#### Opening a Shift
1. If no shift is active, click **Buka Shift Kasir**.
2. Select **Nama Pegawai / Kasir Bertugas** and enter the starting cash in the drawer.
3. Confirm to unlock checkout.

#### Adding Products
- **USB Barcode Scanner:** Focus the barcode input and scan. Most USB scanners send `Enter` automatically and add the item straight into the cart.
- **Phone Camera Scanner:** Click the phone scanner guide button to open **Panduan Scanner Kamera HP** (connect the phone and PC to the same Wi-Fi network).
- **Manual Search:** Press **F2** to search products by barcode or name.

#### Keyboard Shortcuts
| Key | Action |
|---|---|
| `Enter` | Scan / add barcode |
| `F2` | Open manual product search |
| `F8` | Open **Pembayaran Transaksi** modal |
| `F9` | Clear current cart |
| `F10` | Open **Tutup Shift & Rekapitulasi** modal |

#### Payment Methods (`F8 > Pembayaran Transaksi`)
1. **Tunai (Cash):**
   - Use quick-cash buttons: **Uang Pas**, `Rp 10.000`, `Rp 20.000`, `Rp 50.000`, `Rp 100.000`, or `Rp 200.000`.
   - Or type directly into **Nominal Tunai Diterima (Rp)**.
   - MaPOS displays **Kembalian** or **Uang Kurang** live, plus **Maks. Kembalian Laci** (warns you if change exceeds available drawer cash).
2. **QRIS:**
   - When Manual QRIS is enabled under **Profil Toko**, **Dinamis** mode generates a QR code pre-filled with the exact grand total; **Statis** mode displays the store's original QRIS where the customer types the total manually.
   - Verify payment in your merchant app/notification before completing the sale.
3. **Transfer:** Record a bank transfer payment (optional transfer reference).
4. **Bon / Tempo:** Record a credit sale linked to a registered customer/member. The unpaid balance is tracked under **Pelanggan & Piutang**.

#### Printing the Receipt
- After checkout, **Detail & Cetak Struk** opens automatically.
- Choose **Thermal 58mm** or **Thermal 80mm** and print via the browser dialog, or send directly to a configured Windows USB ESC/POS printer.

#### Closing a Shift (`F10`)
1. Press **F10** to open **Tutup Shift & Rekapitulasi**.
2. Count the physical cash in the drawer and enter it.
3. Check **STATUS REKONSILIASI**:
   - **Uang Pas / Seimbang** (exact match)
   - **Surplus / Uang Fisik Lebih** (more cash than expected)
   - **Defisit / Uang Fisik Kurang** (less cash than expected)
4. Close the shift and print **Rekapitulasi Penutupan Shift** if needed.

### 2.2 Riwayat Transaksi Saya (`/kasir/riwayat`)
**Location:** `Menu Kasir > Riwayat Transaksi Saya`.
- Filter transactions by **Pilih Tanggal Transaksi** or click **Hari Ini** (`setToday`).
- Review `No. Transaksi`, `Waktu`, `Item`, `Total Belanja`, `Tunai / Bayar`, and `Kembalian`.
- Click the receipt/view action on any row to open **Cetak Ulang Struk Kasir**, pick **Ukuran Kertas** (`58mm`/`80mm`), and reprint.

### 2.3 Retur Pelanggan (`/kasir/retur`)
**Location:** `Menu Kasir > Retur Pelanggan`.
- Cashiers see only the customer sales return workflow.
- **Requirement:** The cashier must have an active shift, and the refund total cannot exceed **Batas Maksimal Refund Kasir** configured by Admin in **Profil Toko** (if set to `0`, cashier returns are disabled).
- Search by `No. TRX-...`, select the sale, enter **Jumlah Retur** (cannot exceed **Sisa Bisa Retur**), pick **Metode Pengembalian Dana**, type **Alasan Retur**, and submit.

---

## 3. Admin Guide: Utama & Referensi

### 3.1 Dashboard Manajemen (`/admin/dashboard`)
**Location:** `Utama > Dashboard`.
- Displays sales/operational KPIs and a low-stock alert table (`Produk`, `Golongan`, `Stok`, `Min Stok`, `Aksi`).
- Quick action buttons jump directly to **Tambah Produk**, **Master Produk**, **Input Faktur Pembelian**, **Penyesuaian Stok** (pre-selected for low-stock products), and **Buku Kartu Stok**.

### 3.2 Kategori Produk (`/admin/golongan`)
**Location:** `Referensi > Kategori Produk`.
- Search by **Kode Kategori** or **Nama Kategori**.
- Click the add button to open **Tambah Kategori Baru**, enter a **2-digit Kode Kategori** (e.g., `01`) and **Nama Kategori** (e.g., `Makanan & Minuman`), then save.
- Use the edit or delete button on each row (delete prompts for confirmation).

### 3.3 Master Produk (`/admin/produk` & `/admin/produk/create`)
**Location:** `Referensi > Master Produk`.
- **Filters & sorting:** Filter by **Filter Golongan**, search by **Cari Barcode / Nama Produk**, adjust **Tampilkan per Halaman**, and click the `Kode Produk` or `Nama` column headers to sort.
- **Columns:** `Kode Produk` (click to preview barcode modal), `Nama`, `Golongan`, `Satuan`, `Harga Beli`, `Harga Jual`, `Grosir 1`–`3`, `Diskon`, `Etalase`, `Gudang`, `Total Stok`, `Min Stok`, and `Aksi`.
- **Row Actions:**
  - Print barcode label (opens `/admin/barcode/print-label?product_id=...`).
  - Duplicate product (opens **Tambah Produk Baru** pre-filled with the product's data).
  - Edit product (`/admin/produk/{id}/edit`).
  - Delete product (with confirmation).
- **Add / Edit Form sections:**
  1. **1. Barcode & Identitas Produk:** Golongan, Satuan, Barcode, and Name.
  2. **2. Penetapan Harga & Grosir:** Buy price, sell price, discount, and up to 3 wholesale tiers (`Grosir 1`, `Grosir 2`, `Grosir 3`) with minimum quantity rules.
  3. **3. Inventaris & Pengingat Stok:** Display stock (**Etalase**), warehouse stock (**Gudang**), and minimum stock threshold. Display and Storage quantities cannot be negative (`min="0"`).

### 3.4 Generator & Validasi Barcode (`/admin/barcode`)
**Location:** `Referensi > Generator Barcode`.
- **Validate / preview existing code:** Type or scan into **Ketik / Scan Barcode**, or pick a product from **Atau Pilih dari Produk**.
- **Generate automatic internal code:** Under **Buat Barcode Otomatis**, select **Pilih Golongan** and generate a new store barcode.

### 3.5 Cetak Label Barcode Produk (`/admin/barcode/print-label`)
**Location:** `Referensi > Cetak Label Barcode`.
1. Under **1. Pilih Produk**, filter by **Golongan** or search **Cari Barcode / Nama**.
2. Click `+` on individual products or add all filtered items into the print queue.
3. Under **Format Label & Opsi**, select **Tata Letak Kolom**:
   - `3 Kolom` (A4 sticker sheet / Tom & Jerry)
   - `2 Kolom` (medium label `50x30mm`)
   - `1 Kolom` (thermal roll `40x30mm`)
4. Customize **Nama Toko di Label** (defaults to `Profil Toko > Nama Toko`), toggle price/store name visibility, then click the print button (`window.print()`).

---

## 4. Admin Guide: Operasional

### 4.1 Pembelian & Restock Barang (`/admin/pembelian` & `/admin/pembelian/create`)
**Location:** `Operasional > Pembelian & Kulakan`.
- **Invoice list (`/admin/pembelian`):** Filter by **Periode Bulan**, **Status Pembayaran** (`Lunas` / `Hutang (Tempo)`), or search **Cari Faktur / Supplier**.
- **Add supplier shortcut:** Click the supplier button to open **Tambah Supplier Baru** (`Nama Supplier / PT / Toko Agen`, `No. Telepon / WhatsApp`).
- **Invoice actions:** View invoice detail modal (`FAKTUR #...`), or record supplier debt payments (**Bayar Hutang Faktur #...**).
- **New Purchase Form (`/admin/pembelian/create`):** Enter **No. Faktur / Referensi**, **Tanggal Faktur**, pick a registered **Supplier / Agen** (or type a free-text supplier name), choose **Lunas** or **Hutang**, add purchased product lines with quantities/prices, and save. Incoming stock updates automatically.

### 4.2 Pengeluaran & Kasbon (`/admin/pengeluaran`)
**Location:** `Operasional > Pengeluaran & Kasbon`.
- Filter by **Periode Bulan**, **Kategori**, or search **Cari Keterangan / Karyawan**.
- Click the add button to open **Catat Pengeluaran Uang Kas**, select **Jenis Pengeluaran**:
  - `Biaya Operasional Toko (Listrik, Kresek, dll)`
  - `Kasbon / Pinjaman Karyawan`
  - `Penggajian / Upah Karyawan`
  - `Pengeluaran Lain-lain`
- Fill amount, description/purpose, and **Waktu Transaksi**, then save.

### 4.3 Pelanggan, Member & Piutang (`/admin/pelanggan`)
**Location:** `Operasional > Pelanggan & Piutang`.
- Search by member code, name, or phone number.
- Table shows `Kode Member`, `Nama Pelanggan & Kontak`, `Poin`, `Limit Bon`, and `Piutang Berjalan`.
- **Daftarkan Member Baru / Edit Data Member:** Enter **Kode Member**, **Nama Lengkap**, **No. HP / WhatsApp**, **Limit Kredit Bon / Tempo (Rp)**, and **Alamat**.
- **Pembayaran Piutang / Bon Pelanggan:** Click the payment button on a member row, pick **Pilih Nota Bon**, enter **Nominal Bayar (Rp)**, choose **Metode Pembayaran**, add an optional note (e.g., `Cicilan tahap 1 / Pelunasan`), and save.

### 4.4 Retur Barang (`/admin/retur`)
**Location:** `Operasional > Retur Barang`.
- Switch between two tabs:
  - **Retur Penjualan:** Search `No. TRX-...`, select the sale, set **Jumlah Retur** per item (within **Sisa Bisa Retur**), select **Metode Pengembalian Dana**, enter **Alasan Retur**, and submit. History table shows `No. Retur`, `Nota Asal`, `Waktu`, `Cara Pengembalian`, `Total Dikembalikan`, and `Alasan`.
  - **Retur Pembelian (ke Supplier):** Search `No. PB-...` or supplier name, select the purchase invoice, enter return quantities, and submit.

---

## 5. Admin Guide: Kepegawaian (HR & Payroll)

### 5.1 Master Jabatan (`/admin/jabatan`)
**Location:** `Kepegawaian > Master Jabatan`.
- Create, edit, or delete job roles with **Kode**, **Nama Jabatan** (e.g., `Kasir`, `Kepala Toko`, `Gudang`), **Gaji Pokok Standar (Rp)**, **Tunjangan Standar (Rp)**, and optional **Deskripsi Tugas**.

### 5.2 Data Karyawan & Kasir (`/admin/karyawan`)
**Location:** `Kepegawaian > Data Karyawan`.
- Manage employee profiles: **Kode Pegawai**, **Jabatan**, **Nama Lengkap**, **No. HP / WhatsApp**, **Gaji Pokok (Rp)**, **Tunjangan (Rp)**, and **Tanggal Masuk**.
- Optionally link an existing login account (**Tautkan Akun Login Ada**) or create a new login account right from the form (**Email Login**, **Peran**).

### 5.3 Penggajian Karyawan (`/admin/penggajian`)
**Location:** `Kepegawaian > Penggajian Karyawan`.
- Click the add button to open **Buat Slip Gaji**, select **Pilih Karyawan**, verify **Gaji Pokok**, **Tunjangan**, **Bonus / Lembur**, and **Potongan Lain**.
- Optional checkboxes: deduct open employee cash advances (**Potong Kasbon**) and mark immediately paid.
- Mark pending slips paid directly from the table, and click the printer icon to preview and print **Slip Gaji Karyawan**.

---

## 6. Admin Guide: Manajemen Stok

### 6.1 Penyesuaian Stok / Stock Opname (`/admin/stok/penyesuaian`)
**Location:** `Manajemen Stok > Penyesuaian Stok`.
1. Find the product using **Scan Barcode / Ketik Kode Produk** or **Atau Pilih dari Daftar**.
2. Enter the real physical counts for **Stok Etalase Fisik Aktual** and **Stok Gudang Fisik Aktual**.
3. Fill **3. Alasan Penyesuaian** (required note explaining the count difference) and save.

### 6.2 Buku Kartu Stok (`/admin/stok/riwayat`)
**Location:** `Manajemen Stok > Buku Kartu Stok`.
- Audit trail of every stock movement (sales, purchases, returns, adjustments).
- Filter by **Cari Produk / Barcode**, **Filter Produk**, **Jenis Mutasi**, **Dari Tanggal**, and **Sampai Tanggal**.

---

## 7. Admin Guide: Laporan

### 7.1 Laporan Penjualan (`/admin/laporan/penjualan`)
**Location:** `Laporan > Laporan Penjualan`.
- Quick period presets: **Hari Ini**, **Kemarin**, **Minggu Ini**, **Bulan Ini**, **Bulan Lalu**, plus custom **Dari Tanggal** / **Sampai Tanggal** and **Filter Kasir**.
- Shows KPI summary cards (**Total Omzet Penjualan**, **Total Transaksi**, **Total Barang Terjual**, **Rata-Rata per Transaksi**), **Jam Ramai Kasir** (hourly breakdown), and **Top 10 Produk Terlaris**.
- Click **Rincian** on any invoice row to open **Detail & Cetak Ulang Struk** (`58mm`/`80mm`).
- Click **Unduh Excel (.csv)** to export filtered sales data (spreadsheet formula characters are sanitized safely).

### 7.2 Laporan Stok & Evaluasi Aset (`/admin/laporan/stok`)
**Location:** `Laporan > Laporan Stok & Aset`.
- Filter by **Cari Produk / Barcode**, **Filter Golongan**, and **Status Stok**.
- Shows buy/sell prices, **Etalase**, **Gudang**, **Total Stok**, status badges, and total asset valuation.
- Click the export button to download CSV, or jump directly to **Penyesuaian Stok**.

---

## 8. Admin Guide: Pengaturan

### 8.1 Akun Pengguna & Kasir (`/admin/pengguna`)
**Location:** `Pengaturan > Akun Pengguna`.
- Create, edit, or delete Admin and Kasir login accounts (**Nama Tampilan**, **Email Login**, **Peran**, **Kata Sandi** minimal 6 karakter).
- Once created, **Email Login** is disabled/locked on edit so accounts stay aligned between Web and Desktop.

### 8.2 Profil Toko & Struk Kasir (`/admin/profil-toko`)
**Location:** `Pengaturan > Profil Toko`. A live **Pratinjau Struk Kasir** sits on the right side (`58mm` or `80mm`).

1. **Logo & Nama Aplikasi:**
   - **Upload Logo Baru (PNG, JPG, WebP, maks. 2 MB):** Choose an image and click **Simpan Profil Toko**. Click **Hapus Logo** to remove it.
   - **Nama Aplikasi (Sidebar, Login & Judul Tab):** Separate from the receipt store name. Enter a custom app name and save, or leave blank / click **Hapus Nama** to hide the text wordmark (the Desktop window title updates when the app is restarted).
   - Saving a logo or app name change refreshes the sidebar and tab title automatically.
2. **Informasi Utama Gerai & Alamat Fisik Toko:**
   - Set **Nama Toko / Minimarket** (required, printed on receipts and barcode labels), **Slogan / Deskripsi Baris Ke-2**, **Nomor Telepon / WhatsApp**, **Alamat Email**, and **Alamat Lengkap (Tercetak di Struk)**.
3. **Format Struk Nota Kasir:**
   - **Catatan Struk (Footer Nota):** Custom thank-you or return-policy footer printed at the bottom of receipts.
   - **Lebar Kertas Printer Struk:** Choose **58mm (Kecil)** or **80mm (Standar Kasir)**.
   - **Nama Share Printer Thermal USB:** Optional Windows shared printer name (e.g., `POS58` or `\\127.0.0.1\POS58`). Click **Tes Cetak ESC/POS** to verify raw printing. Leave blank to use browser Print Standard only.
   - **Batas Maksimal Refund Kasir (Rp):** Maximum refund a cashier can process per return while on shift (`0` disables cashier returns).
4. **QRIS Toko (Manual QRIS):**
   - Toggle **Aktifkan** to enable QRIS in **Layar Kasir**.
   - Select **Dinamis (Nominal Otomatis)** (auto-fills exact transaction total) or **Statis (Fallback)** (original QR, customer types amount manually).
   - Upload a poster image under **Scan dari Gambar Poster QRIS Toko (PNG/JPG)**; if auto-detect needs help, the **Potong Area Kotak QRIS** cropper lets you drag/resize a square around only the black-and-white QR code and click **Baca QRIS**.
   - Or paste the raw string directly into **String Payload QRIS Statis**.
   - Once validated (`Valid QRIS`), click **Test Generate QR (Rp100)** to test-scan with m-Banking / e-wallet before using it with customers.

---

## 9. Offline Mode, Sync & Backups (`/admin/sinkronisasi`)

**Location:** `Pengaturan > Sinkronisasi & Cadangan Data`.

### 9.1 How Offline & Auto-Sync Work
- The Windows Desktop app reads/writes its local SQLite database (`%APPDATA%\mapos\database\database.sqlite`), so cashiers keep working even if Wi-Fi or the Web server goes down.
- While running, the Desktop app runs `mapos:sync` automatically every **5 minutes**.
- **Sync direction & security rule:**
  - Transactions, shifts, purchases, returns, customers, stock movements, expenses, and payroll push from Desktop to Web.
  - `Profil Toko` (store name, app name, logo, QRIS, refund limit), user roles, and admin passwords pull **Web -> Desktop only**. Always make branding and QRIS changes on **Web**, then sync on Desktop.

### 9.2 Configuring the Server (`Atur Server`)
1. Click **Atur Server** to open **Pengaturan Server Sinkronisasi**.
2. Fill in:
   - **Alamat Server:** Central Web server URL (HTTPS is required for non-local/public domains; HTTP is allowed for `127.0.0.1`, `localhost`, and LAN IPs).
   - **Kode Cabang / Kasir** & **Nama Cabang:** Identifies this terminal.
   - **Kunci Akses Server Baru:** Exact `MAPOS_SYNC_API_TOKEN` value from the Web server's `.env` file (without surrounding quotes).
   - **Konfirmasi Kata Sandi Admin *:** Required to save or reset settings.
3. Click **Simpan Konfigurasi**, or click **Reset ke Pengaturan Awal** to clear custom overrides and fall back to `.env` defaults.

### 9.3 Running Sync Controls
- **Uji Koneksi:** Pings `/api/sync/ping` and updates status badge (`TERHUBUNG` / `TERPUTUS`).
- **Sinkronisasi Penuh:** Pushes local operational data to Web, then pulls updated catalog, users, and store profile from Web.
- **Kirim Penjualan ke Server:** Push pending local sales and operational data only.
- **Ambil Data Terbaru:** Pull updated master catalog and store profile from Web only.

### 9.4 Local SQLite Backups (`Cadangan Data Lokal`)
- Displays the active SQLite path, file size, and last modified timestamp.
- **Buat Cadangan Sekarang:** Saves a timestamped `.sqlite` snapshot inside `storage/app/backups`.
- **Unduh File Cadangan:** Creates a fresh snapshot and downloads it immediately.
- **Backup table:** Use **Unduh** to re-download any saved snapshot or the trash icon to delete old snapshots (Admin only).

---

## 10. Troubleshooting

| Symptom | Where to Check | Fix |
|---|---|---|
| `cURL error 7: Failed to connect` | `Sinkronisasi & Cadangan Data > Atur Server` | Ensure the Web server is running and matches **Alamat Server** (e.g., `http://127.0.0.1:8000`). Note `.env` default falls back to `:8080` if `MAPOS_SYNC_SERVER_URL` is unset. |
| `401 Unauthorized` on sync | `Atur Server > Kunci Akses Server Baru` | Paste the exact `MAPOS_SYNC_API_TOKEN` from the Web server's `.env` file (64 chars, no quotes). Do not enter `APP_KEY` or your login password there. |
| `Masukkan Token API saat mengubah URL Server.` | `Pengaturan Server Sinkronisasi` | Enter `MAPOS_SYNC_API_TOKEN` whenever changing the server hostname, then click **Simpan Konfigurasi** again. |
| Web `Profil Toko` change (`app_name`, logo, QRIS) doesn't appear on Desktop | `Profil Toko` (Web) + `Sinkronisasi Penuh` (Desktop) | Re-save **Profil Toko** on Web so its timestamp is newer than Desktop's local `store_profiles` row, then run **Sinkronisasi Penuh** on Desktop (restart Desktop for the window title). |
| Poster QRIS fails to decode | `Profil Toko > QRIS Toko` | Drag/resize the green box in **Potong Area Kotak QRIS** tightly around the black-and-white QR square (excluding logos/borders), or paste the payload string manually. |
| ESC/POS print fails | `Profil Toko > Format Struk Nota Kasir` | Turn on **Share this printer** in Windows printer properties and match the exact share name (e.g., `POS58` or `\\127.0.0.1\POS58`). |
| Web shows `500` after an interrupted Desktop build | `.env` in project root | Restore `.env.build.bak` back to `.env` (or verify `DB_CONNECTION=mysql` points to `mapos_direct`) and run `php artisan optimize:clear`. |
