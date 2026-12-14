# DOKUMENTASI TEKNIS REKAYASA PERANGKAT LUNAK
# Laporan Penerapan Operasi CRUD pada Sistem Aplikasi Web E-Kantin

**Analisis Arsitektur Basis Data Relasional, Alur Manipulasi Data (Create, Read, Update, Delete), Manajemen Transaksi Stok, dan Keamanan Aplikasi Berbasis PHP Native & MySQL**

---

| Parameter Sistem | Spesifikasi Teknis Proyek |
| :--- | :--- |
| **Nama Aplikasi** | E-Kantin (Sistem Pemesanan Makanan Kantin Kampus Online) DOOM PWL, Farhan & Fajeri |
| **Teknologi Backend** | PHP 8.0+ Native (*strict types*, ekspresi `match`, fungsi string modern) |
| **Basis Data & Driver** | MySQL / MariaDB (Engine `InnoDB`, Charset `utf8mb4_unicode_ci`) via ekstensi PDO |
| **Entitas Utama** | 6 Tabel Relasional (`kantin`, `kategori`, `users`, `menu`, `pesanan`, `pesanan_detail`) |
| **Peran Pengguna** | 3 Peran Terpisah: Siswa (`siswa`), Pengelola Kantin (`kantin`), dan Administrator (`admin`) |

---

## 1. Pendahuluan dan Arsitektur Sistem

Aplikasi **E-Kantin** merupakan sistem informasi berbasis web yang dirancang untuk mendigitalisasi proses pemesanan makanan dan minuman di lingkungan kantin kampus. Melalui platform ini, mahasiswa atau siswa dapat menelusuri katalog menu dari berbagai gerai kantin, mengelola keranjang belanja lintas kantin, melakukan pembayaran secara tunai maupun QRIS, serta memantau status penyajian makanan secara waktu nyata tanpa harus mengantre secara fisik.

Secara arsitektural, aplikasi dibangun menggunakan **PHP Native** tanpa ketergantungan pada kerangka kerja (*framework*) eksternal, sehingga seluruh siklus hidup permintaan HTTP dan interaksi basis data dikendalikan secara eksplisit melalui pustaka **PHP Data Objects (PDO)**. Pendekatan ini memberikan transparansi penuh terhadap eksekusi kueri SQL, pengelolaan transaksi atomik, serta penerapan validasi keamanan pada setiap titik akhir (*endpoint*).

### 1.1 Konfigurasi Koneksi dan Inisialisasi Basis Data Otomatis

Seluruh konfigurasi terpusat pada berkas `config.php` yang dipanggil di awal setiap halaman aplikasi. Berkas ini menetapkan zona waktu `Asia/Jakarta`, mengonfigurasi parameter kuki sesi yang aman (`httponly => true` dan `samesite => 'Lax'`), menyinkronkan zona waktu koneksi MySQL (`SET time_zone = '+07:00'`), serta mendeteksi `BASE_URL` secara dinamis agar aplikasi dapat berjalan baik pada direktori akar maupun subdirektori peladen web (misalnya `htdocs/E-KANTIN`).

Salah satu fitur keandalan pada lapisan koneksi adalah mekanisme *auto-provisioning* basis data. Apabila peladen MySQL mengembalikan kode galat 1049 (*Unknown database*) atau database sudah ada namun tabel belum diimpor, sistem secara otomatis memanggil fungsi `install_database()` untuk mengeksekusi skema dan data awal dari berkas `database.sql`.

```php
try {
    $pdo = db_connect();
    // Jika database sudah ada tetapi tabel belum dibuat, jalankan inisialisasi otomatis
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'kantin'")->fetch();
    if (!$tableCheck) {
        $pdo = install_database();
    }
} catch (PDOException $exception) {
    $driverCode = (int) ($exception->errorInfo[1] ?? 0);
    if ($driverCode === 1049 || str_contains($exception->getMessage(), 'Unknown database')) {
        try {
            $pdo = install_database();
        } catch (Throwable $installError) {
            db_error_page('Instalasi otomatis gagal: ' . $installError->getMessage());
        }
    } else {
        db_error_page($exception->getMessage());
    }
}
```

### 1.2 Pemisahan Struktur Modul Berdasarkan Peran Pengguna

Operasi CRUD pada E-Kantin didistribusikan ke dalam tiga ruang lingkup hak akses untuk mencegah manipulasi data lintas wewenang:

| Peran (Role) | Direktori / Berkas Utama | Wewenang Operasi CRUD |
| :--- | :--- | :--- |
| **Publik & Siswa** (`siswa`) | `index.php`<br>`register.php`<br>`login.php`<br>`keranjang.php`<br>`pesanan.php`<br>`akun.php` | Membaca katalog menu, mendaftarkan akun siswa baru, membuat transaksi pesanan (*checkout*), memperbarui profil/kata sandi, serta membatalkan pesanan berstatus menunggu. |
| **Pengelola Kantin** (`kantin`) | `kantin/index.php`<br>`kantin/menu.php`<br>`kantin/stok.php`<br>`kantin/pesanan.php`<br>`kantin/profil.php` | Mengelola CRUD daftar menu milik kantinnya, memperbarui stok harian, mengubah status pesanan (diproses, siap, selesai, batal), memvalidasi pelunasan, serta mengatur status buka/tutup kantin. |
| **Administrator** (`admin`) | `admin/index.php`<br>`admin/pengguna.php`<br>`admin/kantin.php`<br>`admin/kategori.php`<br>`admin/laporan.php` | Mengelola seluruh data pengguna beserta peran aksesnya, menambah/menghapus gerai kantin, mengelola kategori makanan, serta membaca dan mengekspor laporan transaksi global ke format CSV. |

---

## 2. Desain Skema Basis Data Relasional

Basis data `e_kantin` dirancang menggunakan enam tabel utama dengan mesin penyimpanan **InnoDB** untuk mendukung integritas referensial melalui kunci asing (*foreign key*) dan pemrosesan transaksi berbasis ACID (*Atomicity, Consistency, Isolation, Durability*).

| Nama Tabel | Kolom & Tipe Data Utama | Constraint & Relasi Kunci Asing |
| :--- | :--- | :--- |
| `kantin` | `id` (INT PK AUTO_INCREMENT)<br>`nama` (VARCHAR 100)<br>`deskripsi` (VARCHAR 255)<br>`lokasi` (VARCHAR 150)<br>`is_open` (TINYINT 1)<br>`created_at` (TIMESTAMP) | `PRIMARY KEY (id)`; menyimpan identitas fisik dan status operasional gerai kantin kampus. |
| `kategori` | `id` (INT PK AUTO_INCREMENT)<br>`nama` (VARCHAR 60)<br>`ikon` (VARCHAR 10) | `PRIMARY KEY (id)`; tabel referensi klasifikasi jenis hidangan dan minuman. |
| `users` | `id` (INT PK AUTO_INCREMENT)<br>`nama` (VARCHAR 100)<br>`email` (VARCHAR 150)<br>`password` (VARCHAR 255)<br>`role` (ENUM: admin, kantin, siswa)<br>`no_hp` (VARCHAR 20)<br>`kantin_id` (INT UNSIGNED)<br>`created_at` (TIMESTAMP) | `UNIQUE (email)`;<br>`CONSTRAINT fk_users_kantin FOREIGN KEY (kantin_id) REFERENCES kantin(id) ON DELETE SET NULL`. |
| `menu` | `id` (INT PK AUTO_INCREMENT)<br>`kantin_id` (INT UNSIGNED)<br>`kategori_id` (INT UNSIGNED)<br>`nama` (VARCHAR 100)<br>`deskripsi` (VARCHAR 255)<br>`harga` (INT UNSIGNED)<br>`stok` (INT)<br>`emoji` (VARCHAR 10)<br>`is_active` (TINYINT 1)<br>`created_at` (TIMESTAMP) | `CONSTRAINT fk_menu_kantin FOREIGN KEY (kantin_id) REFERENCES kantin(id) ON DELETE CASCADE`;<br>`CONSTRAINT fk_menu_kategori FOREIGN KEY (kategori_id) REFERENCES kategori(id) ON DELETE SET NULL`. |
| `pesanan` | `id` (INT PK AUTO_INCREMENT)<br>`kode` (VARCHAR 20)<br>`user_id` (INT UNSIGNED)<br>`kantin_id` (INT UNSIGNED)<br>`total` (INT UNSIGNED)<br>`metode` (ENUM: tunai, qris)<br>`status` (ENUM: menunggu, diproses, siap, selesai, dibatalkan)<br>`status_bayar` (ENUM: belum, lunas)<br>`catatan` (VARCHAR 255)<br>`created_at` (TIMESTAMP)<br>`updated_at` (TIMESTAMP) | `UNIQUE (kode)`;<br>`CONSTRAINT fk_pesanan_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE`;<br>`CONSTRAINT fk_pesanan_kantin FOREIGN KEY (kantin_id) REFERENCES kantin(id) ON DELETE CASCADE`. |
| `pesanan_detail` | `id` (INT PK AUTO_INCREMENT)<br>`pesanan_id` (INT UNSIGNED)<br>`menu_id` (INT UNSIGNED)<br>`nama_menu` (VARCHAR 100)<br>`harga` (INT UNSIGNED)<br>`qty` (INT)<br>`subtotal` (INT UNSIGNED) | `CONSTRAINT fk_detail_pesanan FOREIGN KEY (pesanan_id) REFERENCES pesanan(id) ON DELETE CASCADE`;<br>`CONSTRAINT fk_detail_menu FOREIGN KEY (menu_id) REFERENCES menu(id) ON DELETE SET NULL`. |

### 2.1 Pola Snapshot Data pada Tabel Transaksi

Perancangan relasi antara `menu` dan `pesanan_detail` menerapkan pola *historical data snapshot* yang sangat krusial dalam sistem transaksi e-commerce/pemesanan. Selain menyimpan referensi `menu_id` dengan aturan `ON DELETE SET NULL`, tabel `pesanan_detail` juga menyimpan salinan langsung nilai `nama_menu` dan `harga` pada saat transaksi *checkout* terjadi. 

Dengan demikian, apabila pengelola kantin mengubah harga menu di kemudian hari atau menghapus menu tersebut dari katalog, catatan riwayat belanja siswa dan laporan keuangan masa lalu tetap akurat, konsisten, dan tidak mengalami distorsi audit.

### 2.2 Matriks Pemetaan Operasi CRUD

| Operasi | Berkas Implementasi | Tabel Terdampak | Deskripsi Fungsional |
| :--- | :--- | :--- | :--- |
| **CREATE** | `register.php` | `users` | Pendaftaran mandiri akun siswa baru dengan enkripsi kata sandi *bcrypt*. |
| **CREATE** | `keranjang.php` | `pesanan`, `pesanan_detail` | Pembuatan transaksi pesanan (dipecah otomatis per kantin) beserta rincian item dalam satu blok transaksi database ACID. |
| **CREATE** | `kantin/menu.php`, `admin/*` | `menu`, `kantin`, `kategori`, `users` | Penambahan item hidangan baru oleh pengelola kantin serta penambahan entitas master oleh administrator. |
| **READ** | `index.php` | `menu`, `kantin`, `kategori`, `pesanan_detail` | Penampilan katalog menu aktif dengan pencarian multi-kata kunci, filter kategori/kantin, dan pengurutan popularitas. |
| **READ** | `login.php`, `akun.php`, `pesanan.php` | `users`, `pesanan`, `pesanan_detail` | Verifikasi kredensial masuk, pembacaan data profil pengguna, serta pemantauan daftar dan detail status pesanan. |
| **UPDATE** | `akun.php` | `users` | Pembaruan biodata profil (nama, email, nomor HP) dan penggantian kata sandi akun. |
| **UPDATE** | `keranjang.php`, `pesanan.php` | `menu`, `pesanan` | Pengurangan stok atomik saat *checkout* serta perubahan status pesanan menjadi dibatalkan beserta pengembalian kuantitas stok. |
| **UPDATE** | `kantin/pesanan.php`, `kantin/stok.php` | `pesanan`, `menu`, `kantin` | Pembaruan tahapan produksi pesanan, status pelunasan pembayaran, stok porsi harian, dan status buka/tutup kantin. |
| **DELETE** | `keranjang.php`, `logout.php` | Sesi HTTP (`$_SESSION`) | Penghapusan item tertentu dari keranjang belanja, pengosongan keranjang, dan penghapusan sesi masuk pengguna. |
| **DELETE** | `kantin/menu.php`, `admin/*` | `menu`, `users`, `kantin`, `kategori` | Penghapusan data master dengan proteksi integritas referensial (*cascade* maupun *set null*) dan opsi nonaktifasi (*soft delete*). |

---

## 3. Implementasi Operasi CREATE (Penciptaan Data)

Operasi Create dalam sistem E-Kantin tidak sekadar menyisipkan baris data baru ke dalam tabel, melainkan disertai rangkaian validasi bisnis, pengecekan duplikasi kunci unik, serta mekanisme atomik untuk menjaga konsistensi lintas tabel.

### 3.1 Registrasi Pengguna Mandiri (`register.php`)

Ketika calon pengguna berstatus siswa mengirimkan formulir pendaftaran melalui metode POST, sistem terlebih dahulu memverifikasi token CSRF (`csrf_verify()`) dan menormalisasi masukan menggunakan fungsi pembantu `post_str()`. Proses validasi dijalankan secara berlapis sebelum kueri INSERT dieksekusi:

1. **Validasi Format dan Panjang Karakter:** Nama lengkap wajib memiliki panjang minimal 3 karakter (`mb_strlen($nama) < 3`), format alamat email diverifikasi dengan `FILTER_VALIDATE_EMAIL`, kata sandi minimal 8 karakter dan harus identik dengan kolom konfirmasi, serta nomor telepon opsional divalidasi menggunakan ekspresi reguler `/^[0-9+\-\s]{8,20}$/`.
2. **Pengecekan Keunikan Email:** Karena kolom `email` pada tabel `users` memiliki batasan `UNIQUE`, sistem menjalankan kueri pemeriksaan awal (`SELECT COUNT(*) FROM users WHERE email = ?`) untuk memberikan pesan galat yang ramah pengguna apabila alamat email telah terdaftar sebelumnya.
3. **Penyimpanan Kredensial Aman & Auto-Login:** Kata sandi mentah tidak pernah disimpan ke basis data, melainkan di-hash menggunakan algoritma *bcrypt* bawaan PHP (`password_hash($password, PASSWORD_DEFAULT)`) dengan peran default `'siswa'`. Setelah baris tersimpan, sistem meregenerasi ID sesi (`session_regenerate_id(true)`) dan langsung mengautentikasi pengguna.

```php
if (!$errors) {
    $stmt = $pdo->prepare(
        "INSERT INTO users (nama, email, password, role, no_hp) VALUES (?, ?, ?, 'siswa', ?)"
    );
    $stmt->execute([
        $nama,
        $email,
        password_hash($password, PASSWORD_DEFAULT),
        $noHp !== '' ? $noHp : null
    ]);

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $pdo->lastInsertId();
    flash('success', 'Akun berhasil dibuat. Selamat datang, ' . $nama . '!');
    redirect('index.php');
}
```

### 3.2 Pembuatan Transaksi Pesanan dan Checkout Multi-Kantin (`keranjang.php`)

Proses paling kompleks dalam operasi Create terjadi pada fitur *checkout* di berkas `keranjang.php` (ketika `$action === 'checkout'`). Siswa diperbolehkan memasukkan berbagai menu dari beberapa gerai kantin berbeda ke dalam satu keranjang sesi. Saat checkout dijalankan, sistem melakukan langkah-langkah berikut:

1. **Validasi Pra-Transaksi:** Memastikan setiap item dalam keranjang masih berstatus dijual (`is_active === 1`), gerai kantin terkait sedang beroperasi (`is_open === 1`), dan kuantitas pesanan tidak melebihi sisa stok aktual (`qty <= stok`).
2. **Pemecahan Pesanan per Kantin:** Fungsi `group_cart_by_kantin($items)` mengelompokkan daftar belanja berdasarkan `kantin_id`. Setiap kelompok kantin menghasilkan satu catatan kepala pesanan terpisah pada tabel `pesanan` dengan kode transaksi unik (`kode_pesanan()`) yang diverifikasi keunikannya melalui loop kueri database.
3. **Eksekusi Transaksi ACID (`beginTransaction`):** Seluruh penyisipan ke tabel `pesanan` dan `pesanan_detail` serta pemotongan stok pada tabel `menu` dibungkus di dalam blok transaksi database. Apabila terjadi kegagalan pada salah satu item (misalnya kuantitas stok habis secara bersamaan oleh pembeli lain), blok `catch` akan memanggil `$pdo->rollBack()` sehingga seluruh perubahan dibatalkan secara utuh.

```php
$pdo->beginTransaction();
foreach ($groups as $group) {
    $kode = kode_pesanan();
    while (true) {
        $check = $pdo->prepare('SELECT COUNT(*) FROM pesanan WHERE kode = ?');
        $check->execute([$kode]);
        if ((int) $check->fetchColumn() === 0) {
            break;
        }
        $kode = kode_pesanan();
    }

    // 1. Insert header pesanan per kantin
    $stmt = $pdo->prepare(
        "INSERT INTO pesanan (kode, user_id, kantin_id, total, metode, status, status_bayar, catatan)
         VALUES (?, ?, ?, ?, ?, 'menunggu', 'belum', ?)"
    );
    $stmt->execute([
        $kode,
        $user['id'],
        $group['kantin_id'],
        $group['total'],
        $metode,
        $catatan !== '' ? $catatan : null,
    ]);
    $orderId = (int) $pdo->lastInsertId();

    // 2. Insert setiap rincian item ke pesanan_detail & kurangi stok
    $detailStmt = $pdo->prepare(
        'INSERT INTO pesanan_detail (pesanan_id, menu_id, nama_menu, harga, qty, subtotal)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stockStmt = $pdo->prepare('UPDATE menu SET stok = stok - ? WHERE id = ? AND stok >= ?');

    foreach ($group['items'] as $item) {
        $stockStmt->execute([$item['qty'], $item['id'], $item['qty']]);
        if ($stockStmt->rowCount() === 0) {
            throw new RuntimeException('Stok ' . $item['nama'] . ' baru saja habis. Silakan periksa keranjang.');
        }

        $detailStmt->execute([
            $orderId,
            $item['id'],
            $item['nama'],
            $item['harga'],
            $item['qty'],
            $item['subtotal'],
        ]);
    }
}
$pdo->commit();
```

### 3.3 Operasi Create pada Area Pengelola Kantin dan Administrator

Selain alur sisi siswa, operasi penciptaan data juga diterapkan pada modul pengelolaan untuk mengisi data referensi sistem:
- **Pengelola Kantin (`kantin/menu.php`):** Menambahkan daftar hidangan baru ke tabel `menu` (mencakup nama, deskripsi, kategori, harga, stok awal, ikon emoji, dan status aktif).
- **Administrator (`admin/kantin.php`):** Membuat entitas gerai baru pada tabel `kantin` sekaligus mendaftarkan akun penanggung jawabnya pada tabel `users` secara atomik.
- **Administrator (`admin/kategori.php`):** Menambah klasifikasi baru pada tabel `kategori` lengkap dengan ikon visual emoji.

---

## 4. Implementasi Operasi READ (Pembacaan dan Kueri Data)

Operasi Read mendominasi interaksi antarmuka E-Kantin untuk menyajikan katalog produk, memvalidasi sesi masuk, serta menampilkan riwayat transaksi secara efisien tanpa membebani peladen basis data.

### 4.1 Katalog Menu Dinamis, Filter, dan Pengurutan Popularitas (`index.php`)

Halaman utama `index.php` berfungsi sebagai etalase publik maupun area pemesanan siswa. Implementasi pembacaan data pada berkas ini menggabungkan penggabungan tabel (*SQL JOIN*), penyusunan klausa `WHERE` dinamis, serta pengurutan berbasis agregasi penjualan:

- **Penghitungan Jumlah Menu per Kategori:** Daftar kategori diambil menggunakan *correlated subquery* untuk menampilkan jumlah menu aktif pada masing-masing kategori secara langsung:
  ```sql
  SELECT k.*, (SELECT COUNT(*) FROM menu m WHERE m.kategori_id = k.id AND m.is_active = 1) AS jumlah
  FROM kategori k ORDER BY k.nama
  ```
- **Pencarian dan Penyaringan Multi-Parameter:** Parameter kueri URL `q` (kata kunci pencarian), `kategori`, dan `kantin` dirakit ke dalam larik kondisi `$where` (dengan syarat dasar `m.is_active = 1`) beserta larik nilai `$params`. Pencarian kata kunci mencocokkan pola `LIKE ?` pada kolom nama menu, deskripsi menu, dan nama kantin secara bersamaan.
- **Pengurutan Berbasis Ekspresi `match` PHP 8:** Parameter `sort` dipetakan secara aman menggunakan ekspresi `match` (`termurah`, `termahal`, `nama`, dan default `populer`). Pada mode `populer`, kueri menghitung akumulasi kuantitas terjual dari tabel `pesanan_detail` yang berstatus selain `'dibatalkan'`.

```php
$orderBy = match ($sort) {
    'termurah' => 'm.harga ASC, m.nama ASC',
    'termahal' => 'm.harga DESC, m.nama ASC',
    'nama'     => 'm.nama ASC',
    default    => '(SELECT COALESCE(SUM(d.qty), 0) FROM pesanan_detail d 
                   JOIN pesanan p ON p.id = d.pesanan_id 
                   WHERE d.menu_id = m.id AND p.status <> \'dibatalkan\') DESC, m.nama ASC',
};

$sql = 'SELECT m.*, k.nama AS nama_kantin, k.lokasi, k.is_open, kat.nama AS nama_kategori, kat.ikon AS ikon_kategori
        FROM menu m
        JOIN kantin k ON k.id = m.kantin_id
        LEFT JOIN kategori kat ON kat.id = m.kategori_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY ' . $orderBy;
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$menus = $stmt->fetchAll();
```

### 4.2 Autentikasi Kredensial dan Pembacaan Profil (`login.php` & `akun.php`)

Pada `login.php`, operasi Read dilakukan untuk mengambil satu baris rekaman pengguna berdasarkan alamat email yang dinormalisasi ke huruf kecil (`SELECT * FROM users WHERE email = ? LIMIT 1`). Pencocokan kata sandi dilakukan di lapisan aplikasi menggunakan fungsi `password_verify($password, $account['password'])` yang tahan terhadap serangan *timing attack*. 

Setelah berhasil masuk, halaman `akun.php` memanfaatkan fungsi `require_login()` untuk memuat atribut profil pengguna aktif (termasuk relasi `nama_kantin` apabila pengguna berperan sebagai pengelola kantin).

### 4.3 Pelacakan Status Pesanan dan Optimasi N+1 Query (`pesanan.php`)

Berkas `pesanan.php` menangani dua mode tampilan pembacaan data: tampilan daftar seluruh pesanan siswa dan tampilan detail satu pesanan spesifik (`?id=...`). Pada tampilan daftar pesanan, pengembang menerapkan teknik optimasi kueri untuk menghindari masalah klasik **N+1 Query Problem**:

- **Agregasi Penghitung Tab Status:** Satu kueri pengelompokan yang menggunakan *prepared statement* dijalankan untuk mengisi angka lencana pada seluruh tab filter:
  ```php
  $countStmt = $pdo->prepare('SELECT status, COUNT(*) AS jumlah FROM pesanan WHERE user_id = ? GROUP BY status');
  $countStmt->execute([$user['id']]);
  ```
- **Batch Fetching Rincian Item (`WHERE IN`):** Alih-alih menjalankan kueri ke tabel `pesanan_detail` berulang kali di dalam perulangan `foreach ($orders as $order)`, sistem mengumpulkan seluruh ID pesanan ke dalam larik `$orderIds`, mengeksekusi satu kueri tunggal menggunakan klausa `IN (...)`, lalu memetakannya ke dalam larik asosiatif `$itemsByOrder` di memori PHP:

```php
$itemsByOrder = [];
if ($orders) {
    $orderIds = array_map(static fn ($o) => (int) $o['id'], $orders);
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $itemStmt = $pdo->prepare("SELECT * FROM pesanan_detail WHERE pesanan_id IN ($placeholders) ORDER BY id");
    $itemStmt->execute($orderIds);
    foreach ($itemStmt->fetchAll() as $item) {
        $itemsByOrder[(int) $item['pesanan_id']][] = $item;
    }
}
```

- **Otorisasi Kepemilikan pada Tampilan Detail:** Saat parameter `$_GET['id']` diberikan, fungsi `fetch_order($pdo, $orderId)` dan `fetch_order_items($pdo, $orderId)` dipanggil setelah memverifikasi bahwa `(int) $order['user_id'] === (int) $user['id']`, sehingga siswa tidak dapat mengintip rincian pesanan milik pengguna lain dengan memanipulasi ID pada URL (*Broken Object Level Authorization prevention*).

---

## 5. Implementasi Operasi UPDATE (Pembaruan dan Mutasi Data)

Operasi Update bertanggung jawab menjaga akurasi perubahan status entitas sepanjang siklus operasional kantin, mulai dari pembaruan profil pengguna, penyesuaian stok barang secara atomik, hingga transisi siklus hidup pesanan.

### 5.1 Pembaruan Profil Pengguna dan Rotasi Kata Sandi (`akun.php`)

Halaman pengaturan akun `akun.php` memisahkan dua jenis pembaruan melalui input tersembunyi `name="action"` pada masing-masing formulir:

1. **Pembaruan Biodata (`action === 'profil'`):** Memvalidasi perubahan nama, email, dan nomor telepon. Pemeriksaan keunikan email menggunakan klausa pengecualian identitas pengguna saat ini (`SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?`) agar pengguna dapat menyimpan perubahan nama atau nomor telepon tanpa terblokir oleh alamat email miliknya sendiri. Pembaruan dieksekusi melalui kueri:
   ```sql
   UPDATE users SET nama = ?, email = ?, no_hp = ? WHERE id = ?
   ```
2. **Penggantian Kata Sandi (`action === 'password'`):** Mewajibkan verifikasi kata sandi lama terlebih dahulu melalui `password_verify($current, $user['password'])` sebelum memperbarui kolom `password` dengan hasil hash baru:
   ```sql
   UPDATE users SET password = ? WHERE id = ?
   ```

### 5.2 Kontrol Konkurensi Optimistis pada Pembaruan Stok (`keranjang.php`)

Dalam lingkungan kantin kampus yang ramai, dua siswa dapat menekan tombol *checkout* untuk porsi makanan terakhir pada milidetik yang sama. Untuk mencegah terjadinya stok negatif (*overselling*), berkas `keranjang.php` menerapkan mekanisme *Optimistic Concurrency Control* langsung pada tingkat pernyataan SQL UPDATE:

```php
$stockStmt = $pdo->prepare('UPDATE menu SET stok = stok - ? WHERE id = ? AND stok >= ?');

// Di dalam iterasi item checkout:
$stockStmt->execute([$item['qty'], $item['id'], $item['qty']]);
if ($stockStmt->rowCount() === 0) {
    throw new RuntimeException('Stok ' . $item['nama'] . ' baru saja habis. Silakan periksa keranjang.');
}
```

Klausa kondisi `AND stok >= ?` memastikan mesin basis data InnoDB hanya mengurangi kolom `stok` apabila sisa stok aktual masih mencukupi. Apabila transaksi lain telah lebih dahulu mengurangi stok hingga di bawah `$item['qty']`, perintah UPDATE tidak akan mengubah baris mana pun (`$stockStmt->rowCount() === 0`), sehingga sistem langsung melempar pengecualian dan membatalkan seluruh transaksi checkout (*rollback*).

### 5.3 Pembatalan Pesanan dan Restorasi Stok (`pesanan.php`)

Siswa diberikan hak untuk membatalkan pesanan melalui aksi POST dengan `action === 'cancel'` di berkas `pesanan.php`. Sistem membatasi operasi ini secara ketat dengan memeriksa dua syarat: pesanan memang milik siswa yang sedang masuk, dan status pesanan masih berada pada tahap awal (`$order['status'] === 'menunggu'`). 

Jika valid, fungsi `cancel_order($pdo, $order)` mengubah kolom status pada tabel pesanan menjadi `'dibatalkan'` sekaligus menambahkan kembali kuantitas item ke kolom `stok` pada tabel `menu` secara atomik:

```php
function cancel_order(PDO $pdo, array $order): void
{
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            "UPDATE pesanan SET status = 'dibatalkan' WHERE id = ? AND status IN ('menunggu', 'diproses', 'siap')"
        );
        $stmt->execute([(int) $order['id']]);
        if ($stmt->rowCount() === 0) {
            throw new RuntimeException('Pesanan tidak bisa dibatalkan karena statusnya sudah berubah.');
        }

        $restore = $pdo->prepare('UPDATE menu SET stok = stok + ? WHERE id = ?');
        foreach (fetch_order_items($pdo, (int) $order['id']) as $item) {
            if ($item['menu_id'] !== null) {
                $restore->execute([(int) $item['qty'], (int) $item['menu_id']]);
            }
        }

        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}
```

### 5.4 Transisi Siklus Hidup Pesanan dan Operasional Kantin

Pada sisi pengelola kantin (`kantin/pesanan.php`, `kantin/stok.php`, dan `kantin/profil.php`), operasi Update menggerakkan alur produksi makanan secara teratur:
- **Perubahan Status Bertahap:** Transisi status hanya diizinkan sesuai aturan mesin status (*finite-state machine*): `menunggu` → `diproses` → `siap` → `selesai` (atau `dibatalkan`).
- **Pelunasan Pembayaran:** Mengubah penanda `status_bayar` dari `'belum'` menjadi `'lunas'` saat hidangan diserahkan ke siswa.
- **Manajemen Ketersediaan:** Tombol *toggle* cepat untuk mengubah stok fisik porsi harian dan status aktifasi produk (`menu.is_active`).
- **Status Buka Gerai:** Sakelar operasional kantin (`kantin.is_open`) yang secara otomatis menyembunyikan kemampuan pemesanan hidangan kantin tersebut ketika gerai sedang tutup.

---

## 6. Implementasi Operasi DELETE (Penghapusan Data)

Operasi Delete pada aplikasi E-Kantin dirancang secara hati-hati dengan membedakan antara penghapusan data sementara pada memori sesi, penghapusan permanen (*hard delete*), dan penonaktifan logis (*soft delete*) guna melindungi jejak audit transaksi.

### 6.1 Penghapusan Item Keranjang Sesi dan Terminasi Sesi Masuk

Sebelum pesanan dikonfirmasi ke dalam basis data, seluruh item belanja disimpan sementara pada struktur sesi server. Pada berkas `keranjang.php`, terdapat tiga mekanisme penghapusan sesi:

1. **Penghapusan Item Tunggal (`action === 'remove'`):** Memanggil `cart_set((int) ($_POST['menu_id'] ?? 0), 0)` untuk menghapus entri menu tertentu dari keranjang belanja siswa.
2. **Pengosongan Seluruh Keranjang (`action === 'clear'`):** Memanggil `cart_clear()` dengan konfirmasi formulir modal untuk menghapus seluruh daftar belanja sekaligus.
3. **Pembersihan Otomatis Item Kedaluwarsa:** Saat siswa menekan tombol pengurangan kuantitas (`action === 'update'` dengan `delta = -1`) hingga nilai mencapai nol, atau ketika menu terkait telah dihapus oleh pengelola kantin dari basis data, item tersebut otomatis dikeluarkan dari keranjang sesi oleh fungsi sanitasi `cart_items()`.

Sementara itu, proses keluar sistem pada `logout.php` menghapus identitas terautentikasi melalui `unset($_SESSION['user_id'])` diikuti pemanggilan `session_regenerate_id(true)` untuk mencegah serangan pembajakan sesi (*session fixation*).

### 6.2 Komparasi Hard Delete, Soft Delete, dan Cascading Integrity

Pada tingkat basis data relasional (`database.sql`) serta modul administrasi (`kantin/menu.php`, `admin/pengguna.php`, `admin/kantin.php`, dan `admin/kategori.php`), penghapusan rekaman diatur oleh kebijakan kunci asing yang terstruktur:

| Strategi Penghapusan | Implementasi pada Skema / Kode | Dampak terhadap Integritas Data |
| :--- | :--- | :--- |
| **Soft Delete**<br>*(Penonaktifan Logis)* | Kolom `menu.is_active = 0`<br>(diatur melalui `kantin/stok.php` & `kantin/menu.php`) | Menyembunyikan menu dari katalog publik (`WHERE m.is_active = 1`) tanpa menghapus rekaman fisik, sehingga menu dapat diaktifkan kembali sewaktu-waktu tanpa kehilangan riwayat penjualan. |
| **Hard Delete + SET NULL**<br>*(Pelestarian Riwayat)* | `fk_detail_menu (ON DELETE SET NULL)`,<br>`fk_menu_kategori (ON DELETE SET NULL)`,<br>`fk_users_kantin (ON DELETE SET NULL)` | Saat menu dihapus permanen dari tabel `menu`, kolom `menu_id` pada `pesanan_detail` berubah menjadi `NULL`. Namun kolom *snapshot* `nama_menu` dan `harga` tetap utuh untuk pembukuan laporan keuangan. |
| **Hard Delete + CASCADE**<br>*(Pembersihan Turunan)* | `fk_menu_kantin`,<br>`fk_pesanan_user`,<br>`fk_pesanan_kantin`,<br>`fk_detail_pesanan`<br>*(ON DELETE CASCADE)* | Menghapus data induk (misalnya penghapusan akun pesanan atau pembatalan relasi detail) otomatis membersihkan seluruh rincian item turunan agar tidak meninggalkan data yatim (*orphan records*). |

> [!TIP]
> **Catatan Desain Basis Data:** Kombinasi `ON DELETE SET NULL` pada `pesanan_detail.menu_id` dengan penyimpanan kolom *snapshot* (`nama_menu` dan `harga`) merupakan praktik terbaik (*industry best practice*) dalam rekayasa sistem transaksi. Desain ini menjamin operasi DELETE pada katalog produk tidak pernah merusak akurasi pembukuan historis.

---

## 7. Analisis Keamanan Lapisan CRUD dan Kesimpulan

Setiap operasi manipulasi data dalam proyek E-Kantin dilindungi oleh mekanisme pertahanan berlapis (*defense-in-depth*) untuk memitigasi kerentanan umum aplikasi web:

| Vektor Ancaman | Mekanisme Mitigasi di Kode | Penerapan pada Operasi CRUD |
| :--- | :--- | :--- |
| **SQL Injection** | *Prepared Statements* dengan *parameter binding* (`$pdo->prepare()` & `execute([...])`) | Diterapkan secara konsisten pada seluruh kueri pencarian (`LIKE`), filter dinamis, `INSERT`, `UPDATE`, hingga klausa `WHERE IN`. Tidak ada interpolasi string langsung dalam query. |
| **Cross-Site Request Forgery (CSRF)** | Token kriptografis sesi via `csrf_field()` dan verifikasi `csrf_verify()` | Wajib divalidasi di baris pertama setiap pengendali `$_SERVER['REQUEST_METHOD'] === 'POST'` (registrasi, login, checkout, update akun, pembatalan pesanan). |
| **Cross-Site Scripting (Stored XSS)** | Fungsi sanitasi keluaran HTML `e(...)` menggunakan `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')` | Melindungi tampilan dari muatan skrip berbahaya yang disisipkan melalui input nama pengguna, deskripsi menu, maupun catatan pesanan. |
| **Broken Access Control** | Fungsi penjaga peran `require_login()`, `require_role()`, dan validasi ID pemilik rekaman | Mencegah pengguna non-siswa melakukan checkout serta mencegah siswa mengakses atau membatalkan pesanan milik akun lain via manipulasi parameter URL. |
| **Race Condition Stok** | Transaksi database ACID (`beginTransaction`) dan kondisional atomik `WHERE stok >= ?` | Menjamin konsistensi antara kuantitas pesanan yang dicatat dan sisa stok fisik menu saat terjadi transaksi serentak di waktu yang sama. |

### 7.1 Kesimpulan

Berdasarkan hasil analisis menyeluruh terhadap arsitektur basis data dan implementasi kode sumber, penerapan operasi CRUD (*Create, Read, Update, Delete*) pada proyek **E-Kantin** telah dirancang secara matang, terstruktur, dan berorientasi pada keandalan transaksi. Pemisahan tanggung jawab berdasarkan peran pengguna (siswa, pengelola kantin, dan admin) berjalan selaras dengan relasi enam tabel basis data InnoDB.

Keunggulan teknis utama pada implementasi CRUD proyek ini terletak pada:
1. Penerapan transaksi ACID saat pemecahan pesanan lintas kantin,
2. Kontrol konkurensi optimistis dalam pemotongan kuantitas stok fisik,
3. Optimasi kueri `WHERE IN` untuk menghindari masalah *N+1 query problem*, serta
4. Penggunaan pola *historical data snapshot* yang menjaga keutuhan riwayat transaksi finansial meskipun data master produk mengalami perubahan harga atau penghapusan permanen.
