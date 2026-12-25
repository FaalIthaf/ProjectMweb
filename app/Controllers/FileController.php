<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\AccessControl;
use App\Core\Auth;
use App\Core\FileStorage;
use App\Core\Router;
use App\Models\DeliveryProof;
use Throwable;

/**
 * Menyajikan berkas privat dari storage/proofs/ hanya kepada pengguna terautentikasi
 * yang lolos pemeriksaan RBAC dan kepemilikan pengiriman.
 */
class FileController
{
    public function serveProof(string $filename): void
    {
        $user = Auth::user();
        if ($user === null) {
            Router::json(['ok' => false, 'message' => 'Autentikasi diperlukan untuk mengakses berkas ini.'], 401);
        }

        if (!FileStorage::isValidProofFilename($filename)) {
            Router::json(['ok' => false, 'message' => 'Nama berkas bukti terima tidak valid.'], 400);
        }

        try {
            $proofModel = new DeliveryProof();
            $record = $proofModel->findWithShipmentByFilename($filename);
            if ($record === null) {
                Router::json(['ok' => false, 'message' => 'Berkas bukti terima tidak ditemukan.'], 404);
            }

            if (!AccessControl::canAccessShipmentProof($user, $record)) {
                Router::json([
                    'ok' => false,
                    'message' => 'Akses ditolak. Anda tidak memiliki izin melihat bukti pengiriman ini.',
                ], 403);
            }

            $realPath = FileStorage::resolveSafeProofPath($filename);
            if ($realPath === null) {
                Router::json(['ok' => false, 'message' => 'Berkas bukti terima tidak tersedia di storage.'], 404);
            }

            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = (string) $finfo->file($realPath);
            if (!in_array($mime, ['image/jpeg', 'image/png'], true)) {
                Router::json(['ok' => false, 'message' => 'Tipe berkas tidak diizinkan untuk disajikan.'], 403);
            }

            $fileSize = filesize($realPath);
            $safeDownloadName = basename($realPath);

            http_response_code(200);
            header('Content-Type: ' . $mime);
            if ($fileSize !== false) {
                header('Content-Length: ' . $fileSize);
            }
            header('Content-Disposition: inline; filename="' . $safeDownloadName . '"');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: private, no-store, max-age=0');
            header('Pragma: no-cache');

            readfile($realPath);
            exit;
        } catch (Throwable) {
            Router::json(['ok' => false, 'message' => 'Gagal menyajikan berkas bukti terima.'], 500);
        }
    }
}
