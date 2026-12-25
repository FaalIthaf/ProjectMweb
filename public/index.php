<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Controllers\AdminController;
use App\Controllers\ApiController;
use App\Controllers\AuthController;
use App\Controllers\FileController;
use App\Controllers\HomeController;
use App\Controllers\KurirController;
use App\Controllers\SellerController;
use App\Core\Auth;
use App\Core\Router;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\RateLimitMiddleware;
use App\Middleware\RoleMiddleware;

date_default_timezone_set('Asia/Jakarta');

Auth::startSession();

$router = new Router();

// Middleware Reusable
$webAuth = new AuthMiddleware(false);
$apiAuth = new AuthMiddleware(true);
$apiCsrf = new CsrfMiddleware(true);

// Halaman Publik & Autentikasi
$router->get('/', [HomeController::class, 'index']);
$router->get('/lacak', [HomeController::class, 'trackPage']);
$router->get('/cek-ongkir', [HomeController::class, 'ratesPage']);
$router->get('/drop-point', [HomeController::class, 'dropPointsPage']);
$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login'], [
    new CsrfMiddleware(false, '/login'),
    new RateLimitMiddleware('login', 5, 300, false, '/login', false),
]);
$router->post('/logout', [AuthController::class, 'logout'], [
    new CsrfMiddleware(false, '/'),
]);

// Halaman Admin Gudang (Auth + RBAC Middleware)
$router->group('/admin', [$webAuth, new RoleMiddleware(['admin'], false)], static function (Router $r): void {
    $adminCsrf = new CsrfMiddleware(false, '/admin');

    $r->get('/', [AdminController::class, 'dashboard']);
    $r->get('/shipments', [AdminController::class, 'shipments']);
    $r->get('/shipments/create', [AdminController::class, 'createShipmentForm']);
    $r->post('/shipments/store', [AdminController::class, 'storeShipment'], [new CsrfMiddleware(false, '/admin/shipments/create')]);
    $r->get('/couriers', [AdminController::class, 'couriers']);
    $r->get('/archives', [AdminController::class, 'archives']);
    $r->get('/rates', [AdminController::class, 'rates']);
    $r->post('/zones/store', [AdminController::class, 'storeZone'], [new CsrfMiddleware(false, '/admin/rates')]);
    $r->post('/zones/update', [AdminController::class, 'updateZone'], [new CsrfMiddleware(false, '/admin/rates')]);
    $r->post('/rates/store', [AdminController::class, 'storeRate'], [new CsrfMiddleware(false, '/admin/rates')]);
    $r->post('/rates/update', [AdminController::class, 'updateRate'], [new CsrfMiddleware(false, '/admin/rates')]);
    $r->get('/logs', [AdminController::class, 'logs']);
    unset($adminCsrf);
});

// Halaman Kurir (Auth + RBAC Middleware)
$router->group('/kurir', [$webAuth, new RoleMiddleware(['kurir'], false)], static function (Router $r): void {
    $r->get('/', [KurirController::class, 'dashboard']);
    $r->get('/history', [KurirController::class, 'history']);
});

// Halaman Member / Seller (Auth + RBAC Middleware)
$router->group('/seller', [$webAuth, new RoleMiddleware(['seller'], false)], static function (Router $r): void {
    $r->get('/', [SellerController::class, 'dashboard']);
    $r->get('/shipments', [SellerController::class, 'shipments']);
    $r->get('/shipments/create', [SellerController::class, 'createShipmentForm']);
    $r->post('/shipments/store', [SellerController::class, 'storeShipment'], [new CsrfMiddleware(false, '/seller/shipments/create')]);
    $r->get('/addresses', [SellerController::class, 'addresses']);
    $r->post('/addresses/store', [SellerController::class, 'storeAddress'], [new CsrfMiddleware(false, '/seller/addresses')]);
    $r->post('/addresses/{id}/delete', [SellerController::class, 'deleteAddress'], [new CsrfMiddleware(false, '/seller/addresses')]);
});

// Berkas Privat Terproteksi (Auth + RBAC + Ownership di FileController)
$router->get('/files/proofs/{filename}', [FileController::class, 'serveProof'], [
    $apiAuth,
    new RoleMiddleware(['admin', 'kurir', 'seller'], true),
]);

// Endpoint Publik JSON API
$router->get('/api/track', [ApiController::class, 'track'], [
    new RateLimitMiddleware('public_track', 15, 60, true, '/', true),
]);
$router->get('/api/public/rates/check', [ApiController::class, 'publicCheckRates']);
$router->get('/api/public/drop-points', [ApiController::class, 'publicDropPoints']);

// Endpoint Autentikasi API (Bearer Token + Session)
$router->post('/api/auth/login', [ApiController::class, 'apiLogin'], [
    new RateLimitMiddleware('api_login', 5, 300, true, '/login', false),
]);
$router->get('/api/auth/me', [ApiController::class, 'apiMe'], [$apiAuth]);
$router->post('/api/auth/logout', [ApiController::class, 'apiLogout'], [$apiAuth, $apiCsrf]);
$router->post('/api/auth/revoke-all', [ApiController::class, 'apiRevokeAllTokens'], [$apiAuth, $apiCsrf]);

// Endpoint JSON API Admin (Auth + RBAC Middleware)
$router->get('/api/rates/estimate', [ApiController::class, 'estimateRate'], [
    $apiAuth,
    new RoleMiddleware(['admin'], true),
]);
$router->group('/api/admin', [$apiAuth, new RoleMiddleware(['admin'], true)], static function (Router $r) use ($apiCsrf): void {
    $r->get('/dashboard', [ApiController::class, 'adminDashboard']);
    $r->get('/shipments', [ApiController::class, 'adminShipments']);
    $r->post('/shipments', [ApiController::class, 'adminCreateShipment'], [$apiCsrf]);
    $r->get('/shipments/{id}', [ApiController::class, 'adminShipmentDetail']);
    $r->post('/shipments/{id}/update', [ApiController::class, 'adminUpdateShipment'], [$apiCsrf]);
    $r->post('/shipments/{id}/assign', [ApiController::class, 'adminAssignKurir'], [$apiCsrf]);
    $r->post('/shipments/{id}/status', [ApiController::class, 'adminUpdateStatus'], [$apiCsrf]);
    $r->post('/shipments/{id}/archive', [ApiController::class, 'adminArchiveShipment'], [$apiCsrf]);
    $r->get('/logs', [ApiController::class, 'adminLogs']);
});

// Endpoint JSON API Kurir (Auth + RBAC Middleware)
$router->group('/api/kurir', [$apiAuth, new RoleMiddleware(['kurir'], true)], static function (Router $r) use ($apiCsrf): void {
    $r->get('/shipments', [ApiController::class, 'kurirShipments']);
    $r->get('/history', [ApiController::class, 'kurirHistory']);
    $r->get('/shipments/{id}', [ApiController::class, 'kurirShipmentDetail']);
    $r->post('/shipments/{id}/status', [ApiController::class, 'kurirUpdateStatus'], [$apiCsrf]);
});

// Endpoint JSON API Seller (Auth + RBAC Middleware)
$router->group('/api/seller', [$apiAuth, new RoleMiddleware(['seller'], true)], static function (Router $r) use ($apiCsrf): void {
    $r->get('/rates/estimate', [ApiController::class, 'sellerEstimateRate']);
    $r->get('/shipments', [ApiController::class, 'sellerShipments']);
    $r->post('/shipments', [ApiController::class, 'sellerCreateShipment'], [$apiCsrf]);
    $r->get('/shipments/{id}', [ApiController::class, 'sellerShipmentDetail']);
    $r->get('/addresses', [ApiController::class, 'sellerAddresses']);
    $r->post('/addresses', [ApiController::class, 'sellerCreateAddress'], [$apiCsrf]);
    $r->post('/addresses/{id}/delete', [ApiController::class, 'sellerDeleteAddress'], [$apiCsrf]);
});

try {
    $router->dispatch(
        $_SERVER['REQUEST_METHOD'] ?? 'GET',
        $_SERVER['REQUEST_URI'] ?? '/'
    );
} catch (Throwable $e) {
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    if (str_contains($uri, '/api/') || str_contains($uri, '/files/')) {
        Router::json(['ok' => false, 'message' => 'Kesalahan server: ' . $e->getMessage()], 500);
    }

    http_response_code(500);
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>Kesalahan Sistem | Orders Express</title></head><body>';
    echo '<main style="font-family:system-ui,sans-serif;max-width:640px;margin:3rem auto;padding:1.5rem;border:1px solid #2A2C30;background:#1A1B1E;color:#F5F7FA;border-radius:20px;">';
    echo '<h1>Terjadi Kesalahan Sistem</h1>';
    echo '<p>' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</p>';
    echo '<p><a style="color:#FF7A1A;" href="' . htmlspecialchars(Router::url('/'), ENT_QUOTES, 'UTF-8') . '">Kembali ke Beranda</a></p>';
    echo '</main></body></html>';
}
