<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

/**
 * Manajemen API Bearer Token revocable dengan penyimpanan hash SHA-256 di database.
 */
class TokenManager
{
    public const TOKEN_PREFIX = 'oe_';
    public const DEFAULT_TTL_SECONDS = 86400; // 24 jam

    /**
     * Mengekstrak nilai Bearer token dari header Authorization.
     */
    public static function extractBearerToken(): ?string
    {
        $header = null;

        if (!empty($_SERVER['HTTP_AUTHORIZATION']) && is_string($_SERVER['HTTP_AUTHORIZATION'])) {
            $header = $_SERVER['HTTP_AUTHORIZATION'];
        } elseif (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION']) && is_string($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
            $header = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        } elseif (function_exists('getallheaders')) {
            $headers = getallheaders();
            if (is_array($headers)) {
                foreach ($headers as $key => $value) {
                    if (is_string($key) && strcasecmp($key, 'Authorization') === 0 && is_string($value)) {
                        $header = $value;
                        break;
                    }
                }
            }
        }

        if ($header === null) {
            return null;
        }

        $header = trim($header);
        if (stripos($header, 'Bearer ') !== 0) {
            return null;
        }

        $token = trim(substr($header, 7));
        return $token !== '' ? $token : null;
    }

    /**
     * Menerbitkan Bearer token baru dan menyimpan hash SHA-256 di tabel auth_tokens.
     *
     * @return array{token:string,token_type:string,token_name:string,expires_at:string,expires_in:int}
     */
    public static function issueToken(
        int $userId,
        string $tokenName = 'api-token',
        int $ttlSeconds = self::DEFAULT_TTL_SECONDS,
        ?PDO $db = null
    ): array {
        $pdo = $db ?? Database::getConnection();
        $ttl = max(60, min($ttlSeconds, 604800)); // 1 menit .. 7 hari
        $cleanName = trim(preg_replace('/\s+/', ' ', $tokenName) ?? '');
        if ($cleanName === '') {
            $cleanName = 'api-token';
        }
        $cleanName = function_exists('mb_substr')
            ? mb_substr($cleanName, 0, 80, 'UTF-8')
            : substr($cleanName, 0, 80);

        $plainToken = self::TOKEN_PREFIX . bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $plainToken);
        $expiresAt = date('Y-m-d H:i:s', time() + $ttl);

        $stmt = $pdo->prepare(
            'INSERT INTO auth_tokens (user_id, token_hash, token_name, expires_at)
             VALUES (:user_id, :token_hash, :token_name, :expires_at)'
        );
        $stmt->execute([
            'user_id' => $userId,
            'token_hash' => $tokenHash,
            'token_name' => $cleanName,
            'expires_at' => $expiresAt,
        ]);

        return [
            'token' => $plainToken,
            'token_type' => 'Bearer',
            'token_name' => $cleanName,
            'expires_at' => $expiresAt,
            'expires_in' => $ttl,
        ];
    }

    /**
     * Memvalidasi Bearer token dan mengembalikan data pengguna + metadata token.
     *
     * @return array{user:array{id:int,nama:string,email:string,role:string},token_id:int,token_name:string,expires_at:string}|null
     */
    public static function authenticate(?string $plainToken, ?PDO $db = null): ?array
    {
        if ($plainToken === null) {
            return null;
        }

        $expectedLength = strlen(self::TOKEN_PREFIX) + 64;
        if (!str_starts_with($plainToken, self::TOKEN_PREFIX) || strlen($plainToken) !== $expectedLength) {
            return null;
        }

        $pdo = $db ?? Database::getConnection();
        $tokenHash = hash('sha256', $plainToken);

        $stmt = $pdo->prepare(
            'SELECT t.id AS token_id, t.token_name, t.expires_at,
                    u.id, u.nama, u.email, u.role
             FROM auth_tokens t
             INNER JOIN users u ON u.id = t.user_id
             WHERE t.token_hash = :token_hash
               AND t.revoked_at IS NULL
               AND t.expires_at > NOW()
             LIMIT 1'
        );
        $stmt->execute(['token_hash' => $tokenHash]);
        $row = $stmt->fetch();

        if ($row === false) {
            return null;
        }

        $updateStmt = $pdo->prepare('UPDATE auth_tokens SET last_used_at = NOW() WHERE id = :id');
        $updateStmt->execute(['id' => (int) $row['token_id']]);

        return [
            'user' => [
                'id' => (int) $row['id'],
                'nama' => (string) $row['nama'],
                'email' => (string) $row['email'],
                'role' => (string) $row['role'],
            ],
            'token_id' => (int) $row['token_id'],
            'token_name' => (string) $row['token_name'],
            'expires_at' => (string) $row['expires_at'],
        ];
    }

    /**
     * Mencabut satu Bearer token berdasarkan nilai plain token.
     */
    public static function revokeToken(string $plainToken, ?PDO $db = null): bool
    {
        if ($plainToken === '' || !str_starts_with($plainToken, self::TOKEN_PREFIX)) {
            return false;
        }

        $pdo = $db ?? Database::getConnection();
        $tokenHash = hash('sha256', $plainToken);

        $stmt = $pdo->prepare(
            'UPDATE auth_tokens
             SET revoked_at = NOW()
             WHERE token_hash = :token_hash AND revoked_at IS NULL'
        );
        $stmt->execute(['token_hash' => $tokenHash]);

        return $stmt->rowCount() > 0;
    }

    /**
     * Mencabut seluruh Bearer token aktif milik seorang pengguna.
     */
    public static function revokeAllForUser(int $userId, ?PDO $db = null): int
    {
        $pdo = $db ?? Database::getConnection();
        $stmt = $pdo->prepare(
            'UPDATE auth_tokens
             SET revoked_at = NOW()
             WHERE user_id = :user_id AND revoked_at IS NULL'
        );
        $stmt->execute(['user_id' => $userId]);

        return $stmt->rowCount();
    }

    /**
     * Membersihkan token yang sudah kedaluwarsa atau dicabut lebih dari 7 hari lalu.
     */
    public static function purgeExpired(?PDO $db = null): int
    {
        $pdo = $db ?? Database::getConnection();
        $stmt = $pdo->prepare(
            'DELETE FROM auth_tokens
             WHERE (expires_at < DATE_SUB(NOW(), INTERVAL 7 DAY))
                OR (revoked_at IS NOT NULL AND revoked_at < DATE_SUB(NOW(), INTERVAL 7 DAY))'
        );
        $stmt->execute();

        return $stmt->rowCount();
    }
}
