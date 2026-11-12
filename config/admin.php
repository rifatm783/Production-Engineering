<?php

// Akun Admin/Supervisor awal yang dibuat oleh `php artisan db:seed`.
// Isi nilainya di file .env (jangan ditulis langsung di sini).
return [
    'username' => env('ADMIN_USERNAME', 'admin'),
    'name' => env('ADMIN_NAME', 'Administrator'),
    'email' => env('ADMIN_EMAIL'),
    'password' => env('ADMIN_PASSWORD'),
];
