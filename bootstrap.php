<?php
/* Rudolf: Jeremy Henry-Atohengbe; CSC 6370 */

declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function respond(int $status, array $payload): void
{
    http_response_code($status);

    echo json_encode(
        $payload,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
    );

    exit;
}

function succeed(array $data = [], int $status = 200): void
{
    respond($status, [
        'ok' => true,
        'data' => $data
    ]);
}

function fail(
    int $status,
    string $code,
    string $message
): void {
    respond($status, [
        'ok' => false,
        'error' => [
            'code' => $code,
            'message' => $message
        ]
    ]);
}

set_exception_handler(function (Throwable $error): void {
    error_log(
        'Rudolf API failure: ' .
        get_class($error) . ' ' .
        $error->getCode()
    );

    if ($error instanceof PDOException) {
        fail(
            503,
            'DATABASE_UNAVAILABLE',
            'The database operation could not be completed. Please retry.'
        );
    }

    fail(
        500,
        'INTERNAL_ERROR',
        'The request could not be completed.'
    );
});

$https = isset($_SERVER['HTTPS']) &&
    strtolower((string) $_SERVER['HTTPS']) !== 'off' &&
    (string) $_SERVER['HTTPS'] !== '';

$cookiePath = str_replace(
    '\\',
    '/',
    dirname($_SERVER['SCRIPT_NAME'] ?? '/')
);

if ($cookiePath === '/' || $cookiePath === '.') {
    $cookiePath = '/';
} else {
    $cookiePath = rtrim($cookiePath, '/') . '/';
}

session_name('rudolf_session');

session_set_cookie_params([
    'lifetime' => 0,
    'path' => $cookiePath,
    'secure' => $https,
    'httponly' => true,
    'samesite' => 'Lax'
]);

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');

if (!session_start()) {
    fail(
        503,
        'SESSION_UNAVAILABLE',
        'Your session could not be started.'
    );
}

// Expire authenticated sessions after 30 minutes without API activity.
if (
    isset($_SESSION['user_id'], $_SESSION['last_activity']) &&
    time() - (int) $_SESSION['last_activity'] > 1800
) {
    $_SESSION = [];
    session_regenerate_id(true);
}

if (isset($_SESSION['user_id'])) {
    $_SESSION['last_activity'] = time();
}

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function requireMethod(string $method): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== $method) {
        header('Allow: ' . $method);

        fail(
            405,
            'METHOD_NOT_ALLOWED',
            'This endpoint requires ' . $method . '.'
        );
    }
}

function requireCsrf(): void
{
    $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';

    if (
        !is_string($provided) ||
        !hash_equals($_SESSION['csrf_token'], $provided)
    ) {
        fail(
            403,
            'CSRF_REJECTED',
            'Refresh your session and try again.'
        );
    }
}

function readJson(): array
{
    $contentType = strtolower(
        trim(explode(
            ';',
            $_SERVER['CONTENT_TYPE'] ?? ''
        )[0])
    );

    if ($contentType !== 'application/json') {
        fail(
            415,
            'JSON_REQUIRED',
            'Send the request as application/json.'
        );
    }

    $limit = 1048576;
    $stream = fopen('php://input', 'rb');

    if ($stream === false) {
        fail(400, 'INVALID_BODY', 'The request body could not be read.');
    }

    $raw = stream_get_contents($stream, $limit + 1);
    fclose($stream);

    if ($raw === false || strlen($raw) > $limit) {
        fail(413, 'BODY_TOO_LARGE', 'The request body is too large.');
    }

    try {
        $decoded = json_decode(
            $raw,
            false,
            512,
            JSON_THROW_ON_ERROR
        );
    } catch (JsonException $error) {
        fail(400, 'MALFORMED_JSON', 'The request contains invalid JSON.');
    }

    if (!($decoded instanceof stdClass)) {
        fail(
            400,
            'INVALID_BODY',
            'The request body must be a JSON object.'
        );
    }

    return get_object_vars($decoded);
}

function requireFields(
    array $data,
    array $required,
    array $optional = []
): void {
    foreach ($required as $name) {
        if (!array_key_exists($name, $data)) {
            fail(
                422,
                'MISSING_FIELD',
                'A required field is missing: ' . $name . '.'
            );
        }
    }

    $allowed = array_merge($required, $optional);

    foreach (array_keys($data) as $name) {
        if (!in_array($name, $allowed, true)) {
            fail(
                422,
                'UNKNOWN_FIELD',
                'The request contains an unsupported field.'
            );
        }
    }
}

function database(): PDO
{
    static $connection = null;

    if ($connection instanceof PDO) {
        return $connection;
    }

    $local = [];
    $configPath = __DIR__ . '/config.local.php';

    if (is_file($configPath)) {
        $loaded = require $configPath;

        if (!is_array($loaded)) {
            fail(
                503,
                'CONFIGURATION_ERROR',
                'The application configuration is unavailable.'
            );
        }

        $local = $loaded;
    }

    $mapping = [
        'db_host' => 'PUZZLE_DB_HOST',
        'db_port' => 'PUZZLE_DB_PORT',
        'db_name' => 'PUZZLE_DB_NAME',
        'db_user' => 'PUZZLE_DB_USER',
        'db_pass' => 'PUZZLE_DB_PASS'
    ];

    $settings = [];

    foreach ($mapping as $key => $environmentName) {
        $environmentValue = getenv($environmentName);

        $settings[$key] = $environmentValue !== false
            ? $environmentValue
            : ($local[$key] ?? '');
    }

    if (
        $settings['db_host'] === '' ||
        $settings['db_name'] === '' ||
        $settings['db_user'] === ''
    ) {
        fail(
            503,
            'DATABASE_NOT_CONFIGURED',
            'The application database has not been configured.'
        );
    }

    $port = filter_var(
        $settings['db_port'],
        FILTER_VALIDATE_INT,
        [
            'options' => [
                'min_range' => 1,
                'max_range' => 65535
            ]
        ]
    );

    if ($port === false) {
        fail(
            503,
            'CONFIGURATION_ERROR',
            'The application configuration is unavailable.'
        );
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $settings['db_host'],
        $port,
        $settings['db_name']
    );

    $connection = new PDO(
        $dsn,
        (string) $settings['db_user'],
        (string) $settings['db_pass'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );

    // Keep stored timestamps and elapsed-time calculations in UTC.
    $connection->exec("SET time_zone = '+00:00'");

    return $connection;
}

function requireUser(): int
{
    if (!isset($_SESSION['user_id'])) {
        fail(
            401,
            'AUTHENTICATION_REQUIRED',
            'Sign in to continue.'
        );
    }

    return (int) $_SESSION['user_id'];
}

function currentUser(PDO $db, int $userId): array
{
    $statement = $db->prepare(
        'SELECT
            u.id,
            u.username,
            p.display_name,
            p.bio
         FROM rudolf_users u
         JOIN rudolf_profiles p ON p.user_id = u.id
         WHERE u.id = ?'
    );

    $statement->execute([$userId]);
    $user = $statement->fetch();

    if (!$user) {
        unset($_SESSION['user_id']);

        fail(
            401,
            'SESSION_INVALID',
            'Your account session is no longer valid. Sign in again.'
        );
    }

    $user['id'] = (int) $user['id'];

    return $user;
}