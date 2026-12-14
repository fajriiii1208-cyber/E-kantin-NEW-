<?php
require __DIR__ . '/config.php';

$user = current_user();
$isStaff = $user && in_array($user['role'], ['admin', 'kantin'], true);

if ($user) {
    login_history_record($pdo, [
        'user_id' => (int) $user['id'],
        'email'   => (string) $user['email'],
        'nama'    => (string) $user['nama'],
        'role'    => (string) $user['role'],
        'scope'   => $isStaff ? 'staff' : 'siswa',
        'status'  => 'logout',
        'reason'  => 'manual_logout',
        'ip'      => client_ip(),
    ]);
}

unset($_SESSION['user_id']);
session_regenerate_id(true);
flash('info', 'Kamu sudah keluar. Sampai jumpa lagi!');
redirect($isStaff ? 'admin/login.php' : 'index.php');
