<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;

/**
 * Middleware otorisasi berbasis peran (RBAC) yang mendukung satu atau banyak peran.
 */
class RoleMiddleware implements MiddlewareInterface
{
    /**
     * @param array<int, string> $roles
     */
    public function __construct(
        private readonly array $roles,
        private readonly bool $isApi = false
    ) {
    }

    public function handle(callable $next): void
    {
        Auth::requireAnyRole($this->roles, $this->isApi);
        $next();
    }
}
