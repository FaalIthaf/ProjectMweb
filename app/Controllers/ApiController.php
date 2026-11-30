<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Router;
use App\Core\Security;
use App\Models\ActivityLog;
use App\Models\DeliveryProof;
use App\Models\Rate;
use App\Models\Shipment;
use App\Models\TrackingLog;
use App\Models\User;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class ApiController
{
    /**
     * Endpoint publik pelacakan resi (rate-limited, menyamarkan data pribadi penerima).
     */
    public function track(): void
    {
        $rateLimit = Security::checkRateLimit('public_track', 15, 60);
        if (!$rateLimit['allowed']) {
            Router::json([
                'ok' => false,
                'message' => sprintf(
                    'Batas pencarian resi tercapai. Silakan tunggu %d detik sebelum mencoba lagi.',
                    $rateLimit['retry_after']
                ),
            ], 429);
        }
        Security::recordAttempt('public_track', 60);

        $resi = strtoupper(trim((string) ($_GET['resi'] ?? '')));
        if ($resi === '' || preg_match('/^[A-Z0-9\-]{6,30}$/', $resi) !== 1) {
            Router::json([
                'ok' => false,
                'message' => 'Masukkan nomor resi yang valid (contoh: OE-20261130-A7F9).',
            ], 422);
        }

        try {
            $shipmentModel = new Shipment();
            $shipment = $shipmentModel->findByResi($resi);
            if ($shipment === null) {
                Router::json([
                    'ok' => false,
                    'message' => 'Nomor resi tidak ditemukan di sistem Orders Express.',
                ], 404);
            }

            $trackingModel = new TrackingLog();
            $logs = $trackingModel->findByShipmentId((int) $shipment['id']);

            $timeline = array_map(static fn(array $log): array => [
                'status' => (string) $log['status'],
                'lokasi' => (string) $log['lokasi'],
                'catatan' => (string) ($log['catatan'] ?? ''),
                'waktu' => (string) $log['waktu'],
            ], $logs);

            // Privasi: samarkan nama penerima, dan JANGAN tampilkan alamat lengkap, no. HP, atau foto bukti
            Router::json([
                'ok' => true,
                'data' => [
                    'no_resi' => (string) $shipment['no_resi'],
                    'nama_barang' => (string) $shipment['nama_barang'],
                    'penerima_samaran' => Security::maskName((string) $shipment['penerima_nama']),
                    'zona_tujuan' => (string) $shipment['nama_zona'],
                    'layanan' => (string) $shipment['layanan'],
                    'berat' => (float) $shipment['berat'],
                    'estimasi_tiba' => (string) $shipment['estimasi_tiba'],
                    'status_terakhir' => (string) $shipment['status_terakhir'],
                    'diperbarui_pada' => (string) $shipment['updated_at'],
                    'timeline' => $timeline,
                ],
            ]);
        } catch (Throwable $e) {
            Router::json([
                'ok' => false,
                'message' => 'Terjadi gangguan saat memeriksa resi: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Endpoint estimasi ongkos kirim berdasarkan zona, layanan, dan berat.
     */
    public function estimateRate(): void
    {
        Auth::requireRole('admin', true);

        $zoneId = (int) ($_GET['zone_id'] ?? 0);
        $layanan = trim((string) ($_GET['layanan'] ?? ''));
        $berat = (float) ($_GET['berat'] ?? 0);

        if ($zoneId <= 0 || $layanan === '' || $berat <= 0) {
            Router::json([
                'ok' => false,
                'message' => 'Pilih zona, layanan, dan berat (> 0 kg) untuk menghitung estimasi ongkir.',
            ], 422);
        }

        try {
            $rateModel = new Rate();
            $calc = $rateModel->calculateShipping($zoneId, $layanan, $berat);
            if ($calc === null) {
                Router::json([
                    'ok' => false,
                    'message' => 'Tarif untuk kombinasi zona dan layanan tersebut belum tersedia.',
                ], 404);
            }

            Router::json(['ok' => true, 'data' => $calc]);
        } catch (Throwable $e) {
            Router::json(['ok' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function adminDashboard(): void
    {
        Auth::requireRole('admin', true);

        try {
            $shipmentModel = new Shipment();
            $userModel = new User();

            Router::json([
                'ok' => true,
                'data' => [
                    'stats' => $shipmentModel->getDashboardStats(),
                    'courier_performance' => $userModel->getCourierPerformance(),
                ],
            ]);
        } catch (Throwable $e) {
            Router::json(['ok' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function adminShipments(): void
    {
        Auth::requireRole('admin', true);

        try {
            $shipmentModel = new Shipment();
            $result = $shipmentModel->searchPaginated([
                'archived' => ((string) ($_GET['archived'] ?? '0')) === '1',
                'q' => (string) ($_GET['q'] ?? ''),
                'status' => (string) ($_GET['status'] ?? ''),
                'date_from' => (string) ($_GET['date_from'] ?? ''),
                'date_to' => (string) ($_GET['date_to'] ?? ''),
                'page' => (int) ($_GET['page'] ?? 1),
                'per_page' => (int) ($_GET['per_page'] ?? 8),
            ]);

            Router::json(['ok' => true, 'data' => $result]);
        } catch (Throwable $e) {
            Router::json(['ok' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function adminShipmentDetail(int $id): void
    {
        Auth::requireRole('admin', true);

        try {
            $shipmentModel = new Shipment();
            $shipment = $shipmentModel->findById($id);
            if ($shipment === null) {
                Router::json(['ok' => false, 'message' => 'Data pengiriman tidak ditemukan.'], 404);
            }

            $trackingModel = new TrackingLog();
            $proofModel = new DeliveryProof();

            $shipment['can_edit'] = Shipment::canEdit($shipment);
            $shipment['can_archive'] = Shipment::canArchive($shipment);
            $shipment['allowed_next_statuses'] = empty($shipment['deleted_at'])
                ? Shipment::allowedNextStatuses((string) $shipment['status_terakhir'], 'admin')
                : [];
            $shipment['timeline'] = $trackingModel->findByShipmentId($id);
            $shipment['proof'] = $proofModel->findByShipmentId($id);

            Router::json(['ok' => true, 'data' => $shipment]);
        } catch (Throwable $e) {
            Router::json(['ok' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function adminCreateShipment(): void
    {
        Auth::requireRole('admin', true);
        $this->requireValidCsrf();

        try {
            $payload = $this->readRequestData();
            $shipmentModel = new Shipment();
            $created = $shipmentModel->createWithInitialLog($payload, (int) Auth::id());

            Router::json([
                'ok' => true,
                'message' => 'Pengiriman berhasil dibuat dengan nomor resi ' . $created['no_resi'] . '.',
                'data' => $created,
            ], 201);
        } catch (InvalidArgumentException $e) {
            Router::json(['ok' => false, 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            Router::json(['ok' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function adminUpdateShipment(int $id): void
    {
        Auth::requireRole('admin', true);
        $this->requireValidCsrf();

        try {
            $payload = $this->readRequestData();
            $shipmentModel = new Shipment();
            $updated = $shipmentModel->updateRecipientDetails($id, $payload, (int) Auth::id());

            Router::json([
                'ok' => true,
                'message' => 'Data penerima berhasil diperbarui.',
                'data' => $updated,
            ]);
        } catch (InvalidArgumentException $e) {
            Router::json(['ok' => false, 'message' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            Router::json(['ok' => false, 'message' => $e->getMessage()], 404);
        } catch (Throwable $e) {
            Router::json(['ok' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function adminAssignKurir(int $id): void
    {
        Auth::requireRole('admin', true);
        $this->requireValidCsrf();

        try {
            $payload = $this->readRequestData();
            $kurirId = (int) ($payload['kurir_id'] ?? 0);
            if ($kurirId <= 0) {
                Router::json(['ok' => false, 'message' => 'Pilih kurir yang valid.'], 422);
            }

            $shipmentModel = new Shipment();
            $updated = $shipmentModel->assignKurir($id, $kurirId, (int) Auth::id());

            Router::json([
                'ok' => true,
                'message' => 'Kurir berhasil ditugaskan untuk resi ' . $updated['no_resi'] . '.',
                'data' => $updated,
            ]);
        } catch (InvalidArgumentException $e) {
            Router::json(['ok' => false, 'message' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            Router::json(['ok' => false, 'message' => $e->getMessage()], 404);
        } catch (Throwable $e) {
            Router::json(['ok' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function adminUpdateStatus(int $id): void
    {
        Auth::requireRole('admin', true);
        $this->requireValidCsrf();
        $this->handleStatusUpdate($id, 'admin');
    }

    public function adminArchiveShipment(int $id): void
    {
        Auth::requireRole('admin', true);
        $this->requireValidCsrf();

        try {
            $shipmentModel = new Shipment();
            $archived = $shipmentModel->softDelete($id, (int) Auth::id());

            Router::json([
                'ok' => true,
                'message' => 'Pengiriman ' . $archived['no_resi'] . ' berhasil dipindahkan ke arsip.',
                'data' => $archived,
            ]);
        } catch (InvalidArgumentException $e) {
            Router::json(['ok' => false, 'message' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            Router::json(['ok' => false, 'message' => $e->getMessage()], 404);
        } catch (Throwable $e) {
            Router::json(['ok' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function adminLogs(): void
    {
        Auth::requireRole('admin', true);

        try {
            $activityModel = new ActivityLog();
            $data = $activityModel->getPaginated(
                trim((string) ($_GET['q'] ?? '')),
                trim((string) ($_GET['aksi'] ?? '')),
                (int) ($_GET['page'] ?? 1),
                (int) ($_GET['per_page'] ?? 15)
            );

            Router::json(['ok' => true, 'data' => $data]);
        } catch (Throwable $e) {
            Router::json(['ok' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function kurirShipments(): void
    {
        Auth::requireRole('kurir', true);

        try {
            $shipmentModel = new Shipment();
            $result = $shipmentModel->searchPaginated([
                'archived' => false,
                'kurir_id' => (int) Auth::id(),
                'q' => (string) ($_GET['q'] ?? ''),
                'status' => (string) ($_GET['status'] ?? ''),
                'page' => (int) ($_GET['page'] ?? 1),
                'per_page' => (int) ($_GET['per_page'] ?? 10),
            ]);

            foreach ($result['items'] as &$item) {
                $item['allowed_next_statuses'] = Shipment::allowedNextStatuses((string) $item['status_terakhir'], 'kurir');
            }
            unset($item);

            Router::json(['ok' => true, 'data' => $result]);
        } catch (Throwable $e) {
            Router::json(['ok' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function kurirHistory(): void
    {
        Auth::requireRole('kurir', true);

        try {
            $shipmentModel = new Shipment();
            $result = $shipmentModel->searchPaginated([
                'history_mode' => true,
                'kurir_id' => (int) Auth::id(),
                'q' => (string) ($_GET['q'] ?? ''),
                'status' => (string) ($_GET['status'] ?? ''),
                'page' => (int) ($_GET['page'] ?? 1),
                'per_page' => (int) ($_GET['per_page'] ?? 10),
            ]);

            Router::json(['ok' => true, 'data' => $result]);
        } catch (Throwable $e) {
            Router::json(['ok' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function kurirShipmentDetail(int $id): void
    {
        Auth::requireRole('kurir', true);

        try {
            $shipmentModel = new Shipment();
            $shipment = $shipmentModel->findById($id);
            if ($shipment === null) {
                Router::json(['ok' => false, 'message' => 'Data paket tidak ditemukan.'], 404);
            }

            if ((int) ($shipment['kurir_id'] ?? 0) !== (int) Auth::id()) {
                Router::json(['ok' => false, 'message' => 'Akses ditolak. Paket ini bukan tugas pengantaran Anda.'], 403);
            }

            if (!empty($shipment['deleted_at']) && !in_array((string) $shipment['status_terakhir'], Shipment::ARCHIVABLE_STATUSES, true)) {
                Router::json(['ok' => false, 'message' => 'Paket tidak tersedia.'], 404);
            }

            $trackingModel = new TrackingLog();
            $proofModel = new DeliveryProof();

            $shipment['allowed_next_statuses'] = empty($shipment['deleted_at'])
                ? Shipment::allowedNextStatuses((string) $shipment['status_terakhir'], 'kurir')
                : [];
            $shipment['timeline'] = $trackingModel->findByShipmentId($id);
            $shipment['proof'] = $proofModel->findByShipmentId($id);

            Router::json(['ok' => true, 'data' => $shipment]);
        } catch (Throwable $e) {
            Router::json(['ok' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function kurirUpdateStatus(int $id): void
    {
        Auth::requireRole('kurir', true);
        $this->requireValidCsrf();
        $this->handleStatusUpdate($id, 'kurir');
    }

    private function handleStatusUpdate(int $id, string $actorRole): void
    {
        try {
            $payload = $this->readRequestData();
            $nextStatus = trim((string) ($payload['status'] ?? ''));
            $lokasi = trim((string) ($payload['lokasi'] ?? ''));
            $catatan = trim((string) ($payload['catatan'] ?? ''));

            if ($nextStatus === '') {
                Router::json(['ok' => false, 'message' => 'Pilih status pengiriman tujuan.'], 422);
            }

            $proof = null;
            if ($nextStatus === 'Terkirim') {
                $namaPenerima = trim((string) ($payload['nama_penerima'] ?? ''));
                if ($namaPenerima === '') {
                    Router::json(['ok' => false, 'message' => 'Nama penerima aktual wajib diisi untuk status Terkirim.'], 422);
                }

                if (!isset($_FILES['foto_bukti'])) {
                    Router::json(['ok' => false, 'message' => 'Foto bukti terima (JPG/PNG maksimal 2 MB) wajib diunggah.'], 422);
                }

                // Cek kepemilikan & transisi terlebih dahulu sebelum menyimpan file agar tidak ada file yatim
                $shipmentModel = new Shipment();
                $existing = $shipmentModel->findById($id);
                if ($existing === null || !empty($existing['deleted_at'])) {
                    Router::json(['ok' => false, 'message' => 'Paket aktif tidak ditemukan.'], 404);
                }
                if ($actorRole === 'kurir' && (int) ($existing['kurir_id'] ?? 0) !== (int) Auth::id()) {
                    Router::json(['ok' => false, 'message' => 'Anda tidak berhak mengubah status paket milik kurir lain.'], 403);
                }
                if (!Shipment::canTransition((string) $existing['status_terakhir'], $nextStatus, $actorRole)) {
                    Router::json([
                        'ok' => false,
                        'message' => sprintf('Transisi status dari "%s" ke "Terkirim" tidak diizinkan.', $existing['status_terakhir']),
                    ], 422);
                }

                $uploadDir = dirname(__DIR__, 2) . '/public/uploads/proofs';
                $upload = Security::validateAndStoreProofImage($_FILES['foto_bukti'], $uploadDir);
                if (!$upload['ok']) {
                    Router::json(['ok' => false, 'message' => $upload['error'] ?? 'Gagal memvalidasi foto bukti terima.'], 422);
                }

                $proof = [
                    'foto' => (string) $upload['filename'],
                    'nama_penerima' => $namaPenerima,
                ];
            }

            $shipmentModel = new Shipment();
            $updated = $shipmentModel->transitionStatus(
                $id,
                $nextStatus,
                $lokasi,
                $catatan,
                (int) Auth::id(),
                $actorRole,
                $proof
            );

            Router::json([
                'ok' => true,
                'message' => sprintf('Status resi %s berhasil diperbarui menjadi "%s".', $updated['no_resi'], $nextStatus),
                'data' => $updated,
            ]);
        } catch (InvalidArgumentException $e) {
            Router::json(['ok' => false, 'message' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            $code = (int) $e->getCode();
            $httpCode = ($code === 403) ? 403 : 404;
            Router::json(['ok' => false, 'message' => $e->getMessage()], $httpCode);
        } catch (Throwable $e) {
            Router::json(['ok' => false, 'message' => $e->getMessage()], 500);
        }
    }

    private function requireValidCsrf(): void
    {
        if (!Security::verifyCsrf(Security::extractRequestCsrfToken())) {
            Router::json(['ok' => false, 'message' => 'Token keamanan (CSRF) tidak valid atau kedaluwarsa.'], 403);
        }
    }

    /**
     * Membaca data POST standar maupun body JSON.
     *
     * @return array<string, mixed>
     */
    private function readRequestData(): array
    {
        if ($_POST !== []) {
            return $_POST;
        }

        $contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
        if (stripos($contentType, 'application/json') !== false) {
            $raw = file_get_contents('php://input');
            if (is_string($raw) && $raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
        }

        return [];
    }
}
