<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Pusat kebijakan RBAC (Role-Based Access Control) dan otorisasi kepemilikan sumber daya.
 */
class AccessControl
{
    /** @var array<int, string> */
    public const ROLES = ['admin', 'kurir', 'seller'];

    /** @var array<string, array<int, string>> */
    private const ROLE_PERMISSIONS = [
        'admin' => [
            'admin.dashboard',
            'shipments.view_all',
            'shipments.create',
            'shipments.update',
            'shipments.assign_courier',
            'shipments.update_status',
            'shipments.archive',
            'couriers.view',
            'rates.manage',
            'archives.view',
            'logs.view',
            'proofs.view_all',
            'proofs.upload',
            'addresses.manage_all',
        ],
        'kurir' => [
            'kurir.dashboard',
            'shipments.view_assigned',
            'shipments.update_status_assigned',
            'proofs.view_assigned',
            'proofs.upload_assigned',
        ],
        'seller' => [
            'seller.dashboard',
            'shipments.create_own',
            'shipments.view_own',
            'shipments.print_label_own',
            'proofs.view_own',
            'addresses.manage_own',
        ],
    ];

    /**
     * Mengembalikan daftar izin untuk peran tertentu.
     *
     * @return array<int, string>
     */
    public static function rolePermissions(string $role): array
    {
        return self::ROLE_PERMISSIONS[$role] ?? [];
    }

    /**
     * Memeriksa apakah pengguna memiliki izin granular tertentu.
     *
     * @param array<string, mixed> $user
     */
    public static function can(array $user, string $permission): bool
    {
        $role = (string) ($user['role'] ?? '');
        return in_array($permission, self::rolePermissions($role), true);
    }

    /**
     * Memeriksa izin baca terhadap data pengiriman berdasarkan peran & kepemilikan.
     *
     * @param array<string, mixed> $user
     * @param array<string, mixed> $shipment
     */
    public static function canAccessShipment(array $user, array $shipment): bool
    {
        $role = (string) ($user['role'] ?? '');
        $userId = (int) ($user['id'] ?? 0);

        return match ($role) {
            'admin' => true,
            'kurir' => $userId > 0 && (int) ($shipment['kurir_id'] ?? 0) === $userId,
            'seller' => $userId > 0 && (int) ($shipment['seller_id'] ?? 0) === $userId,
            default => false,
        };
    }

    /**
     * Memeriksa izin akses berkas bukti serah terima pengiriman.
     *
     * @param array<string, mixed> $user
     * @param array<string, mixed> $shipment
     */
    public static function canAccessShipmentProof(array $user, array $shipment): bool
    {
        return self::canAccessShipment($user, $shipment);
    }

    /**
     * Memeriksa izin memperbarui status pengiriman.
     *
     * @param array<string, mixed> $user
     * @param array<string, mixed> $shipment
     */
    public static function canUpdateShipmentStatus(array $user, array $shipment): bool
    {
        $role = (string) ($user['role'] ?? '');
        $userId = (int) ($user['id'] ?? 0);

        return match ($role) {
            'admin' => true,
            'kurir' => $userId > 0 && (int) ($shipment['kurir_id'] ?? 0) === $userId,
            default => false,
        };
    }

    /**
     * Memeriksa izin kelola entri Buku Alamat.
     *
     * @param array<string, mixed> $user
     * @param array<string, mixed> $address
     */
    public static function canManageAddress(array $user, array $address): bool
    {
        $role = (string) ($user['role'] ?? '');
        $userId = (int) ($user['id'] ?? 0);

        return match ($role) {
            'admin' => true,
            'seller' => $userId > 0 && (int) ($address['user_id'] ?? 0) === $userId,
            default => false,
        };
    }
}
