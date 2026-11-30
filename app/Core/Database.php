<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Singleton koneksi PDO MySQL dengan prepared statement native.
 */
class Database
{
    private static ?PDO $instance = null;

    private function __construct()
    {
    }

    public static function getConnection(): PDO
    {
        if (self::$instance instanceof PDO) {
            return self::$instance;
        }

        $configPath = dirname(__DIR__, 2) . '/config/database.php';
        if (!is_file($configPath)) {
            throw new RuntimeException('File konfigurasi database tidak ditemukan.');
        }

        /** @var array{host:string,port:int,dbname:string,username:string,password:string,charset:string} $config */
        $config = require $configPath;

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $config['host'],
            (int) $config['port'],
            $config['dbname'],
            $config['charset'] ?? 'utf8mb4'
        );

        try {
            self::$instance = new PDO($dsn, $config['username'], $config['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            throw new RuntimeException('Gagal terhubung ke database MySQL. Pastikan layanan MySQL aktif dan database sudah diimpor.', 0, $e);
        }

        return self::$instance;
    }

    /**
     * Reset instance koneksi (berguna untuk pengujian).
     */
    public static function reset(): void
    {
        self::$instance = null;
    }
}
