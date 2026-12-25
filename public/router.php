<?php

declare(strict_types=1);

/**
 * Router script khusus PHP built-in server (php -S) agar perilaku URL rewrite
 * setara dengan public/.htaccess pada Apache/Laragon — termasuk rute privat
 * /files/proofs/{filename} yang berakhiran .png/.jpg.
 *
 * Penggunaan: php -S localhost:8000 -t public public/router.php
 */
$uriPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$uriPath = is_string($uriPath) ? $uriPath : '/';

// Blokir akses langsung ke /uploads/proofs/ di dev server agar konsisten dengan .htaccess
if (preg_match('#^/uploads/proofs(/|$)#i', $uriPath) === 1) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'message' => 'Akses langsung ke direktori upload diblokir.']);
    exit;
}

$publicFile = __DIR__ . $uriPath;
if ($uriPath !== '/' && is_file($publicFile) && !str_ends_with(strtolower($uriPath), '.php')) {
    return false;
}

// Pastikan SCRIPT_NAME konsisten agar Router::baseUrl() tidak salah memotong path ber-ekstensi (.png/.jpg)
$_SERVER['SCRIPT_NAME'] = '/index.php';
require __DIR__ . '/index.php';
