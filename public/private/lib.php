<?php
/**
 * Aziz Bakery menu — shared helpers.
 * Compatible with PHP 7.4+. No database: the menu is one JSON file in this folder.
 *
 * Files written at runtime (never shipped in the build, so redeploys don't wipe them):
 *   menu.json        live menu (falls back to menu.default.json until the first save)
 *   auth.php         hashed admin password after it has been changed
 *   throttle.php     failed-login counters
 *   backups/         previous versions of menu.json (last 30 kept)
 *
 * auth.php / throttle.php start with an exit guard so that, even on a server that
 * ignores .htaccess, requesting them directly returns nothing.
 */

declare(strict_types=1);

const PRIVATE_DIR = __DIR__;
const MENU_FILE = PRIVATE_DIR . '/menu.json';
const MENU_DEFAULT_FILE = PRIVATE_DIR . '/menu.default.json';
const AUTH_FILE = PRIVATE_DIR . '/auth.php';
const INITIAL_PASSWORD_FILE = PRIVATE_DIR . '/initial-password.php';
const THROTTLE_FILE = PRIVATE_DIR . '/throttle.php';
const BACKUP_DIR = PRIVATE_DIR . '/backups';
const BACKUPS_KEPT = 30;

const GUARD = "<?php http_response_code(404); exit; ?>\n";

const MAX_TEXT = 120;
const MAX_SECTIONS = 50;
const MAX_ITEMS = 200;
const MAX_PRICE = 1000000000;

const LOGIN_MAX_FAILS = 5;
const LOGIN_LOCK_SECONDS = 600;

/* ------------------------------------------------------------------ */
/* Menu storage                                                        */
/* ------------------------------------------------------------------ */

function load_menu(): array
{
    foreach ([MENU_FILE, MENU_DEFAULT_FILE] as $file) {
        if (is_file($file)) {
            $data = json_decode((string) file_get_contents($file), true);
            if (is_array($data)) {
                return $data;
            }
        }
    }
    return ['site' => ['phone' => '', 'tagline' => ['ar' => '', 'en' => ''], 'footerNote' => ['ar' => '', 'en' => '']], 'sections' => []];
}

/** Menu as shown to customers: hidden items and empty sections removed. */
function public_menu(): array
{
    $menu = load_menu();
    $sections = [];
    foreach ($menu['sections'] ?? [] as $section) {
        $items = array_values(array_filter($section['items'] ?? [], function ($item) {
            return empty($item['hidden']);
        }));
        if ($items) {
            $section['items'] = $items;
            $sections[] = $section;
        }
    }
    $menu['sections'] = $sections;
    return $menu;
}

/** JSON that is safe to place inside <script type="application/json">. */
function menu_json_for_html(): string
{
    return (string) json_encode(public_menu(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
}

function save_menu(array $menu): void
{
    $json = json_encode($menu, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($json === false) {
        throw new RuntimeException('encode');
    }

    $lock = fopen(PRIVATE_DIR . '/.menu.lock', 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) {
        throw new RuntimeException('lock');
    }
    try {
        if (is_file(MENU_FILE)) {
            if (!is_dir(BACKUP_DIR)) {
                @mkdir(BACKUP_DIR, 0755, true);
            }
            @copy(MENU_FILE, BACKUP_DIR . '/menu-' . date('Ymd-His') . '-' . bin2hex(random_bytes(2)) . '.json');
            prune_backups();
        }
        write_atomic(MENU_FILE, $json . "\n");
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function prune_backups(): void
{
    $files = glob(BACKUP_DIR . '/menu-*.json') ?: [];
    sort($files);
    while (count($files) > BACKUPS_KEPT) {
        @unlink(array_shift($files));
    }
}

function write_atomic(string $file, string $contents): void
{
    $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (file_put_contents($tmp, $contents) === false || !rename($tmp, $file)) {
        @unlink($tmp);
        throw new RuntimeException('write');
    }
}

/* ------------------------------------------------------------------ */
/* Validation                                                          */
/* ------------------------------------------------------------------ */

final class ValidationError extends Exception
{
}

function clean_text($value, bool $required = false, string $field = ''): string
{
    $s = is_string($value) ? $value : (is_numeric($value) ? (string) $value : '');
    $s = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $s) ?? '';
    $s = trim(preg_replace('/\s+/u', ' ', $s) ?? '');
    if (function_exists('mb_substr')) {
        $s = mb_substr($s, 0, MAX_TEXT, 'UTF-8');
    } else {
        $s = substr($s, 0, MAX_TEXT * 3);
    }
    if ($required && $s === '') {
        throw new ValidationError($field);
    }
    return $s;
}

function clean_pair($value, bool $requireAr = false, string $field = ''): array
{
    $value = is_array($value) ? $value : [];
    return [
        'ar' => clean_text($value['ar'] ?? '', $requireAr, $field),
        'en' => clean_text($value['en'] ?? ''),
    ];
}

/** Accepts Western or Arabic-Indic digits, ignores separators. */
function to_ascii_digits(string $s): string
{
    return strtr($s, [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ]);
}

function clean_price($value): int
{
    if (is_int($value)) {
        $n = $value;
    } else {
        $digits = preg_replace('/\D/', '', to_ascii_digits((string) $value)) ?? '';
        if ($digits === '') {
            throw new ValidationError('price');
        }
        $n = (int) substr($digits, 0, 10);
    }
    if ($n < 0 || $n > MAX_PRICE) {
        throw new ValidationError('price');
    }
    return $n;
}

function validate_menu($input): array
{
    if (!is_array($input) || !isset($input['sections']) || !is_array($input['sections'])) {
        throw new ValidationError('format');
    }
    $site = is_array($input['site'] ?? null) ? $input['site'] : [];
    $phone = preg_replace('/[^0-9+]/', '', to_ascii_digits((string) ($site['phone'] ?? ''))) ?? '';

    $out = [
        'site' => [
            'phone' => substr($phone, 0, 20),
            'tagline' => clean_pair($site['tagline'] ?? []),
            'footerNote' => clean_pair($site['footerNote'] ?? []),
        ],
        'sections' => [],
    ];

    if (count($input['sections']) > MAX_SECTIONS) {
        throw new ValidationError('too_many_sections');
    }

    $seen = [];
    foreach (array_values($input['sections']) as $section) {
        if (!is_array($section)) {
            throw new ValidationError('format');
        }
        $id = strtolower((string) ($section['id'] ?? ''));
        if (!preg_match('/^[a-z0-9][a-z0-9-]{0,39}$/', $id) || isset($seen[$id])) {
            do {
                $id = 's-' . bin2hex(random_bytes(3));
            } while (isset($seen[$id]));
        }
        $seen[$id] = true;

        $items = is_array($section['items'] ?? null) ? array_values($section['items']) : [];
        if (count($items) > MAX_ITEMS) {
            throw new ValidationError('too_many_items');
        }

        $cleanItems = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                throw new ValidationError('format');
            }
            $cleanItems[] = [
                'name' => clean_pair($item['name'] ?? [], true, 'item_name'),
                'tag' => clean_pair($item['tag'] ?? []),
                'price' => clean_price($item['price'] ?? null),
                'featured' => !empty($item['featured']),
                'hidden' => !empty($item['hidden']),
            ];
        }

        $out['sections'][] = [
            'id' => $id,
            'title' => clean_pair($section['title'] ?? [], true, 'section_title'),
            'items' => $cleanItems,
        ];
    }

    return $out;
}

/* ------------------------------------------------------------------ */
/* Auth                                                                */
/* ------------------------------------------------------------------ */

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('aziz_admin');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', '28800');
    session_start();
}

function is_logged_in(): bool
{
    return !empty($_SESSION['admin']);
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function check_csrf(): bool
{
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    return !empty($_SESSION['csrf']) && is_string($sent) && hash_equals($_SESSION['csrf'], $sent);
}

function read_guarded_json(string $file): array
{
    if (!is_file($file)) {
        return [];
    }
    $raw = (string) file_get_contents($file);
    if (strpos($raw, GUARD) === 0) {
        $raw = substr($raw, strlen(GUARD));
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function write_guarded_json(string $file, array $data): void
{
    write_atomic($file, GUARD . json_encode($data));
}

function current_password_hash(): string
{
    $auth = read_guarded_json(AUTH_FILE);
    if (!empty($auth['hash']) && is_string($auth['hash'])) {
        return $auth['hash'];
    }
    if (is_file(INITIAL_PASSWORD_FILE)) {
        $hash = include INITIAL_PASSWORD_FILE;
        if (is_string($hash)) {
            return $hash;
        }
    }
    return '';
}

function set_password(string $password): void
{
    write_guarded_json(AUTH_FILE, ['hash' => password_hash($password, PASSWORD_DEFAULT), 'changed' => date('c')]);
}

/* Failed-login throttle, per client IP. */

function client_key(): string
{
    return hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
}

function throttle_seconds_left(): int
{
    $all = read_guarded_json(THROTTLE_FILE);
    $entry = $all[client_key()] ?? null;
    if (!$entry || ($entry['fails'] ?? 0) < LOGIN_MAX_FAILS) {
        return 0;
    }
    return max(0, (int) $entry['until'] - time());
}

function record_login_result(bool $success): void
{
    $all = read_guarded_json(THROTTLE_FILE);
    $now = time();
    // Forget stale entries.
    foreach ($all as $k => $e) {
        if (($e['until'] ?? 0) < $now - LOGIN_LOCK_SECONDS) {
            unset($all[$k]);
        }
    }
    $key = client_key();
    if ($success) {
        unset($all[$key]);
    } else {
        $entry = $all[$key] ?? ['fails' => 0, 'until' => 0];
        if ($entry['until'] && $entry['until'] < $now) {
            $entry = ['fails' => 0, 'until' => 0]; // previous lock expired
        }
        $entry['fails']++;
        $entry['until'] = $now + LOGIN_LOCK_SECONDS;
        $all[$key] = $entry;
    }
    try {
        write_guarded_json(THROTTLE_FILE, $all);
    } catch (RuntimeException $e) {
        // Throttling is best-effort; never block a login because of it.
    }
}
