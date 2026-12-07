<?php

require __DIR__ . '/../../app/bootstrap.php';

set_exception_handler(function (Throwable $e) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    error_log("Unhandled exception: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
    echo json_encode(['ok' => false, 'message' => 'Error interno del servidor.'], JSON_UNESCAPED_UNICODE);
    exit;
});

set_error_handler(function (int $errno, string $errstr, string $errfile, int $errline) {
    throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
});

use App\Controllers\ClientController;
use App\Controllers\InvoiceController;
use App\Controllers\ProductController;
use App\Controllers\SettingController;
use App\Controllers\UserController;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Models\User;

$router = new Router();

// Login
$router->post('/auth/login', function () {
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if (!RateLimiter::check('login:' . $email, 5, 300)) {
        Response::json(['ok' => false, 'message' => 'Demasiados intentos. Espere 5 minutos.'], 429);
        return;
    }

    if (empty($email) || empty($password)) {
        Response::json(['ok' => false, 'message' => 'Correo y contrasena son requeridos.'], 422);
        return;
    }

    $user = Auth::attempt($email, $password);
    if (!$user) {
        Response::json(['ok' => false, 'message' => 'Credenciales incorrectas.'], 401);
        return;
    }

    Response::json([
        'ok' => true,
        'message' => 'Sesion iniciada correctamente.',
        'data' => $user,
        'csrf_token' => Csrf::token(),
    ]);
});

$router->post('/auth/logout', function () {
    Auth::logout();
    Response::json(['ok' => true, 'message' => 'Sesion cerrada correctamente.']);
});

$router->get('/auth/me', function () {
    Auth::requireAuth();
    Response::json(['ok' => true, 'data' => Auth::user(), 'csrf_token' => Csrf::token()]);
});

// Protected routes - all require authentication
$router->get('/clients', function () {
    Auth::requireAuth();
    (new ClientController())->index();
});
$router->post('/clients', function () {
    Auth::requireAuth();
    if (!Request::validateCsrf()) {
        Response::json(['ok' => false, 'message' => 'Token CSRF invalido.'], 403);
        return;
    }
    (new ClientController())->store();
});
$router->put('/clients', function () {
    Auth::requireAuth();
    if (!Request::validateCsrf()) {
        Response::json(['ok' => false, 'message' => 'Token CSRF invalido.'], 403);
        return;
    }
    (new ClientController())->update();
});
$router->delete('/clients', function () {
    Auth::requireAuth();
    if (!Request::validateCsrf()) {
        Response::json(['ok' => false, 'message' => 'Token CSRF invalido.'], 403);
        return;
    }
    (new ClientController())->destroy();
});

$router->get('/products', function () {
    Auth::requireAuth();
    (new ProductController())->index();
});
$router->post('/products', function () {
    Auth::requireAuth();
    if (!Request::validateCsrf()) {
        Response::json(['ok' => false, 'message' => 'Token CSRF invalido.'], 403);
        return;
    }
    (new ProductController())->store();
});
$router->put('/products', function () {
    Auth::requireAuth();
    if (!Request::validateCsrf()) {
        Response::json(['ok' => false, 'message' => 'Token CSRF invalido.'], 403);
        return;
    }
    (new ProductController())->update();
});
$router->delete('/products', function () {
    Auth::requireAuth();
    if (!Request::validateCsrf()) {
        Response::json(['ok' => false, 'message' => 'Token CSRF invalido.'], 403);
        return;
    }
    (new ProductController())->destroy();
});

$router->get('/invoices', function () {
    Auth::requireAuth();
    (new InvoiceController())->index();
});
$router->get('/invoice', function () {
    Auth::requireAuth();
    (new InvoiceController())->show();
});
$router->get('/invoices/next-number', function () {
    Auth::requireAuth();
    (new InvoiceController())->nextNumber();
});
$router->post('/invoices', function () {
    Auth::requireAuth();
    if (!Request::validateCsrf()) {
        Response::json(['ok' => false, 'message' => 'Token CSRF invalido.'], 403);
        return;
    }
    (new InvoiceController())->store();
});
$router->get('/invoices/xml', function () {
    Auth::requireAuth();
    (new InvoiceController())->downloadXml();
});
$router->get('/invoices/qr', function () {
    Auth::requireAuth();
    (new InvoiceController())->downloadQr();
});
$router->post('/invoices/qr-data', function () {
    Auth::requireAuth();
    if (!Request::validateCsrf()) {
        Response::json(['ok' => false, 'message' => 'Token CSRF invalido.'], 403);
        return;
    }
    (new InvoiceController())->generateQrData();
});

// Users - admin only
$router->get('/users', function () {
    Auth::requireRole('admin');
    (new UserController())->index();
});
$router->post('/users', function () {
    Auth::requireRole('admin');
    if (!Request::validateCsrf()) {
        Response::json(['ok' => false, 'message' => 'Token CSRF invalido.'], 403);
        return;
    }
    (new UserController())->store();
});
$router->put('/users', function () {
    Auth::requireRole('admin');
    if (!Request::validateCsrf()) {
        Response::json(['ok' => false, 'message' => 'Token CSRF invalido.'], 403);
        return;
    }
    (new UserController())->update();
});
$router->delete('/users', function () {
    Auth::requireRole('admin');
    if (!Request::validateCsrf()) {
        Response::json(['ok' => false, 'message' => 'Token CSRF invalido.'], 403);
        return;
    }
    (new UserController())->destroy();
});

// Settings - admin only
$router->get('/settings', function () {
    Auth::requireAuth();
    (new SettingController())->index();
});
$router->post('/settings', function () {
    Auth::requireRole('admin');
    if (!Request::validateCsrf()) {
        Response::json(['ok' => false, 'message' => 'Token CSRF invalido.'], 403);
        return;
    }
    (new SettingController())->store();
});

$path = $_GET['route'] ?? '/';
$router->dispatch($_SERVER['REQUEST_METHOD'], $path);
