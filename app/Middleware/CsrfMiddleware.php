<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Router;
use App\Core\Security;

/**
 * Middleware proteksi CSRF untuk permintaan berbasis session.
 * Dilewati secara aman apabila permintaan diautentikasi menggunakan stateless Bearer token.
 */
class CsrfMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly bool $isApi = false,
        private readonly string $redirectOnFailure = '/'
    ) {
    }

    public function handle(callable $next): void
    {
        if (Auth::authMethod() === 'bearer') {
            $next();
            return;
        }

        if (!Security::verifyCsrf(Security::extractRequestCsrfToken())) {
            if ($this->isApi) {
                Router::json([
                    'ok' => false,
                    'message' => 'Token keamanan (CSRF) tidak valid atau kedaluwarsa.',
                ], 403);
            }

            Router::setFlash('error', 'Sesi formulir tidak valid atau kedaluwarsa. Silakan muat ulang halaman dan coba lagi.');
            Router::redirect($this->redirectOnFailure);
        }

        $next();
    }
}
