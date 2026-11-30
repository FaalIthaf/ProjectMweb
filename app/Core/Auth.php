<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Manajemen autentikasi dan session aman (httponly cookie + session_regenerate_id).
 */
class Auth
{
    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');

        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_name('ORDERS_EXPRESS_SESSID');
        session_start();
    }

    /**
     * Menyimpan sesi pengguna setelah verifikasi password berhasil.
     *
     * @param array<string, mixed> $user
     */
    public static function login(array $user): void
    {
        self::startSession();
        session_regenerate_id(true);

        $_SESSION['user'] = [
            'id' => (int) $user['id'],
            'nama' => (string) $user['nama'],
            'email' => (string) $user['email'],
            'role' => (string) $user['role'],
        ];

        // Putar CSRF token baru setelah login
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }

    public static function logout(): void
    {
        self::startSession();
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                [
                    'expires' => time() - 42000,
                    'path' => $params['path'] ?: '/',
                    'domain' => $params['domain'] ?: '',
                    'secure' => (bool) $params['secure'],
                    'httponly' => (bool) $params['httponly'],
                    'samesite' => $params['samesite'] ?: 'Lax',
                ]
            );
        }

        session_destroy();
    }

    public static function check(): bool
    {
        self::startSession();
        return isset($_SESSION['user']['id'], $_SESSION['user']['role']);
    }

    /**
     * @return array{id:int,nama:string,email:string,role:string}|null
     */
    public static function user(): ?array
    {
        if (!self::check()) {
            return null;
        }

        return $_SESSION['user'];
    }

    public static function id(): ?int
    {
        $user = self::user();
        return $user !== null ? (int) $user['id'] : null;
    }

    public static function role(): ?string
    {
        $user = self::user();
        return $user !== null ? (string) $user['role'] : null;
    }

    public static function isAdmin(): bool
    {
        return self::role() === 'admin';
    }

    public static function isKurir(): bool
    {
        return self::role() === 'kurir';
    }

    public static function isSeller(): bool
    {
        return self::role() === 'seller';
    }

    public static function homePathForRole(?string $role): string
    {
        return match ($role) {
            'admin' => '/admin',
            'kurir' => '/kurir',
            'seller' => '/seller',
            default => '/',
        };
    }

    /**
     * Memastikan pengguna login dan memiliki peran yang diminta (RBAC).
     */
    public static function requireRole(string $role, bool $isApi = false): void
    {
        if (!self::check()) {
            if ($isApi) {
                Router::json(['ok' => false, 'message' => 'Autentikasi diperlukan. Silakan login terlebih dahulu.'], 401);
            }
            Router::setFlash('error', 'Silakan login terlebih dahulu untuk mengakses halaman tersebut.');
            Router::redirect('/login');
        }

        if (self::role() !== $role) {
            if ($isApi) {
                Router::json(['ok' => false, 'message' => 'Akses ditolak. Peran Anda tidak memiliki izin untuk aksi ini.'], 403);
            }
            http_response_code(403);
            Router::render('errors/403', [
                'pageTitle' => 'Akses Ditolak | Orders Express',
            ]);
            exit;
        }
    }
}
