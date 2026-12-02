<?php
/* Rudolf | Jeremy Henry-Atohengbe | CSC 6370 */

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/puzzle_rules.php';

function gamePositiveInteger($value, string $field): int
{
    if (!is_int($value) || $value < 1) {
        fail(
            422,
            'INVALID_FIELD',
            $field . ' must be a positive integer.'
        );
    }

    return $value;
}

function gameReject(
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

function gameSnapshot(PDO $db, int $sessionId, int $userId): array
{
    // One query returns the session and its accepted result together.
    $query = $db->prepare(
        'SELECT
            gs.id,
            gs.match_id,
            gs.status,
            gs.board_state,
            gs.moves,
            gs.assisted,
            gs.revision,
            gs.started_at,
            gs.elapsed_ms,
            p.board_size,
            p.scene,
            p.difficulty,
            r.id AS result_id,
            r.moves AS result_moves,
            r.elapsed_ms AS result_elapsed_ms
         FROM rudolf_game_sessions gs
         JOIN rudolf_puzzles p ON p.id = gs.puzzle_id
         LEFT JOIN rudolf_results r ON r.session_id = gs.id
         WHERE gs.id = ? AND gs.user_id = ?'
    );

    $query->execute([$sessionId, $userId]);
    $row = $query->fetch();

    if (!$row) {
        fail(
            404,
            'SESSION_NOT_FOUND',
            'The game session was not found for your account.'
        );
    }

    return [
        'id' => (int) $row['id'],
        'matchId' => $row['match_id'] === null
            ? null
            : (int) $row['match_id'],
        'status' => $row['status'],
        'board' => json_decode(
            $row['board_state'],
            true,
            512,
            JSON_THROW_ON_ERROR
        ),
        'size' => (int) $row['board_size'],
        'scene' => $row['scene'],
        'difficulty' => $row['difficulty'],
        'moves' => (int) $row['moves'],
        'assisted' => (bool) $row['assisted'],
        'revision' => (int) $row['revision'],
        'startedAt' => $row['started_at'],
        'timestampZone' => 'UTC',
        'elapsedMs' => $row['elapsed_ms'] === null
            ? null
            : (int) $row['elapsed_ms'],
        'result' => $row['result_id'] === null
            ? null
            : [
                'id' => (int) $row['result_id'],
                'moves' => (int) $row['result_moves'],
                'elapsedMs' => (int) $row['result_elapsed_ms']
            ]
    ];
}

$userId = requireUser();
$action = $_GET['action'] ?? 'get';

if (
    !is_string($action) ||
    !in_array($action, ['get', 'move'], true)
) {
    fail(404, 'UNKNOWN_ACTION', 'The game action was not found.');
}

if ($action === 'get') {
    requireMethod('GET');

    $rawId = $_GET['id'] ?? '';

    if (
        !is_string($rawId) ||
        !preg_match('/\A[1-9][0-9]*\z/D', $rawId)
    ) {
        fail(422, 'INVALID_ID', 'A positive session ID is required.');
    }

    $sessionId = filter_var(
        $rawId,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($sessionId === false) {
        fail(422, 'INVALID_ID', 'The session ID is out of range.');
    }

    succeed([
        'session' => gameSnapshot(database(), $sessionId, $userId)
    ]);
}

requireMethod('POST');
requireCsrf();

$data = readJson();
requireFields($data, ['sessionId', 'revision', 'tiles']);

$sessionId = gamePositiveInteger($data['sessionId'], 'sessionId');
$revision = gamePositiveInteger($data['revision'], 'revision');

if (
    !is_array($data['tiles']) ||
    count($data['tiles']) < 1 ||
    count($data['tiles']) > 100 ||
    array_keys($data['tiles']) !== range(0, count($data['tiles']) - 1)
) {
    fail(
        422,
        'INVALID_MOVES',
        'Submit a list containing between 1 and 100 tile slides.'
    );
}

foreach ($data['tiles'] as $tile) {
    if (!is_int($tile) || $tile < 1 || $tile > 99) {
        fail(
            422,
            'INVALID_MOVES',
            'Each slide must identify a valid integer tile number.'
        );
    }
}

$db = database();

// Resolve ownership before attempting to lock a match.
$lookup = $db->prepare(
    'SELECT match_id
     FROM rudolf_game_sessions
     WHERE id = ? AND user_id = ?'
);

$lookup->execute([$sessionId, $userId]);
$identity = $lookup->fetch();

if (!$identity) {
    fail(
        404,
        'SESSION_NOT_FOUND',
        'The game session was not found for your account.'
    );
}

if ($identity['match_id'] === null) {
    fail(
        409,
        'MATCH_REQUIRED',
        'This endpoint currently accepts competitive match sessions.'
    );
}

$matchId = (int) $identity['match_id'];

$db->beginTransaction();

try {
    // All competitive updates lock the match before the player session.
    // This serializes simultaneous completion writes consistently.
    $matchQuery = $db->prepare(
        'SELECT id, status, competition
         FROM rudolf_matches
         WHERE id = ?
         FOR UPDATE'
    );

    $matchQuery->execute([$matchId]);
    $match = $matchQuery->fetch();

    $sessionQuery = $db->prepare(
        'SELECT
            gs.id,
            gs.status,
            gs.board_state,
            gs.move_history,
            gs.moves,
            gs.assisted,
            gs.revision,
            p.board_size,
            p.scene,
            p.difficulty
         FROM rudolf_game_sessions gs
         JOIN rudolf_puzzles p ON p.id = gs.puzzle_id
         WHERE gs.id = ?
           AND gs.user_id = ?
           AND gs.match_id = ?
         FOR UPDATE'
    );

    $sessionQuery->execute([$sessionId, $userId, $matchId]);
    $session = $sessionQuery->fetch();

    if (!$session || !$match) {
        gameReject(
            $db,
            404,
            'SESSION_NOT_FOUND',
            'The competitive session was not found.'
        );
    }

    // A replay of the final request cannot create another result.
    if ($session['status'] === 'completed') {
        gameReject(
            $db,
            409,
            'RESULT_ALREADY_ACCEPTED',
            'This run already has an accepted result. Refresh its state.'
        );
    }

    if (
        $session['status'] !== 'playing' ||
        $match['status'] !== 'playing'
    ) {
        gameReject(
            $db,
            409,
            'RUN_NOT_PLAYING',
            'This match is not accepting moves.'
        );
    }

    if ((int) $session['revision'] !== $revision) {
        gameReject(
            $db,
            409,
            'STALE_REVISION',
            'Your board is out of date. Refresh before moving again.'
        );
    }

    $board = json_decode(
        $session['board_state'],
        true,
        512,
        JSON_THROW_ON_ERROR
    );

    $history = json_decode(
        $session['move_history'],
        true,
        512,
        JSON_THROW_ON_ERROR
    );

    if (!is_array($board) || !is_array($history)) {
        throw new RuntimeException('Stored puzzle data is invalid.');
    }

    if (count($history) + count($data['tiles']) > 100000) {
        gameReject(
            $db,
            422,
            'MOVE_LIMIT',
            'This run has reached its move-history limit.'
        );
    }

    $size = (int) $session['board_size'];

    try {
        // Replay validates each elementary slide before any database mutation.
        $nextBoard = rudolfReplay($board, $size, $data['tiles']);
    } catch (InvalidArgumentException $error) {
        gameReject(
            $db,
            422,
            'ILLEGAL_MOVE',
            'The submitted slides are not legal for the current board.'
        );
    }

    $nextHistory = array_merge($history, $data['tiles']);
    $nextMoves = (int) $session['moves'] + count($data['tiles']);
    $completed = rudolfIsSolved($nextBoard, $size);

    $update = $db->prepare(
        'UPDATE rudolf_game_sessions
         SET board_state = ?,
             move_history = ?,
             moves = ?,
             revision = revision + 1
         WHERE id = ?'
    );

    $update->execute([
        json_encode($nextBoard, JSON_THROW_ON_ERROR),
        json_encode($nextHistory, JSON_THROW_ON_ERROR),
        $nextMoves,
        $sessionId
    ]);

    if ($completed) {
        $finish = $db->prepare(
            'UPDATE rudolf_game_sessions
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

        $finish->execute([$sessionId]);

        // Values come from authoritative session, puzzle, and match records.
        $saveResult = $db->prepare(
            'INSERT INTO rudolf_results (
                session_id,
                match_id,
                user_id,
                board_size,
                scene,
                difficulty,
                competition,
                assisted,
                moves,
                elapsed_ms
             )
             SELECT
                gs.id,
                gs.match_id,
                gs.user_id,
                p.board_size,
                p.scene,
                p.difficulty,
                m.competition,
                gs.assisted,
                gs.moves,
                gs.elapsed_ms
             FROM rudolf_game_sessions gs
             JOIN rudolf_puzzles p ON p.id = gs.puzzle_id
             JOIN rudolf_matches m ON m.id = gs.match_id
             WHERE gs.id = ?'
        );

        $saveResult->execute([$sessionId]);

        $analytics = $db->prepare(
            'INSERT INTO rudolf_analytics (
                user_id,
                session_id,
                event_name,
                event_data
             ) VALUES (?, ?, ?, ?)'
        );

        $analytics->execute([
            $userId,
            $sessionId,
            'competitive_completion',
            json_encode([
                'matchId' => $matchId,
                'size' => $size,
                'scene' => $session['scene'],
                'difficulty' => $session['difficulty'],
                'competition' => $match['competition'],
                'assisted' => (bool) $session['assisted'],
                'moves' => $nextMoves
            ], JSON_THROW_ON_ERROR)
        ]);

        $remainingQuery = $db->prepare(
            'SELECT COUNT(*)
             FROM rudolf_game_sessions
             WHERE match_id = ?
               AND status <> \'completed\''
        );

        $remainingQuery->execute([$matchId]);
        $remaining = (int) $remainingQuery->fetchColumn();

        if ($remaining === 0) {
            $finishMatch = $db->prepare(
                'UPDATE rudolf_matches
                 SET status = \'completed\',
                     finished_at = UTC_TIMESTAMP(3),
                     revision = revision + 1
                 WHERE id = ?'
            );

            $finishMatch->execute([$matchId]);
        } else {
            $advanceMatch = $db->prepare(
                'UPDATE rudolf_matches
                 SET revision = revision + 1
                 WHERE id = ?'
            );

            $advanceMatch->execute([$matchId]);
        }
    }

    // Read the accepted state while this transaction still owns its locks.
    $snapshot = gameSnapshot($db, $sessionId, $userId);

    $db->commit();
} catch (Throwable $error) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }

    throw $error;
}

succeed([
    'session' => $snapshot,
    'saved' => true,
    'message' => $completed
        ? 'Completion and result saved.'
        : 'Moves saved.'
]);