<?php
/* Rudolf | Jeremy Henry-Atohengbe | CSC 6370 */

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/puzzle_rules.php';

function socialPositiveId($value): int
{
    if (!is_int($value) || $value < 1) {
        fail(422, 'INVALID_ID', 'A positive integer ID is required.');
    }

    return $value;
}

function socialReject(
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

function socialChallenge(
    PDO $db,
    int $challengeId,
    int $userId,
    bool $lock = false
): ?array {
    $query = $db->prepare(
        'SELECT
            c.id,
            c.owner_id,
            c.recipient_id,
            c.status,
            c.board_state,
            c.moves,
            c.revision,
            c.started_at,
            c.finished_at,
            c.elapsed_ms,
            p.board_size,
            p.scene,
            p.difficulty,
            owner_profile.display_name AS owner_name,
            recipient_profile.display_name AS recipient_name
         FROM rudolf_shared_challenges c
         JOIN rudolf_puzzles p ON p.id = c.puzzle_id
         JOIN rudolf_profiles owner_profile
           ON owner_profile.user_id = c.owner_id
         JOIN rudolf_profiles recipient_profile
           ON recipient_profile.user_id = c.recipient_id
         WHERE c.id = ?
           AND (c.owner_id = ? OR c.recipient_id = ?)' .
        ($lock ? ' FOR UPDATE' : '')
    );

    $query->execute([$challengeId, $userId, $userId]);
    $row = $query->fetch();

    if (!$row) {
        return null;
    }

    return [
        'id' => (int) $row['id'],
        'ownerId' => (int) $row['owner_id'],
        'recipientId' => (int) $row['recipient_id'],
        'ownerName' => $row['owner_name'],
        'recipientName' => $row['recipient_name'],
        'status' => $row['status'],
        'board' => json_decode(
            $row['board_state'],
            true,
            512,
            JSON_THROW_ON_ERROR
        ),
        'moves' => (int) $row['moves'],
        'revision' => (int) $row['revision'],
        'size' => (int) $row['board_size'],
        'scene' => $row['scene'],
        'difficulty' => $row['difficulty'],
        'startedAt' => $row['started_at'],
        'finishedAt' => $row['finished_at'],
        'elapsedMs' => $row['elapsed_ms'] === null
            ? null
            : (int) $row['elapsed_ms'],
        'serverTimeMs' => (int) floor(microtime(true) * 1000),
        'timestampZone' => 'UTC'
    ];
}

function socialOverview(PDO $db, int $userId): array
{
    $friendsQuery = $db->prepare(
        'SELECT
            f.id,
            f.requester_id,
            f.status,
            u.id AS other_id,
            u.username,
            p.display_name
         FROM rudolf_friendships f
         JOIN rudolf_users u
           ON u.id = CASE
               WHEN f.user_low = ? THEN f.user_high
               ELSE f.user_low
           END
         JOIN rudolf_profiles p ON p.user_id = u.id
         WHERE f.user_low = ? OR f.user_high = ?
         ORDER BY f.id DESC'
    );

    $friendsQuery->execute([$userId, $userId, $userId]);
    $friends = [];

    foreach ($friendsQuery->fetchAll() as $row) {
        $friends[] = [
            'id' => (int) $row['id'],
            'userId' => (int) $row['other_id'],
            'username' => $row['username'],
            'displayName' => $row['display_name'],
            'status' => $row['status'],
            'incoming' => (int) $row['requester_id'] !== $userId
        ];
    }

    $challengesQuery = $db->prepare(
        'SELECT
            c.id,
            c.owner_id,
            c.recipient_id,
            c.status,
            c.moves,
            c.revision,
            p.board_size,
            p.scene,
            p.difficulty,
            op.display_name AS owner_name,
            rp.display_name AS recipient_name
         FROM rudolf_shared_challenges c
         JOIN rudolf_puzzles p ON p.id = c.puzzle_id
         JOIN rudolf_profiles op ON op.user_id = c.owner_id
         JOIN rudolf_profiles rp ON rp.user_id = c.recipient_id
         WHERE c.owner_id = ? OR c.recipient_id = ?
         ORDER BY c.id DESC
         LIMIT 50'
    );

    $challengesQuery->execute([$userId, $userId]);
    $challenges = [];

    foreach ($challengesQuery->fetchAll() as $row) {
        $challenges[] = [
            'id' => (int) $row['id'],
            'ownerId' => (int) $row['owner_id'],
            'recipientId' => (int) $row['recipient_id'],
            'ownerName' => $row['owner_name'],
            'recipientName' => $row['recipient_name'],
            'status' => $row['status'],
            'moves' => (int) $row['moves'],
            'revision' => (int) $row['revision'],
            'size' => (int) $row['board_size'],
            'scene' => $row['scene'],
            'difficulty' => $row['difficulty']
        ];
    }

    return [
        'friends' => $friends,
        'challenges' => $challenges,
        'challengeLimit' => 50
    ];
}

$userId = requireUser();
$action = $_GET['action'] ?? 'list';

if (
    !is_string($action) ||
    !in_array(
        $action,
        ['list', 'challenge', 'request', 'accept', 'share', 'join', 'move'],
        true
    )
) {
    fail(404, 'UNKNOWN_ACTION', 'The social action was not found.');
}

if ($action === 'list') {
    requireMethod('GET');

    $db = database();
    $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $db->beginTransaction();

    try {
        $overview = socialOverview($db, $userId);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }

        throw $error;
    }

    succeed($overview);
}

if ($action === 'challenge') {
    requireMethod('GET');

    $rawId = $_GET['id'] ?? '';

    if (
        !is_string($rawId) ||
        !preg_match('/\A[1-9][0-9]*\z/D', $rawId)
    ) {
        fail(422, 'INVALID_ID', 'A positive challenge ID is required.');
    }

    $challengeId = filter_var(
        $rawId,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($challengeId === false) {
        fail(422, 'INVALID_ID', 'The challenge ID is out of range.');
    }

    $challenge = socialChallenge(database(), $challengeId, $userId);

    if (!$challenge) {
        fail(
            404,
            'CHALLENGE_NOT_FOUND',
            'The shared challenge was not found for your account.'
        );
    }

    succeed(['challenge' => $challenge]);
}

requireMethod('POST');
requireCsrf();

$data = readJson();

if ($action === 'request') {
    requireFields($data, ['username']);

    if (
        !is_string($data['username']) ||
        !preg_match('/\A[A-Za-z0-9_]{3,30}\z/D', $data['username'])
    ) {
        fail(422, 'INVALID_USERNAME', 'Enter a valid username.');
    }

    $db = database();

    $targetQuery = $db->prepare(
        'SELECT id FROM rudolf_users WHERE username = ?'
    );

    $targetQuery->execute([strtolower($data['username'])]);
    $targetId = $targetQuery->fetchColumn();

    if ($targetId === false || (int) $targetId === $userId) {
        fail(
            422,
            'INVALID_FRIEND',
            'Choose another registered account.'
        );
    }

    $targetId = (int) $targetId;

    try {
        $insert = $db->prepare(
            'INSERT INTO rudolf_friendships (
                user_low,
                user_high,
                requester_id
             ) VALUES (?, ?, ?)'
        );

        $insert->execute([
            min($userId, $targetId),
            max($userId, $targetId),
            $userId
        ]);
    } catch (PDOException $error) {
        if (
            isset($error->errorInfo[1]) &&
            (int) $error->errorInfo[1] === 1062
        ) {
            fail(
                409,
                'FRIENDSHIP_EXISTS',
                'A friendship or pending request already exists.'
            );
        }

        throw $error;
    }

    succeed(['message' => 'Friend request sent.'], 201);
}

if ($action === 'accept') {
    requireFields($data, ['friendshipId']);
    $friendshipId = socialPositiveId($data['friendshipId']);

    $db = database();

    $accept = $db->prepare(
        'UPDATE rudolf_friendships
         SET status = \'accepted\',
             accepted_at = UTC_TIMESTAMP()
         WHERE id = ?
           AND status = \'pending\'
           AND requester_id <> ?
           AND (user_low = ? OR user_high = ?)'
    );

    $accept->execute([
        $friendshipId,
        $userId,
        $userId,
        $userId
    ]);

    if ($accept->rowCount() !== 1) {
        fail(
            409,
            'REQUEST_NOT_ACCEPTABLE',
            'This request cannot be accepted by your account.'
        );
    }

    succeed(['message' => 'Friend request accepted.']);
}

if ($action === 'share') {
    requireFields($data, ['friendId', 'size', 'scene', 'difficulty']);

    $friendId = socialPositiveId($data['friendId']);

    if (
        !is_int($data['size']) ||
        !in_array($data['size'], rudolfSizes(), true) ||
        !is_string($data['scene']) ||
        !in_array($data['scene'], ['forest', 'stables', 'sky'], true) ||
        !is_string($data['difficulty']) ||
        !in_array($data['difficulty'], ['easy', 'normal', 'hard'], true)
    ) {
        fail(
            422,
            'INVALID_CHALLENGE',
            'Choose valid size, scene, and difficulty settings.'
        );
    }

    $db = database();
    $db->beginTransaction();

    try {
        $friendQuery = $db->prepare(
            'SELECT id
             FROM rudolf_friendships
             WHERE user_low = ?
               AND user_high = ?
               AND status = \'accepted\'
             FOR UPDATE'
        );

        $friendQuery->execute([
            min($userId, $friendId),
            max($userId, $friendId)
        ]);

        if ($friendId === $userId || !$friendQuery->fetch()) {
            socialReject(
                $db,
                403,
                'FRIENDSHIP_REQUIRED',
                'Accept a friendship before sharing a challenge.'
            );
        }

        $generated = rudolfGeneratePuzzle(
            $data['size'],
            $data['difficulty']
        );

        $puzzleQuery = $db->prepare(
            'INSERT INTO rudolf_puzzles (
                board_size,
                scene,
                difficulty,
                difficulty_rating,
                starting_board,
                solution_path
             ) VALUES (?, ?, ?, ?, ?, ?)'
        );

        $puzzleQuery->execute([
            $data['size'],
            $data['scene'],
            $data['difficulty'],
            $generated['rating'],
            json_encode($generated['board'], JSON_THROW_ON_ERROR),
            json_encode($generated['solution'], JSON_THROW_ON_ERROR)
        ]);

        $puzzleId = (int) $db->lastInsertId();

        $share = $db->prepare(
            'INSERT INTO rudolf_shared_challenges (
                owner_id,
                recipient_id,
                puzzle_id,
                board_state,
                move_history
             ) VALUES (?, ?, ?, ?, \'[]\')'
        );

        $share->execute([
            $userId,
            $friendId,
            $puzzleId,
            json_encode($generated['board'], JSON_THROW_ON_ERROR)
        ]);

        $challengeId = (int) $db->lastInsertId();

        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }

        throw $error;
    }

    succeed([
        'message' => 'Collaborative challenge shared.',
        'challengeId' => $challengeId
    ], 201);
}

$required = $action === 'join'
    ? ['challengeId', 'revision']
    : ['challengeId', 'revision', 'tiles'];

requireFields($data, $required);

$challengeId = socialPositiveId($data['challengeId']);
$revision = socialPositiveId($data['revision']);

if ($action === 'move') {
    if (
        !is_array($data['tiles']) ||
        count($data['tiles']) < 1 ||
        count($data['tiles']) > 100 ||
        array_keys($data['tiles']) !== range(0, count($data['tiles']) - 1)
    ) {
        fail(422, 'INVALID_MOVES', 'Submit 1 to 100 tile slides.');
    }

    foreach ($data['tiles'] as $tile) {
        if (!is_int($tile) || $tile < 1 || $tile > 99) {
            fail(422, 'INVALID_MOVES', 'Tile numbers must be integers.');
        }
    }
}

$db = database();
$db->beginTransaction();

try {
    $challenge = socialChallenge(
        $db,
        $challengeId,
        $userId,
        true
    );

    if (!$challenge) {
        socialReject(
            $db,
            404,
            'CHALLENGE_NOT_FOUND',
            'The shared challenge was not found for your account.'
        );
    }

    if ($challenge['revision'] !== $revision) {
        socialReject(
            $db,
            409,
            'STALE_REVISION',
            'Another player changed this challenge. Reload its current state.'
        );
    }

    if ($action === 'join') {
        if (
            $challenge['recipientId'] !== $userId ||
            $challenge['status'] !== 'invited'
        ) {
            socialReject(
                $db,
                403,
                'JOIN_NOT_ALLOWED',
                'Only the invited recipient can start this challenge.'
            );
        }

        $join = $db->prepare(
            'UPDATE rudolf_shared_challenges
             SET status = \'playing\',
                 started_at = UTC_TIMESTAMP(3),
                 revision = revision + 1
             WHERE id = ?'
        );

        $join->execute([$challengeId]);
    } else {
        if ($challenge['status'] !== 'playing') {
            socialReject(
                $db,
                409,
                'CHALLENGE_NOT_PLAYING',
                'This challenge is not accepting moves.'
            );
        }

        $historyQuery = $db->prepare(
            'SELECT move_history
             FROM rudolf_shared_challenges
             WHERE id = ?'
        );

        $historyQuery->execute([$challengeId]);

        $history = json_decode(
            (string) $historyQuery->fetchColumn(),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        if (count($history) + count($data['tiles']) > 100000) {
            socialReject(
                $db,
                422,
                'MOVE_LIMIT',
                'This challenge has reached its move-history limit.'
            );
        }

        try {
            $nextBoard = rudolfReplay(
                $challenge['board'],
                $challenge['size'],
                $data['tiles']
            );
        } catch (InvalidArgumentException $error) {
            socialReject(
                $db,
                422,
                'ILLEGAL_MOVE',
                'The submitted slides are not legal for the shared board.'
            );
        }

        $update = $db->prepare(
            'UPDATE rudolf_shared_challenges
             SET board_state = ?,
                 move_history = ?,
                 moves = moves + ?,
                 revision = revision + 1
             WHERE id = ?'
        );

        $update->execute([
            json_encode($nextBoard, JSON_THROW_ON_ERROR),
            json_encode(
                array_merge($history, $data['tiles']),
                JSON_THROW_ON_ERROR
            ),
            count($data['tiles']),
            $challengeId
        ]);

        if (rudolfIsSolved($nextBoard, $challenge['size'])) {
            $finish = $db->prepare(
                'UPDATE rudolf_shared_challenges
                 SET status = \'completed\',
                     finished_at = UTC_TIMESTAMP(3),
                     elapsed_ms = GREATEST(
                         0,
                         TIMESTAMPDIFF(
                             MICROSECOND,
                             started_at,
                             UTC_TIMESTAMP(3)
                         ) DIV 1000
                     )
                 WHERE id = ?'
            );

            $finish->execute([$challengeId]);

            $analytics = $db->prepare(
                'INSERT INTO rudolf_analytics (
                    user_id,
                    event_name,
                    event_data
                 ) VALUES (?, ?, ?)'
            );

            $eventData = json_encode([
                'challengeId' => $challengeId,
                'size' => $challenge['size'],
                'scene' => $challenge['scene'],
                'difficulty' => $challenge['difficulty'],
                'moves' => $challenge['moves'] + count($data['tiles'])
            ], JSON_THROW_ON_ERROR);

            foreach ([
                $challenge['ownerId'],
                $challenge['recipientId']
            ] as $participantId) {
                $analytics->execute([
                    $participantId,
                    'collaborative_completion',
                    $eventData
                ]);
            }
        }
    }

    $snapshot = socialChallenge($db, $challengeId, $userId);

    $db->commit();
} catch (Throwable $error) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }

    throw $error;
}

succeed([
    'challenge' => $snapshot,
    'message' => $action === 'join'
        ? 'Collaborative challenge started.'
        : 'Shared move saved.'
]);