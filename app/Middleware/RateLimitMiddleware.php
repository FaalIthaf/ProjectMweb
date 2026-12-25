<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Router;
use App\Core\Security;

/**
 * Middleware pembatasan laju permintaan (rate limiting) berbasis bucket session.
 */
class RateLimitMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly string $bucket,
        private readonly int $maxAttempts,
        private readonly int $windowSeconds,
        private readonly bool $isApi = false,
        private readonly string $redirectOnFailure = '/login',
        private readonly bool $recordImmediately = false
    ) {
    }

    public function handle(callable $next): void
    {
        $limit = Security::checkRateLimit($this->bucket, $this->maxAttempts, $this->windowSeconds);
        if (!$limit['allowed']) {
            $message = sprintf(
                'Terlalu banyak permintaan. Silakan tunggu %d detik sebelum mencoba lagi.',
                $limit['retry_after']
            );

            if ($this->isApi) {
                Router::json(['ok' => false, 'message' => $message], 429);
            }

            Router::setFlash('error', $message);
            Router::redirect($this->redirectOnFailure);
        }

        if ($this->recordImmediately) {
            Security::recordAttempt($this->bucket, $this->windowSeconds);
        }

        $next();
    }
}
