<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;

/**
 * Middleware untuk memastikan permintaan berasal dari pengguna yang terautentikasi
 * (baik melalui PHP Session maupun API Bearer Token).
 */
class AuthMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly bool $isApi = false)
    {
    }

    public function handle(callable $next): void
    {
        Auth::requireAuth($this->isApi);
        $next();
    }
}
