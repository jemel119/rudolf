<?php
/* Rudolf | Jeremy Henry-Atohengbe | CSC 6370 */

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

function giftDefinitions(): array
{
    return [
        'first_finish' => [
            'name' => 'First Delivery',
            'description' => 'Complete one competitive puzzle.'
        ],
        'three_finishes' => [
            'name' => 'Reliable Reindeer',
            'description' => 'Complete three competitive puzzles.'
        ],
        'scene_explorer' => [
            'name' => 'Winter Explorer',
            'description' => 'Complete a competitive puzzle in all three scenes.'
        ]
    ];
}

function profileReject(
    PDO $db,
    int $status,
    string $code,
    string $message
): void {
    if ($db->inTransaction()) {
        $db->rollBack();
    }

    fail($status, $code, $message);
}

function profileStatistics(PDO $db, int $userId): array
{
    $query = $db->prepare(
        'SELECT
            COUNT(*) AS completions,
            COUNT(DISTINCT scene) AS scenes
         FROM rudolf_results
         WHERE user_id = ?'
    );

    $query->execute([$userId]);
    $row = $query->fetch();

    return [
        'completions' => (int) $row['completions'],
        'scenes' => (int) $row['scenes']
    ];
}

function profileSnapshot(PDO $db, int $userId): array
{
    $preferencesQuery = $db->prepare(
        'SELECT
            p.theme,
            p.scene,
            p.board_size,
            p.music_enabled,
            a.transition_mode,
            a.palette,
            a.revision
         FROM rudolf_preferences p
         LEFT JOIN rudolf_appearance a ON a.user_id = p.user_id
         WHERE p.user_id = ?'
    );

    $preferencesQuery->execute([$userId]);
    $row = $preferencesQuery->fetch();

    if (!$row) {
        fail(404, 'PROFILE_NOT_FOUND', 'Your preferences were not found.');
    }

    $settings = [
        'theme' => $row['theme'],
        'scene' => $row['scene'],
        'size' => (int) $row['board_size'],
        'musicEnabled' => (bool) $row['music_enabled'],
        'transitionMode' => $row['transition_mode'] ?? 'manual',
        'palette' => $row['palette'] ?? 'evergreen',
        'revision' => $row['revision'] === null
            ? 0
            : (int) $row['revision']
    ];

    $latestQuery = $db->prepare(
        'SELECT id, elapsed_ms, board_size, assisted
         FROM rudolf_results
         WHERE user_id = ?
         ORDER BY id DESC
         LIMIT 1'
    );

    $latestQuery->execute([$userId]);
    $latest = $latestQuery->fetch();

    $effective = [
        'theme' => $settings['theme'],
        'scene' => $settings['scene'],
        'palette' => $settings['palette'],
        'reason' => 'Manual customization takes precedence.',
        'resultId' => null
    ];

    if ($settings['transitionMode'] === 'performance') {
        if ($latest) {
            // Cosmetic rule only. This is not a skill or prediction model.
            // Scale the threshold by tile count.
            $threshold = (int) $latest['board_size'] *
                (int) $latest['board_size'] * 7500;

            $quick = (int) $latest['elapsed_ms'] <= $threshold;

            $effective['theme'] = $quick ? 'night' : 'day';
            $effective['scene'] = $quick ? 'sky' : 'forest';
            $effective['resultId'] = (int) $latest['id'];
            $effective['reason'] =
                'Performance mode uses your latest accepted result. ' .
                'At or below 7.5 seconds per board cell selects ' .
                'Christmas Eve Sky at night; otherwise Snowy Forest by day. ' .
                'Your chosen palette remains unchanged.';
        } else {
            $effective['reason'] =
                'No accepted results yet. Your saved theme and scene apply.';
        }
    }

    $stats = profileStatistics($db, $userId);

    $earnedQuery = $db->prepare(
        'SELECT achievement_code, earned_at
         FROM rudolf_achievements
         WHERE user_id = ?'
    );

    $earnedQuery->execute([$userId]);
    $earned = [];

    foreach ($earnedQuery->fetchAll() as $achievement) {
        $earned[$achievement['achievement_code']] =
            $achievement['earned_at'];
    }

    $eligibility = [
        'first_finish' => $stats['completions'] >= 1,
        'three_finishes' => $stats['completions'] >= 3,
        'scene_explorer' => $stats['scenes'] >= 3
    ];

    $gifts = [];

    foreach (giftDefinitions() as $code => $definition) {
        $gifts[] = [
            'code' => $code,
            'name' => $definition['name'],
            'description' => $definition['description'],
            'eligible' => $eligibility[$code],
            'earnedAt' => $earned[$code] ?? null
        ];
    }

    $inboxQuery = $db->prepare(
        'SELECT
            s.id,
            s.owner_id,
            p.display_name,
            s.achievement_code,
            s.shared_at,
            a.earned_at AS owner_earned_at,
            own.earned_at AS viewer_earned_at
         FROM rudolf_gift_shares s
         JOIN rudolf_profiles p ON p.user_id = s.owner_id
         JOIN rudolf_achievements a
           ON a.user_id = s.owner_id
          AND a.achievement_code = s.achievement_code
         LEFT JOIN rudolf_achievements own
           ON own.user_id = s.recipient_id
          AND own.achievement_code = s.achievement_code
         WHERE s.recipient_id = ?
         ORDER BY s.id DESC
         LIMIT 50'
    );

    $inboxQuery->execute([$userId]);
    $inbox = [];
    $definitions = giftDefinitions();

    foreach ($inboxQuery->fetchAll() as $share) {
        $code = $share['achievement_code'];

        $inbox[] = [
            'shareId' => (int) $share['id'],
            'ownerId' => (int) $share['owner_id'],
            'ownerName' => $share['display_name'],
            'code' => $code,
            'name' => $definitions[$code]['name'] ?? $code,
            'sharedAt' => $share['shared_at'],
            'ownerEarnedAt' => $share['owner_earned_at'],
            'viewerEarnedAt' => $share['viewer_earned_at']
        ];
    }

    return [
        'settings' => $settings,
        'effective' => $effective,
        'statistics' => $stats,
        'gifts' => $gifts,
        'inbox' => $inbox,
        'inboxLimit' => 50,
        'timestampZone' => 'UTC'
    ];
}

$userId = requireUser();
$action = $_GET['action'] ?? 'get';

if (
    !is_string($action) ||
    !in_array($action, ['get', 'save', 'claim', 'share'], true)
) {
    fail(404, 'UNKNOWN_ACTION', 'The profile action was not found.');
}

if ($action === 'get') {
    requireMethod('GET');

    $db = database();
    $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $db->beginTransaction();

    try {
        $snapshot = profileSnapshot($db, $userId);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }

        throw $error;
    }

    succeed(['profile' => $snapshot]);
}

requireMethod('POST');
requireCsrf();

$data = readJson();

if ($action === 'save') {
    requireFields(
        $data,
        ['theme', 'scene', 'size', 'transitionMode', 'palette', 'revision']
    );

    $choices = [
        'theme' => ['day', 'night'],
        'scene' => ['forest', 'stables', 'sky'],
        'transitionMode' => ['manual', 'performance'],
        'palette' => ['evergreen', 'cranberry', 'gold']
    ];

    foreach ($choices as $field => $allowed) {
        if (
            !is_string($data[$field]) ||
            !in_array($data[$field], $allowed, true)
        ) {
            fail(422, 'INVALID_SETTING', 'Choose a valid ' . $field . '.');
        }
    }

    if (
        !is_int($data['size']) ||
        !in_array($data['size'], [3, 4, 6, 8, 10], true) ||
        !is_int($data['revision']) ||
        $data['revision'] < 0
    ) {
        fail(422, 'INVALID_SETTING', 'Invalid size or revision.');
    }
} elseif ($action === 'claim') {
    requireFields($data, ['code']);

    if (
        !is_string($data['code']) ||
        !array_key_exists($data['code'], giftDefinitions())
    ) {
        fail(422, 'INVALID_GIFT', 'Choose a valid gift.');
    }
} else {
    requireFields($data, ['code', 'recipient']);

    if (
        !is_string($data['code']) ||
        !array_key_exists($data['code'], giftDefinitions()) ||
        !is_string($data['recipient']) ||
        !preg_match('/\A[A-Za-z0-9_]{3,30}\z/D', $data['recipient'])
    ) {
        fail(422, 'INVALID_SHARE', 'Choose a gift and a valid username.');
    }
}

$db = database();
$db->beginTransaction();

try {
    // Serialize this user's customization, claims, and shares.
    $lock = $db->prepare(
        'SELECT id FROM rudolf_users WHERE id = ? FOR UPDATE'
    );
    $lock->execute([$userId]);

    if ($action === 'save') {
        $revisionQuery = $db->prepare(
            'SELECT revision
             FROM rudolf_appearance
             WHERE user_id = ?
             FOR UPDATE'
        );

        $revisionQuery->execute([$userId]);
        $storedRevision = $revisionQuery->fetchColumn();
        $currentRevision = $storedRevision === false
            ? 0
            : (int) $storedRevision;

        if ($currentRevision !== $data['revision']) {
            profileReject(
                $db,
                409,
                'STALE_CUSTOMIZATION',
                'Customization changed in another tab. Reload before saving.'
            );
        }

        $preferencesUpdate = $db->prepare(
            'UPDATE rudolf_preferences
             SET theme = ?, scene = ?, board_size = ?
             WHERE user_id = ?'
        );

        $preferencesUpdate->execute([
            $data['theme'],
            $data['scene'],
            $data['size'],
            $userId
        ]);

        $appearanceUpdate = $db->prepare(
            'INSERT INTO rudolf_appearance (
                user_id,
                transition_mode,
                palette,
                revision
             ) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                transition_mode = VALUES(transition_mode),
                palette = VALUES(palette),
                revision = VALUES(revision)'
        );

        $appearanceUpdate->execute([
            $userId,
            $data['transitionMode'],
            $data['palette'],
            $currentRevision + 1
        ]);

        $message = 'Customization saved.';
    } elseif ($action === 'claim') {
        $ownedQuery = $db->prepare(
            'SELECT achievement_code
             FROM rudolf_achievements
             WHERE user_id = ? AND achievement_code = ?'
        );

        $ownedQuery->execute([$userId, $data['code']]);

        if ($ownedQuery->fetch()) {
            profileReject(
                $db,
                409,
                'GIFT_ALREADY_EARNED',
                'This gift is already recorded.'
            );
        }

        $stats = profileStatistics($db, $userId);

        $eligible = [
            'first_finish' => $stats['completions'] >= 1,
            'three_finishes' => $stats['completions'] >= 3,
            'scene_explorer' => $stats['scenes'] >= 3
        ];

        if (!$eligible[$data['code']]) {
            profileReject(
                $db,
                403,
                'GIFT_NOT_EARNED',
                'Your accepted results do not yet qualify for this gift.'
            );
        }

        $insert = $db->prepare(
            'INSERT INTO rudolf_achievements
                (user_id, achievement_code)
             VALUES (?, ?)'
        );

        $insert->execute([$userId, $data['code']]);
        $message = 'Achievement gift recorded.';
    } else {
        $ownedQuery = $db->prepare(
            'SELECT achievement_code
             FROM rudolf_achievements
             WHERE user_id = ? AND achievement_code = ?'
        );

        $ownedQuery->execute([$userId, $data['code']]);

        if (!$ownedQuery->fetch()) {
            profileReject(
                $db,
                403,
                'GIFT_NOT_OWNED',
                'You can only share a gift you have earned.'
            );
        }

        $recipientQuery = $db->prepare(
            'SELECT id FROM rudolf_users WHERE username = ?'
        );

        $recipientQuery->execute([strtolower($data['recipient'])]);
        $recipientId = $recipientQuery->fetchColumn();

        if ($recipientId === false || (int) $recipientId === $userId) {
            profileReject(
                $db,
                422,
                'INVALID_RECIPIENT',
                'Choose another registered account.'
            );
        }

        $existingQuery = $db->prepare(
            'SELECT id FROM rudolf_gift_shares
             WHERE owner_id = ?
               AND recipient_id = ?
               AND achievement_code = ?'
        );

        $existingQuery->execute([
            $userId,
            $recipientId,
            $data['code']
        ]);

        if ($existingQuery->fetch()) {
            profileReject(
                $db,
                409,
                'ALREADY_SHARED',
                'This gift was already shared with that account.'
            );
        }

        $insert = $db->prepare(
            'INSERT INTO rudolf_gift_shares
                (owner_id, recipient_id, achievement_code)
             VALUES (?, ?, ?)'
        );

        $insert->execute([
            $userId,
            $recipientId,
            $data['code']
        ]);

        $message = 'Gift shared. The recipient can compare it in their cabin.';
    }

    $db->commit();
} catch (Throwable $error) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }

    throw $error;
}

succeed(['message' => $message]);