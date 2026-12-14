<?php
require __DIR__ . '/config.php';

$pageTitle = 'Bantuan & CS';
$active = 'bantuan';
require __DIR__ . '/includes/header.php';
?>

<section class="section narrow">
    <div class="help-head">
        <span class="eyebrow">Pusat Bantuan</span>
        <h1>Pusat bantuan E-Kantin</h1>
        <p>Panduan untuk kendala teknis di aplikasi E-Kantin: pendaftaran, login, keranjang, pesanan, dan error halaman. Masalah di luar aplikasi (rasa makanan, porsi, refund tunai) ditangani langsung oleh kantin.</p>
    </div>

    <div class="help-grid">
        <div class="panel help-card">
            <span class="help-icon">🛠️</span>
            <h2>Bantuan langsung</h2>
            <p>Kanal bantuan otomatis sedang disiapkan. Sementara itu, gunakan panduan dan pertanyaan umum di halaman ini.</p>
            <a class="btn btn-ghost btn-block" href="#faq">Lihat pertanyaan umum</a>
        </div>

        <div class="panel help-card">
            <span class="help-icon">📝</span>
            <h2>Sebelum menghubungi CS</h2>
            <ul class="help-list">
                <li>Pastikan email dan password sudah benar.</li>
                <li>Akun pengelola kantin baru aktif setelah disetujui admin.</li>
                <li>Jika gagal masuk 5 kali, tunggu 60 detik lalu coba lagi.</li>
                <li>Cek folder spam jika email notifikasi belum diterima.</li>
            </ul>
            <a class="btn btn-ghost btn-block" href="<?= e(url('login.php')) ?>">Kembali ke halaman masuk</a>
        </div>
    </div>

    <div class="panel help-scope">
        <h2>Cakupan layanan CS</h2>
        <div class="help-scope-grid">
            <div>
                <h3>✅ Ditangani CS</h3>
                <ul class="help-list">
                    <li>Gagal daftar atau akun tidak bisa aktif.</li>
                    <li>Tidak bisa login, lupa password, atau akun terblokir.</li>
                    <li>Error halaman, tombol tidak berfungsi, data tidak tampil.</li>
                    <li>Pesanan tidak muncul di aplikasi atau status macet karena masalah sistem.</li>
                    <li>Pengajuan kantin baru belum diproses admin.</li>
                </ul>
            </div>
            <div>
                <h3>➖ Bukan wewenang CS</h3>
                <ul class="help-list">
                    <li>Rasa, porsi, kualitas, atau kebersihan makanan.</li>
                    <li>Refund tunai dan komplain transaksi di counter kantin.</li>
                    <li>Ketersediaan menu atau stok harian kantin.</li>
                    <li>Hal di luar penggunaan aplikasi E-Kantin.</li>
                </ul>
            </div>
        </div>
    </div>

    <div class="panel help-faq" id="faq">
        <h2>Pertanyaan yang sering muncul</h2>

        <details>
            <summary>Bagaimana cara mendaftar akun siswa?</summary>
            <p>Buka halaman <a href="<?= e(url('register.php')) ?>">Daftar sebagai siswa</a>, isi nama, email, dan password. Setelah berhasil, akun langsung aktif dan bisa dipakai untuk masuk.</p>
        </details>

        <details>
            <summary>Sudah punya akun, tapi tidak bisa masuk?</summary>
            <p>Periksa kembali email dan password. Kalau lupa password, buka
                <a href="<?= e(url('lupa-password.php')) ?>">Lupa Password</a>.
                Kalau lupa email akun, buka <a href="<?= e(url('lupa-akun.php')) ?>">Lupa Akun</a>.
                Jika terlalu banyak percobaan gagal, tunggu 60 detik sebelum mencoba lagi.</p>
        </details>

        <details>
            <summary>Saya pengelola kantin, kenapa belum bisa masuk?</summary>
            <p>Akun pengelola kantin harus disetujui admin terlebih dahulu. Pastikan kantin yang dipilih sudah dibuat oleh admin, lalu tunggu persetujuan. Kalau lebih dari 1×24 jam, hubungi CS.</p>
        </details>

        <details>
            <summary>Pesanan saya belum diproses. Harus bagaimana?</summary>
            <p>Buka halaman <a href="<?= e(url('pesanan.php')) ?>">Pesanan Saya</a> untuk melihat status terbaru. Kantin akan mengubah status menjadi diproses, siap diambil, lalu selesai. Hubungi kantin untuk urusan makanan. Hubungi CS hanya jika status tidak berubah karena aplikasi error atau pesanan tidak muncul.</p>
        </details>

        <details>
            <summary>Apakah bisa membatalkan pesanan?</summary>
            <p>Pesanan yang masih berstatus <strong>menunggu</strong> bisa dibatalkan dari halaman Pesanan Saya, dan stok otomatis dikembalikan. Pesanan yang sudah diproses tidak bisa dibatalkan sendiri; hubungi kantin atau CS.</p>
        </details>

        <details>
            <summary>Metode pembayaran apa saja yang tersedia?</summary>
            <p>Tunai dan QRIS. Pembayaran dilakukan langsung di counter kantin saat mengambil pesanan.</p>
        </details>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
