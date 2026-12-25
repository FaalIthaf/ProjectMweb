<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Pengelolaan penyimpanan berkas aman di luar webroot (storage/proofs)
 * dengan validasi ekstensi ketat, anti double-extension, MIME finfo,
 * verifikasi magic bytes, dan batas dimensi gambar.
 */
class FileStorage
{
    public const MAX_PROOF_BYTES = 2097152; // 2 MB
    public const MIN_IMAGE_DIMENSION = 10;
    public const MAX_IMAGE_DIMENSION = 6000;

    /** @var array<int, string> */
    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png'];

    /** @var array<string, string> */
    private const MIME_TO_EXT = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
    ];

    /** @var array<string, int> */
    private const MIME_TO_IMAGETYPE = [
        'image/jpeg' => IMAGETYPE_JPEG,
        'image/png' => IMAGETYPE_PNG,
    ];

    private const DANGEROUS_DOUBLE_EXT_PATTERN = '/\.(php[0-9]?|phtml|phar|exe|sh|bat|cmd|js|mjs|html?|svg|xml|htaccess)\./i';

    /**
     * Lokasi direktori penyimpanan privat bukti terima di luar public/.
     */
    public static function proofsDir(): string
    {
        return dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'proofs';
    }

    /**
     * Validasi murni terhadap berkas gambar bukti terima (digunakan oleh upload & pengujian).
     *
     * @return array{ok:bool,mime?:string,ext?:string,width?:int,height?:int,error?:string}
     */
    public static function validateProofFile(string $filePath, string $originalName, int $size): array
    {
        if ($size <= 0 || $size > self::MAX_PROOF_BYTES) {
            return ['ok' => false, 'error' => 'Ukuran foto bukti terima harus antara 1 byte hingga 2 MB.'];
        }

        if (
            $originalName === ''
            || str_contains($originalName, "\0")
            || str_contains($originalName, '/')
            || str_contains($originalName, '\\')
            || str_contains($originalName, '..')
        ) {
            return ['ok' => false, 'error' => 'Nama berkas unggahan mengandung karakter tidak valid.'];
        }

        if (preg_match(self::DANGEROUS_DOUBLE_EXT_PATTERN, $originalName) === 1) {
            return ['ok' => false, 'error' => 'Nama berkas terdeteksi memiliki ekstensi ganda berbahaya.'];
        }

        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (!in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            return ['ok' => false, 'error' => 'Ekstensi foto hanya boleh JPG, JPEG, atau PNG.'];
        }

        if (!is_file($filePath) || !is_readable($filePath)) {
            return ['ok' => false, 'error' => 'Berkas unggahan tidak dapat dibaca oleh server.'];
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($filePath);
        if (!array_key_exists($mime, self::MIME_TO_EXT)) {
            return ['ok' => false, 'error' => 'Tipe MIME file harus JPG atau PNG yang sah.'];
        }

        // Pastikan ekstensi file cocok dengan MIME aktual
        $extMatchesMime = ($mime === 'image/png' && $ext === 'png')
            || ($mime === 'image/jpeg' && in_array($ext, ['jpg', 'jpeg'], true));
        if (!$extMatchesMime) {
            return ['ok' => false, 'error' => 'Ekstensi berkas tidak sesuai dengan isi gambar yang sebenarnya.'];
        }

        // Verifikasi raw magic bytes header
        $handle = @fopen($filePath, 'rb');
        if ($handle === false) {
            return ['ok' => false, 'error' => 'Gagal memeriksa signature berkas unggahan.'];
        }
        $header = fread($handle, 8);
        fclose($handle);

        if (!is_string($header) || strlen($header) < 3) {
            return ['ok' => false, 'error' => 'Isi berkas gambar terlalu pendek atau rusak.'];
        }

        $validMagic = match ($mime) {
            'image/jpeg' => str_starts_with($header, "\xFF\xD8\xFF"),
            'image/png' => $header === "\x89PNG\r\n\x1a\n",
            default => false,
        };
        if (!$validMagic) {
            return ['ok' => false, 'error' => 'Signature (magic bytes) berkas tidak sesuai format JPG/PNG yang sah.'];
        }

        $imageInfo = @getimagesize($filePath);
        if ($imageInfo === false) {
            return ['ok' => false, 'error' => 'File yang diunggah bukan gambar yang valid.'];
        }

        $width = (int) ($imageInfo[0] ?? 0);
        $height = (int) ($imageInfo[1] ?? 0);
        $imageType = (int) ($imageInfo[2] ?? 0);

        if ($imageType !== self::MIME_TO_IMAGETYPE[$mime]) {
            return ['ok' => false, 'error' => 'Struktur internal gambar tidak sesuai dengan tipe MIME JPG/PNG.'];
        }

        if (
            $width < self::MIN_IMAGE_DIMENSION
            || $height < self::MIN_IMAGE_DIMENSION
            || $width > self::MAX_IMAGE_DIMENSION
            || $height > self::MAX_IMAGE_DIMENSION
        ) {
            return [
                'ok' => false,
                'error' => sprintf(
                    'Dimensi gambar harus antara %d px hingga %d px.',
                    self::MIN_IMAGE_DIMENSION,
                    self::MAX_IMAGE_DIMENSION
                ),
            ];
        }

        return [
            'ok' => true,
            'mime' => $mime,
            'ext' => self::MIME_TO_EXT[$mime],
            'width' => $width,
            'height' => $height,
        ];
    }

    /**
     * Memvalidasi dan menyimpan foto bukti terima dari $_FILES ke storage privat.
     *
     * @param array<string, mixed> $file
     * @return array{ok:bool,filename?:string,mime?:string,size?:int,error?:string}
     */
    public static function validateAndStoreProofImage(array $file, ?string $uploadDir = null): array
    {
        if (!isset($file['error']) || is_array($file['error'])) {
            return ['ok' => false, 'error' => 'Format unggahan foto bukti terima tidak valid.'];
        }

        switch ((int) $file['error']) {
            case UPLOAD_ERR_OK:
                break;
            case UPLOAD_ERR_NO_FILE:
                return ['ok' => false, 'error' => 'Foto bukti terima wajib diunggah untuk status Terkirim.'];
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                return ['ok' => false, 'error' => 'Ukuran foto bukti terima melebihi batas maksimal 2 MB.'];
            default:
                return ['ok' => false, 'error' => 'Gagal mengunggah foto bukti terima. Silakan coba lagi.'];
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            return ['ok' => false, 'error' => 'Berkas unggahan tidak valid.'];
        }

        $size = (int) ($file['size'] ?? 0);
        $originalName = (string) ($file['name'] ?? '');

        $validated = self::validateProofFile($tmpPath, $originalName, $size);
        if (!$validated['ok']) {
            return ['ok' => false, 'error' => $validated['error'] ?? 'Berkas gambar tidak valid.'];
        }

        $targetDir = $uploadDir ?? self::proofsDir();
        if (!is_dir($targetDir) && !mkdir($targetDir, 0750, true) && !is_dir($targetDir)) {
            return ['ok' => false, 'error' => 'Direktori penyimpanan bukti terima tidak dapat dibuat.'];
        }

        $safeExt = (string) $validated['ext'];
        $randomFilename = sprintf('proof-%s-%s.%s', date('Ymd'), bin2hex(random_bytes(16)), $safeExt);
        $destination = rtrim($targetDir, '/\\') . DIRECTORY_SEPARATOR . $randomFilename;

        if (!move_uploaded_file($tmpPath, $destination)) {
            return ['ok' => false, 'error' => 'Gagal menyimpan foto bukti terima ke server.'];
        }

        @chmod($destination, 0640);

        return [
            'ok' => true,
            'filename' => $randomFilename,
            'mime' => (string) $validated['mime'],
            'size' => $size,
        ];
    }

    /**
     * Memeriksa apakah nama file bukti terima memenuhi format aman (tanpa traversal).
     */
    public static function isValidProofFilename(string $filename): bool
    {
        return $filename !== ''
            && !str_contains($filename, '..')
            && !str_contains($filename, '/')
            && !str_contains($filename, '\\')
            && !str_contains($filename, "\0")
            && preg_match('/^[a-zA-Z0-9._-]+\.(jpg|jpeg|png)$/', $filename) === 1;
    }

    /**
     * Mengembalikan path absolut terverifikasi di dalam storage/proofs/ atau null jika tidak aman/tidak ada.
     */
    public static function resolveSafeProofPath(string $filename): ?string
    {
        if (!self::isValidProofFilename($filename)) {
            return null;
        }

        $realBase = realpath(self::proofsDir());
        if ($realBase === false || !is_dir($realBase)) {
            return null;
        }

        $realFile = realpath($realBase . DIRECTORY_SEPARATOR . $filename);
        if ($realFile === false || !is_file($realFile)) {
            return null;
        }

        $prefix = rtrim($realBase, '/\\') . DIRECTORY_SEPARATOR;
        if (!str_starts_with($realFile, $prefix)) {
            return null;
        }

        return $realFile;
    }
}
