<?php
/* Rudolf: Jeremy Henry-Atohengbe; CSC 6370 */

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

function validateUsername($value): string
{
    if (
        !is_string($value) ||
        !preg_match('/\A[A-Za-z0-9_]{3,30}\z/D', $value)
    ) {
        fail(
            422,
            'INVALID_USERNAME',
            'Use 3–30 letters, numbers, or underscores for your username.'
        );
    }

    // Store one normalized spelling so capitalization cannot create duplicates.
    return strtolower($value);
}

function validatePassword($value, bool $registering): string
{
    if (
        !is_string($value) ||
        strlen($value) > 72 ||
        strpos($value, "\0") !== false ||
        strlen($value) < ($registering ? 12 : 1)
    ) {
        fail(
            422,
            'INVALID_PASSWORD',
            $registering
                ? 'Use a password between 12 and 72 bytes.'
                : 'Enter a valid password.'
        );
    }

    return $value;
}

function establishLogin(int $userId): void
{
    $_SESSION = [];

    if (!session_regenerate_id(true)) {
        fail(
            503,
            'SESSION_UNAVAILABLE',
            'Your sign-in session could not be established.'
        );
    }

    $_SESSION['user_id'] = $userId;
    $_SESSION['last_activity'] = time();
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function reserveLoginAttempt(PDO $db, string $username): void
{
    // Username and source address identify the limited attempt window.
    // The raw address is not stored.
    $key = hash(
        'sha256',
        $username . '|' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown')
    );

    $db->beginTransaction();

    try {
        $insert = $db->prepare(
            'INSERT IGNORE INTO rudolf_login_attempts
                (attempt_key, failures, window_started_at)
             VALUES (?, 0, UTC_TIMESTAMP())'
        );
        $insert->execute([$key]);

        $select = $db->prepare(
            'SELECT
                failures,
                TIMESTAMPDIFF(
                    SECOND,
                    window_started_at,
                    UTC_TIMESTAMP()
                ) AS age_seconds
             FROM rudolf_login_attempts
             WHERE attempt_key = ?
             FOR UPDATE'
        );
        $select->execute([$key]);
        $attempt = $select->fetch();

        if ((int) $attempt['age_seconds'] >= 900) {
            $reset = $db->prepare(
                'UPDATE rudolf_login_attempts
                 SET failures = 0,
                     window_started_at = UTC_TIMESTAMP()
                 WHERE attempt_key = ?'
            );
            $reset->execute([$key]);
            $attempt['failures'] = 0;
        }

        if ((int) $attempt['failures'] >= 10) {
            $db->commit();
            header('Retry-After: 900');

            fail(
                429,
                'LOGIN_RATE_LIMIT',
                'Too many sign-in attempts. Try again in 15 minutes.'
            );
        }

        $update = $db->prepare(
            'UPDATE rudolf_login_attempts
             SET failures = failures + 1
             WHERE attempt_key = ?'
        );
        $update->execute([$key]);

        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }

        throw $error;
    }
}

$action = $_GET['action'] ?? 'session';

if (!is_string($action)) {
    fail(400, 'INVALID_ACTION', 'Choose a valid authentication action.');
}

if ($action === 'session') {
    requireMethod('GET');

    $user = null;

    if (isset($_SESSION['user_id'])) {
        $user = currentUser(
            database(),
            (int) $_SESSION['user_id']
        );
    }

    succeed([
        'user' => $user,
        'csrfToken' => $_SESSION['csrf_token']
    ]);
}

if (!in_array($action, ['register', 'login', 'logout'], true)) {
    fail(404, 'UNKNOWN_ACTION', 'The authentication action was not found.');
}

requireMethod('POST');
requireCsrf();

$data = readJson();

if ($action === 'logout') {
    requireFields($data, []);

    $_SESSION = [];
    session_regenerate_id(true);
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    succeed([
        'user' => null,
        'csrfToken' => $_SESSION['csrf_token']
    ]);
}

if ($action === 'register') {
    requireFields(
        $data,
        ['username', 'password', 'displayName']
    );
} else {
    requireFields(
        $data,
        ['username', 'password']
    );
}

$username = validateUsername($data['username']);
$password = validatePassword(
    $data['password'],
    $action === 'register'
);

$db = database();

if ($action === 'register') {
    if (
        !is_string($data['displayName']) ||
        !mb_check_encoding($data['displayName'], 'UTF-8')
    ) {
        fail(
            422,
            'INVALID_DISPLAY_NAME',
            'Enter a valid display name.'
        );
    }

    $displayName = trim($data['displayName']);

    if (
        mb_strlen($displayName, 'UTF-8') < 1 ||
        mb_strlen($displayName, 'UTF-8') > 60 ||
        preg_match('/[\x00-\x1F\x7F]/u', $displayName)
    ) {
        fail(
            422,
            'INVALID_DISPLAY_NAME',
            'Use a display name between 1 and 60 characters without control characters.'
        );
    }

    $passwordHash = password_hash(
        $password,
        PASSWORD_BCRYPT,
        ['cost' => 12]
    );

    if ($passwordHash === false) {
        throw new RuntimeException('Password hashing failed.');
    }

    $db->beginTransaction();

    try {
        $insertUser = $db->prepare(
            'INSERT INTO rudolf_users
                (username, password_hash)
             VALUES (?, ?)'
        );
        $insertUser->execute([$username, $passwordHash]);

        $userId = (int) $db->lastInsertId();

        $insertProfile = $db->prepare(
            'INSERT INTO rudolf_profiles
                (user_id, display_name)
             VALUES (?, ?)'
        );
        $insertProfile->execute([$userId, $displayName]);

        $insertPreferences = $db->prepare(
            'INSERT INTO rudolf_preferences (user_id)
             VALUES (?)'
        );
        $insertPreferences->execute([$userId]);

        $db->commit();
    } catch (PDOException $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }

        if (
            isset($error->errorInfo[1]) &&
            (int) $error->errorInfo[1] === 1062
        ) {
            fail(
                409,
                'USERNAME_TAKEN',
                'That username is already registered.'
            );
        }

        throw $error;
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }

        throw $error;
    }

    establishLogin($userId);

    succeed([
        'user' => currentUser($db, $userId),
        'csrfToken' => $_SESSION['csrf_token']
    ], 201);
}

reserveLoginAttempt($db, $username);

$statement = $db->prepare(
    'SELECT id, password_hash
     FROM rudolf_users
     WHERE username = ?'
);
$statement->execute([$username]);
$account = $statement->fetch();

// Use a valid dummy hash to perform password verification for unknown users too.
$hash = $account
    ? $account['password_hash']
    : '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi';

$verified = password_verify($password, $hash);

if (!$account || !$verified) {
    fail(
        401,
        'INVALID_CREDENTIALS',
        'The username or password is incorrect.'
    );
}

$userId = (int) $account['id'];

if (password_needs_rehash(
    $account['password_hash'],
    PASSWORD_BCRYPT,
    ['cost' => 12]
)) {
    $newHash = password_hash(
        $password,
        PASSWORD_BCRYPT,
        ['cost' => 12]
    );

    if ($newHash === false) {
        throw new RuntimeException('Password hashing failed.');
    }

    $update = $db->prepare(
        'UPDATE rudolf_users
         SET password_hash = ?
         WHERE id = ?'
    );
    $update->execute([$newHash, $userId]);
}

establishLogin($userId);

succeed([
    'user' => currentUser($db, $userId),
    'csrfToken' => $_SESSION['csrf_token']
]);