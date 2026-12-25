<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Interfaces\RepositoryInterface;
use PDO;

class DeliveryProof implements RepositoryInterface
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    public function findAll(): array
    {
        return $this->db->query(
            'SELECT id, shipment_id, foto, nama_penerima, waktu FROM delivery_proofs ORDER BY waktu DESC'
        )->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, shipment_id, foto, nama_penerima, waktu FROM delivery_proofs WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    public function findByShipmentId(int $shipmentId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, shipment_id, foto, nama_penerima, waktu FROM delivery_proofs WHERE shipment_id = :shipment_id LIMIT 1'
        );
        $stmt->execute(['shipment_id' => $shipmentId]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    /**
     * Mencari metadata bukti terima sekaligus kepemilikan pengiriman berdasarkan nama file.
     *
     * @return array<string, mixed>|null
     */
    public function findWithShipmentByFilename(string $filename): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT dp.id, dp.shipment_id, dp.foto, dp.nama_penerima, dp.waktu,
                    s.no_resi, s.kurir_id, s.seller_id, s.status_terakhir, s.deleted_at
             FROM delivery_proofs dp
             INNER JOIN shipments s ON s.id = dp.shipment_id
             WHERE dp.foto = :foto
             LIMIT 1'
        );
        $stmt->execute(['foto' => $filename]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    public function create(int $shipmentId, string $foto, string $namaPenerima): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO delivery_proofs (shipment_id, foto, nama_penerima)
             VALUES (:shipment_id, :foto, :nama_penerima)'
        );
        $stmt->execute([
            'shipment_id' => $shipmentId,
            'foto' => $foto,
            'nama_penerima' => $namaPenerima,
        ]);

        return (int) $this->db->lastInsertId();
    }
}
