<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Manajemen autentikasi ganda: PHP Session aman (httponly cookie + regenerate_id)
 * dan API Bearer Token revocable via TokenManager.
 */
class Auth
{
    private static bool $bearerChecked = false;
    /** @var array{id:int,nama:string,email:string,role:string}|null */
    private static ?array $bearerUser = null;
    /** @var array{token_id:int,token_name:string,expires_at:string}|null */
    private static ?array $bearerMeta = null;
    private static ?string $activeAuthMethod = null;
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
        self::resetRequestCache();
    }

    /**
     * Mereset cache resolusi Bearer token per permintaan.
     */
    public static function resetRequestCache(): void
    {
        self::$bearerChecked = false;
        self::$bearerUser = null;
        self::$bearerMeta = null;
        self::$activeAuthMethod = null;
    }

    /**
     * @return array{id:int,nama:string,email:string,role:string}|null
     */
    private static function resolveBearerUser(): ?array
    {
        if (self::$bearerChecked) {
            return self::$bearerUser;
        }

        self::$bearerChecked = true;
        $token = TokenManager::extractBearerToken();
        if ($token === null) {
            self::$bearerUser = null;
            self::$bearerMeta = null;
            return null;
        }

        $auth = TokenManager::authenticate($token);
        if ($auth === null) {
            self::$bearerUser = null;
            self::$bearerMeta = null;
            return null;
        }

        self::$bearerUser = $auth['user'];
        self::$bearerMeta = [
            'token_id' => $auth['token_id'],
            'token_name' => $auth['token_name'],
            'expires_at' => $auth['expires_at'],
        ];

        return self::$bearerUser;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    /**
     * Mengembalikan pengguna terautentikasi dari Bearer token (jika header dikirim)
     * atau dari PHP Session. Token Bearer invalid tidak jatuh kembali ke session.
     *
     * @return array{id:int,nama:string,email:string,role:string}|null
     */
    public static function user(): ?array
    {
        if (TokenManager::extractBearerToken() !== null) {
            $bearerUser = self::resolveBearerUser();
            self::$activeAuthMethod = $bearerUser !== null ? 'bearer' : null;
            return $bearerUser;
        }

        self::startSession();
        if (isset($_SESSION['user']['id'], $_SESSION['user']['role'])) {
            self::$activeAuthMethod = 'session';
            return $_SESSION['user'];
        }

        self::$activeAuthMethod = null;
        return null;
    }

    /**
     * Mengembalikan metode autentikasi aktif: 'bearer', 'session', atau null.
     */
    public static function authMethod(): ?string
    {
        self::user();
        return self::$activeAuthMethod;
    }

    /**
     * Mengembalikan metadata token saat autentikasi menggunakan Bearer token.
     *
     * @return array{token_id:int,token_name:string,expires_at:string}|null
     */
    public static function bearerMeta(): ?array
    {
        self::user();
        return self::$activeAuthMethod === 'bearer' ? self::$bearerMeta : null;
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

    public static function hasRole(string $role): bool
    {
        return self::role() === $role;
    }

    /**
     * @param array<int, string> $roles
     */
    public static function hasAnyRole(array $roles): bool
    {
        $currentRole = self::role();
        return $currentRole !== null && in_array($currentRole, $roles, true);
    }

    /**
     * Memastikan pengguna sudah terautentikasi (Session atau Bearer token).
     */
    public static function requireAuth(bool $isApi = false): void
    {
        if (self::check()) {
            return;
        }

        if ($isApi) {
            Router::json(['ok' => false, 'message' => 'Autentikasi diperlukan. Silakan login atau sertakan Bearer token yang valid.'], 401);
        }

        Router::setFlash('error', 'Silakan login terlebih dahulu untuk mengakses halaman tersebut.');
        Router::redirect('/login');
    }

    /**
     * Memastikan pengguna login dan memiliki salah satu peran yang diizinkan (RBAC).
     *
     * @param array<int, string> $roles
     */
    public static function requireAnyRole(array $roles, bool $isApi = false): void
    {
        self::requireAuth($isApi);

        if (!self::hasAnyRole($roles)) {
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

    /**
     * Memastikan pengguna login dan memiliki peran yang diminta (RBAC).
     */
    public static function requireRole(string $role, bool $isApi = false): void
    {
        self::requireAnyRole([$role], $isApi);
    }
}
