<?php
/* Rudolf | Jeremy Henry-Atohengbe | CSC 6370 */

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/puzzle_rules.php';

function rudolfPositiveId($value): int
{
    if (!is_int($value) || $value < 1) {
        fail(
            422,
            'INVALID_ID',
            'A positive integer ID is required.'
        );
    }

    return $value;
}

function rudolfMatchSnapshot(
    PDO $db,
    int $matchId,
    int $userId
): array {
    $statement = $db->prepare(
        'SELECT
            m.id,
            m.status,
            m.revision,
            m.competition,
            m.started_at,
            m.finished_at,
            p.board_size,
            p.scene,
            p.difficulty,
            p.difficulty_rating,
            p.starting_board
         FROM rudolf_matches m
         JOIN rudolf_puzzles p ON p.id = m.puzzle_id
         JOIN rudolf_match_players own_player
           ON own_player.match_id = m.id
          AND own_player.user_id = ?
         WHERE m.id = ?'
    );

    $statement->execute([$userId, $matchId]);
    $match = $statement->fetch();

    if (!$match) {
        fail(
            404,
            'MATCH_NOT_FOUND',
            'The match was not found for your account.'
        );
    }

    $playersQuery = $db->prepare(
        'SELECT
            mp.user_id,
            profile.display_name,
            gs.moves,
            gs.status AS run_status,
            gs.revision AS run_revision,
            result.moves AS result_moves,
            result.elapsed_ms AS result_elapsed_ms
         FROM rudolf_match_players mp
         JOIN rudolf_profiles profile
           ON profile.user_id = mp.user_id
         LEFT JOIN rudolf_game_sessions gs
           ON gs.match_id = mp.match_id
          AND gs.user_id = mp.user_id
         LEFT JOIN rudolf_results result
           ON result.match_id = mp.match_id
          AND result.user_id = mp.user_id
         WHERE mp.match_id = ?
         ORDER BY mp.joined_at, mp.user_id'
    );

    $playersQuery->execute([$matchId]);
    $players = [];

    foreach ($playersQuery->fetchAll() as $player) {
        $players[] = [
            'userId' => (int) $player['user_id'],
            'displayName' => $player['display_name'],
            'moves' => $player['moves'] === null
                ? 0
                : (int) $player['moves'],
            'status' => $player['run_status'] ?? 'waiting',
            'revision' => $player['run_revision'] === null
                ? null
                : (int) $player['run_revision'],
            'result' => $player['result_moves'] === null
                ? null
                : [
                    'moves' => (int) $player['result_moves'],
                    'elapsedMs' => (int) $player['result_elapsed_ms']
                ]
        ];
    }

    $ownQuery = $db->prepare(
        'SELECT
            id,
            board_state,
            moves,
            assisted,
            revision,
            status
         FROM rudolf_game_sessions
         WHERE match_id = ? AND user_id = ?'
    );

    $ownQuery->execute([$matchId, $userId]);
    $own = $ownQuery->fetch();

    return [
        'id' => (int) $match['id'],
        'status' => $match['status'],
        'revision' => (int) $match['revision'],
        'competition' => $match['competition'],
        'size' => (int) $match['board_size'],
        'scene' => $match['scene'],
        'difficulty' => $match['difficulty'],
        'difficultyRating' => (int) $match['difficulty_rating'],
        'ratingMeaning' => 'Starting Manhattan distance lower bound',
        'startingBoard' => json_decode(
            $match['starting_board'],
            true,
            512,
            JSON_THROW_ON_ERROR
        ),
        'startedAt' => $match['started_at'],
        'finishedAt' => $match['finished_at'],
        'timestampZone' => 'UTC',
        'players' => $players,
        'session' => $own
            ? [
                'id' => (int) $own['id'],
                'board' => json_decode(
                    $own['board_state'],
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                ),
                'moves' => (int) $own['moves'],
                'assisted' => (bool) $own['assisted'],
                'revision' => (int) $own['revision'],
                'status' => $own['status']
            ]
            : null
    ];
}

function rudolfFindMatch(
    PDO $db,
    int $userId,
    array $settings
): int {
    // Scope the lock to this application and assigned database.
    $databaseName = (string) $db->query(
        'SELECT DATABASE()'
    )->fetchColumn();

    $lockName = 'rudolf_queue_' . substr(
        hash('sha256', $databaseName),
        0,
        32
    );

    $lock = $db->prepare('SELECT GET_LOCK(?, 5)');
    $lock->execute([$lockName]);

    if ((int) $lock->fetchColumn() !== 1) {
        fail(
            503,
            'MATCHMAKING_BUSY',
            'Matchmaking is busy. Try again shortly.'
        );
    }

    try {
        $db->beginTransaction();

        // An account resumes its existing open match before finding another.
        $existing = $db->prepare(
            'SELECT m.id
             FROM rudolf_matches m
             JOIN rudolf_match_players mp ON mp.match_id = m.id
             WHERE mp.user_id = ?
               AND m.status IN (\'waiting\', \'playing\')
             ORDER BY m.id DESC
             LIMIT 1
             FOR UPDATE'
        );

        $existing->execute([$userId]);
        $existingId = $existing->fetchColumn();

        if ($existingId !== false) {
            $db->commit();
            return (int) $existingId;
        }

        $waiting = $db->prepare(
            'SELECT m.id, m.puzzle_id, p.starting_board
             FROM rudolf_matches m
             JOIN rudolf_puzzles p ON p.id = m.puzzle_id
             WHERE m.status = \'waiting\'
               AND m.creator_id <> ?
               AND m.competition = ?
               AND p.board_size = ?
               AND p.scene = ?
               AND p.difficulty = ?
               AND (
                   SELECT COUNT(*)
                   FROM rudolf_match_players mp
                   WHERE mp.match_id = m.id
               ) = 1
             ORDER BY m.created_at, m.id
             LIMIT 1
             FOR UPDATE'
        );

        $waiting->execute([
            $userId,
            $settings['competition'],
            $settings['size'],
            $settings['scene'],
            $settings['difficulty']
        ]);

        $candidate = $waiting->fetch();

        if ($candidate) {
            $matchId = (int) $candidate['id'];

            $join = $db->prepare(
                'INSERT INTO rudolf_match_players (match_id, user_id)
                 VALUES (?, ?)'
            );
            $join->execute([$matchId, $userId]);

            $start = $db->prepare(
                'UPDATE rudolf_matches
                 SET status = \'playing\',
                     started_at = UTC_TIMESTAMP(3),
                     revision = revision + 1
                 WHERE id = ? AND status = \'waiting\''
            );
            $start->execute([$matchId]);

            // Both runs use the match timestamp and identical stored board.
            $createSessions = $db->prepare(
                'INSERT INTO rudolf_game_sessions (
                    user_id,
                    puzzle_id,
                    match_id,
                    board_state,
                    move_history,
                    started_at
                 )
                 SELECT
                    mp.user_id,
                    m.puzzle_id,
                    m.id,
                    p.starting_board,
                    \'[]\',
                    m.started_at
                 FROM rudolf_matches m
                 JOIN rudolf_puzzles p ON p.id = m.puzzle_id
                 JOIN rudolf_match_players mp ON mp.match_id = m.id
                 WHERE m.id = ?'
            );
            $createSessions->execute([$matchId]);

            $db->commit();

            return $matchId;
        }

        $generated = rudolfGeneratePuzzle(
            $settings['size'],
            $settings['difficulty']
        );

        $insertPuzzle = $db->prepare(
            'INSERT INTO rudolf_puzzles (
                board_size,
                scene,
                difficulty,
                difficulty_rating,
                starting_board,
                solution_path
             ) VALUES (?, ?, ?, ?, ?, ?)'
        );

        $insertPuzzle->execute([
            $settings['size'],
            $settings['scene'],
            $settings['difficulty'],
            $generated['rating'],
            json_encode($generated['board'], JSON_THROW_ON_ERROR),
            json_encode($generated['solution'], JSON_THROW_ON_ERROR)
        ]);

        $puzzleId = (int) $db->lastInsertId();

        $insertMatch = $db->prepare(
            'INSERT INTO rudolf_matches (
                puzzle_id,
                creator_id,
                competition
             ) VALUES (?, ?, ?)'
        );

        $insertMatch->execute([
            $puzzleId,
            $userId,
            $settings['competition']
        ]);

        $matchId = (int) $db->lastInsertId();

        $insertPlayer = $db->prepare(
            'INSERT INTO rudolf_match_players (match_id, user_id)
             VALUES (?, ?)'
        );

        $insertPlayer->execute([$matchId, $userId]);

        $db->commit();

        return $matchId;
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }

        throw $error;
    } finally {
        $release = $db->prepare('SELECT RELEASE_LOCK(?)');
        $release->execute([$lockName]);
    }
}

$userId = requireUser();
$action = $_GET['action'] ?? 'get';

if (
    !is_string($action) ||
    !in_array($action, ['get', 'find', 'cancel'], true)
) {
    fail(404, 'UNKNOWN_ACTION', 'The match action was not found.');
}

if ($action === 'get') {
    requireMethod('GET');

    $rawId = $_GET['id'] ?? '';

    if (
        !is_string($rawId) ||
        !preg_match('/\A[1-9][0-9]*\z/D', $rawId)
    ) {
        fail(422, 'INVALID_ID', 'A positive match ID is required.');
    }

    $matchId = filter_var(
        $rawId,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($matchId === false) {
        fail(422, 'INVALID_ID', 'The match ID is out of range.');
    }

    $db = database();

    // A short read transaction gives one consistent snapshot across queries.
    $db->exec(
        'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ'
    );
    $db->beginTransaction();

    try {
        $snapshot = rudolfMatchSnapshot($db, $matchId, $userId);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }

        throw $error;
    }

    succeed(['match' => $snapshot]);
}

requireMethod('POST');
requireCsrf();

$data = readJson();

if ($action === 'cancel') {
    requireFields($data, ['matchId']);

    $matchId = rudolfPositiveId($data['matchId']);
    $db = database();

    // Conditional update is atomic and cannot cancel a started match.
    $cancel = $db->prepare(
        'UPDATE rudolf_matches
         SET status = \'cancelled\',
             finished_at = UTC_TIMESTAMP(3),
             revision = revision + 1
         WHERE id = ?
           AND creator_id = ?
           AND status = \'waiting\''
    );

    $cancel->execute([$matchId, $userId]);

    if ($cancel->rowCount() !== 1) {
        fail(
            409,
            'MATCH_NOT_CANCELLABLE',
            'The waiting match could not be cancelled. Refresh its status.'
        );
    }

    succeed([
        'matchId' => $matchId,
        'status' => 'cancelled'
    ]);
}

requireFields(
    $data,
    ['size', 'scene', 'difficulty', 'competition']
);

if (
    !is_int($data['size']) ||
    !in_array($data['size'], rudolfSizes(), true)
) {
    fail(422, 'INVALID_SIZE', 'Choose a supported board size.');
}

if (
    !is_string($data['scene']) ||
    !in_array($data['scene'], ['forest', 'stables', 'sky'], true)
) {
    fail(422, 'INVALID_SCENE', 'Choose a supported winter scene.');
}

if (
    !is_string($data['difficulty']) ||
    !in_array($data['difficulty'], ['easy', 'normal', 'hard'], true)
) {
    fail(422, 'INVALID_DIFFICULTY', 'Choose a supported difficulty.');
}

if (
    !is_string($data['competition']) ||
    !in_array($data['competition'], ['speed', 'moves'], true)
) {
    fail(422, 'INVALID_COMPETITION', 'Choose speed or moves.');
}

$db = database();
$matchId = rudolfFindMatch($db, $userId, $data);

succeed([
    'matchId' => $matchId,
    'message' => 'Match selected. Read its current state before playing.'
]);