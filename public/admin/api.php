<?php
/**
 * Aziz Bakery menu — admin API used by admin/index.html.
 *
 *   GET  api.php?action=menu       → { menu, csrf }            (logged in)
 *   POST api.php?action=login      { password } → { menu, csrf }
 *   POST api.php?action=save       menu JSON → { menu }        (logged in + X-CSRF-Token)
 *   POST api.php?action=password   { current, next } → { ok }  (logged in + X-CSRF-Token)
 *   POST api.php?action=logout     → { ok }                    (X-CSRF-Token)
 *
 * Errors: { error: <code> } with an HTTP status. The editor maps codes to Arabic messages.
 */

declare(strict_types=1);

require __DIR__ . '/../private/lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function respond(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function body(): array
{
    $data = json_decode((string) file_get_contents('php://input'), true);
    return is_array($data) ? $data : [];
}

function require_login(): void
{
    if (!is_logged_in()) {
        respond(['error' => 'auth'], 401);
    }
}

function require_csrf(): void
{
    if (!check_csrf()) {
        respond(['error' => 'csrf'], 403);
    }
}

start_session();

$action = (string) ($_GET['action'] ?? '');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    if ($method === 'GET' && $action === 'menu') {
        require_login();
        respond(['menu' => load_menu(), 'csrf' => csrf_token()]);
    }

    if ($method !== 'POST') {
        respond(['error' => 'not_found'], 404);
    }

    switch ($action) {
        case 'login':
            $wait = throttle_seconds_left();
            if ($wait > 0) {
                respond(['error' => 'locked', 'wait' => (int) ceil($wait / 60)], 429);
            }
            $password = (string) (body()['password'] ?? '');
            $hash = current_password_hash();
            if ($hash === '') {
                respond(['error' => 'no_password'], 500);
            }
            if ($password === '' || !password_verify($password, $hash)) {
                record_login_result(false);
                usleep(400000);
                respond(['error' => 'wrong_password'], 401);
            }
            record_login_result(true);
            session_regenerate_id(true);
            $_SESSION = ['admin' => true];
            respond(['menu' => load_menu(), 'csrf' => csrf_token()]);

        case 'save':
            require_login();
            require_csrf();
            try {
                $menu = validate_menu(body());
            } catch (ValidationError $e) {
                respond(['error' => 'invalid', 'field' => $e->getMessage()], 422);
            }
            save_menu($menu);
            respond(['menu' => $menu]);

        case 'password':
            require_login();
            require_csrf();
            $in = body();
            $current = (string) ($in['current'] ?? '');
            $next = (string) ($in['next'] ?? '');
            if (!password_verify($current, current_password_hash())) {
                usleep(400000);
                respond(['error' => 'wrong_password'], 403);
            }
            $length = function_exists('mb_strlen') ? mb_strlen($next, 'UTF-8') : strlen($next);
            if ($length < 8 || $length > 200) {
                respond(['error' => 'weak_password'], 422);
            }
            set_password($next);
            respond(['ok' => true]);

        case 'logout':
            require_csrf();
            $_SESSION = [];
            session_destroy();
            respond(['ok' => true]);
    }

    respond(['error' => 'not_found'], 404);
} catch (Throwable $e) {
    error_log('[aziz-menu] ' . $e->getMessage());
    respond(['error' => 'server'], 500);
}
