<?php
/* Rudolf | Jeremy Henry-Atohengbe | CSC 6370 */

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/puzzle_rules.php';

function storyChoices(): array
{
    return [
        'forest_route' => [
            'chapter' => 0,
            'label' => 'Follow the forest lanterns',
            'description' =>
                'Guide Rudolf through a small, snowy forest puzzle.',
            'size' => 3,
            'scene' => 'forest',
            'difficulty' => 'easy'
        ],
        'stable_route' => [
            'chapter' => 0,
            'label' => 'Prepare the reindeer stables',
            'description' =>
                'Organize a larger stable puzzle before departure.',
            'size' => 4,
            'scene' => 'stables',
            'difficulty' => 'easy'
        ],
        'sky_delivery' => [
            'chapter' => 1,
            'label' => 'Take the Christmas Eve sky route',
            'description' =>
                'Complete a compact, more deeply shuffled sky puzzle.',
            'size' => 3,
            'scene' => 'sky',
            'difficulty' => 'normal'
        ],
        'village_delivery' => [
            'chapter' => 1,
            'label' => 'Collect the village gifts',
            'description' =>
                'Complete a larger stable puzzle before the final delivery.',
            'size' => 4,
            'scene' => 'stables',
            'difficulty' => 'normal'
        ]
    ];
}

function storyReject(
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

function storyWallet(PDO $db, int $userId): array
{
    // Each accepted competitive result and completed story run earns 3.
    // Unique result/session records prevent repeated reward counting.
    $query = $db->prepare(
        'SELECT
            (
                SELECT COUNT(*)
                FROM rudolf_results
                WHERE user_id = ?
            ) AS competitive_finishes,
            (
                SELECT COUNT(*)
                FROM rudolf_story_runs sr
                JOIN rudolf_game_sessions gs ON gs.id = sr.session_id
                WHERE sr.user_id = ?
                  AND gs.status = \'completed\'
            ) AS story_finishes,
            (
                SELECT COALESCE(SUM(cost), 0)
                FROM rudolf_magic_spends
                WHERE user_id = ?
            ) AS spent'
    );

    $query->execute([$userId, $userId, $userId]);
    $row = $query->fetch();

    $competitive = (int) $row['competitive_finishes'];
    $story = (int) $row['story_finishes'];
    $earned = ($competitive + $story) * 3;
    $spent = (int) $row['spent'];

    return [
        'competitiveFinishes' => $competitive,
        'storyFinishes' => $story,
        'pointsPerFinish' => 3,
        'earned' => $earned,
        'spent' => $spent,
        'balance' => $earned - $spent
    ];
}

function storyProgress(PDO $db, int $userId): array
{
    $query = $db->prepare(
        'SELECT *
         FROM rudolf_story_progress
         WHERE user_id = ?'
    );

    $query->execute([$userId]);
    $row = $query->fetch();

    return $row ?: [
        'user_id' => $userId,
        'chapter' => 0,
        'first_branch' => null,
        'second_branch' => null,
        'active_session_id' => null,
        'revision' => 1
    ];
}

function storyRun(PDO $db, int $userId, int $sessionId): ?array
{
    $query = $db->prepare(
        'SELECT
            gs.id,
            gs.status,
            gs.board_state,
            gs.move_history,
            gs.moves,
            gs.assisted,
            gs.revision,
            gs.started_at,
            gs.elapsed_ms,
            p.board_size,
            p.scene,
            p.difficulty,
            p.solution_path
         FROM rudolf_game_sessions gs
         JOIN rudolf_story_runs sr ON sr.session_id = gs.id
         JOIN rudolf_puzzles p ON p.id = gs.puzzle_id
         WHERE gs.id = ?
           AND gs.user_id = ?
           AND sr.user_id = ?'
    );

    $query->execute([$sessionId, $userId, $userId]);
    $row = $query->fetch();

    return $row ?: null;
}

function storySnapshot(PDO $db, int $userId): array
{
    $progress = storyProgress($db, $userId);
    $chapter = (int) $progress['chapter'];

    $run = $progress['active_session_id'] === null
        ? null
        : storyRun(
            $db,
            $userId,
            (int) $progress['active_session_id']
        );

    $available = [];

    if (
        $chapter < 2 &&
        ($run === null || $run['status'] === 'completed')
    ) {
        foreach (storyChoices() as $code => $choice) {
            if ($choice['chapter'] === $chapter) {
                $available[] = array_merge(
                    ['code' => $code],
                    $choice
                );
            }
        }
    }

    $ending = null;

    if ($chapter === 2 && $run && $run['status'] === 'completed') {
        $ending = $progress['second_branch'] === 'sky_delivery'
            ? 'Rudolf lights the Christmas Eve sky and delivers the gifts.'
            : 'Rudolf collects the village gifts and completes the delivery.';
    }

    $session = null;

    if ($run) {
        $session = [
            'id' => (int) $run['id'],
            'status' => $run['status'],
            'board' => json_decode(
                $run['board_state'],
                true,
                512,
                JSON_THROW_ON_ERROR
            ),
            'size' => (int) $run['board_size'],
            'scene' => $run['scene'],
            'difficulty' => $run['difficulty'],
            'moves' => (int) $run['moves'],
            'assisted' => (bool) $run['assisted'],
            'revision' => (int) $run['revision'],
            'startedAt' => $run['started_at'],
            'elapsedMs' => $run['elapsed_ms'] === null
                ? null
                : (int) $run['elapsed_ms']
        ];
    }

    $effect = null;

    if ($run && $run['status'] === 'playing') {
        $effectQuery = $db->prepare(
            'SELECT
                id,
                power,
                cost,
                session_revision,
                effect_data
             FROM rudolf_magic_spends
             WHERE user_id = ? AND session_id = ?
             ORDER BY id DESC
             LIMIT 1'
        );

        $effectQuery->execute([$userId, $run['id']]);
        $last = $effectQuery->fetch();

        if (
            $last &&
            (int) $last['session_revision'] === (int) $run['revision']
        ) {
            $effect = [
                'receiptId' => (int) $last['id'],
                'power' => $last['power'],
                'cost' => (int) $last['cost'],
                'data' => json_decode(
                    $last['effect_data'],
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                )
            ];
        }
    }

    return [
        'chapter' => $chapter,
        'revision' => (int) $progress['revision'],
        'firstBranch' => $progress['first_branch'],
        'secondBranch' => $progress['second_branch'],
        'choices' => $available,
        'session' => $session,
        'ending' => $ending,
        'wallet' => storyWallet($db, $userId),
        'effect' => $effect,
        'serverTimeMs' => (int) floor(microtime(true) * 1000),
        'timestampZone' => 'UTC'
    ];
}

$userId = requireUser();
$action = $_GET['action'] ?? 'get';

if (
    !is_string($action) ||
    !in_array($action, ['get', 'choose', 'move', 'spend'], true)
) {
    fail(404, 'UNKNOWN_ACTION', 'The story action was not found.');
}

if ($action === 'get') {
    requireMethod('GET');

    $db = database();
    $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $db->beginTransaction();

    try {
        $snapshot = storySnapshot($db, $userId);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }

        throw $error;
    }

    succeed(['story' => $snapshot]);
}

requireMethod('POST');
requireCsrf();

$data = readJson();

if ($action === 'choose') {
    requireFields($data, ['choice', 'revision']);

    if (
        !is_string($data['choice']) ||
        !array_key_exists($data['choice'], storyChoices()) ||
        !is_int($data['revision']) ||
        $data['revision'] < 1
    ) {
        fail(422, 'INVALID_CHOICE', 'Choose a valid story branch.');
    }
} else {
    $required = $action === 'move'
        ? ['sessionId', 'revision', 'tiles']
        : ['sessionId', 'revision', 'power', 'requestId'];

    requireFields($data, $required);

    if (
        !is_int($data['sessionId']) ||
        $data['sessionId'] < 1 ||
        !is_int($data['revision']) ||
        $data['revision'] < 1
    ) {
        fail(422, 'INVALID_SESSION', 'Invalid session ID or revision.');
    }

    if ($action === 'move') {
        if (
            !is_array($data['tiles']) ||
            count($data['tiles']) < 1 ||
            count($data['tiles']) > 100 ||
            array_keys($data['tiles']) !==
                range(0, count($data['tiles']) - 1)
        ) {
            fail(422, 'INVALID_MOVES', 'Submit 1 to 100 tile slides.');
        }

        foreach ($data['tiles'] as $tile) {
            if (!is_int($tile) || $tile < 1 || $tile > 99) {
                fail(422, 'INVALID_MOVES', 'Tile numbers must be integers.');
            }
        }
    } else {
        if (
            !is_string($data['power']) ||
            !in_array($data['power'], ['preview', 'hint'], true) ||
            !is_string($data['requestId']) ||
            !preg_match('/\A[a-f0-9]{32}\z/D', $data['requestId'])
        ) {
            fail(422, 'INVALID_POWER', 'Invalid power or request ID.');
        }
    }
}

$db = database();
$db->beginTransaction();

try {
    // Every story change and magic spend locks this user first.
    $lock = $db->prepare(
        'SELECT id FROM rudolf_users WHERE id = ? FOR UPDATE'
    );

    $lock->execute([$userId]);

    $initialize = $db->prepare(
        'INSERT IGNORE INTO rudolf_story_progress (user_id)
         VALUES (?)'
    );
    $initialize->execute([$userId]);

    $progress = storyProgress($db, $userId);

    if ($action === 'choose') {
        if ((int) $progress['revision'] !== $data['revision']) {
            storyReject(
                $db,
                409,
                'STALE_STORY',
                'Your story changed. Reload its saved state.'
            );
        }

        $choice = storyChoices()[$data['choice']];

        $active = $progress['active_session_id'] === null
            ? null
            : storyRun(
                $db,
                $userId,
                (int) $progress['active_session_id']
            );

        if (
            $choice['chapter'] !== (int) $progress['chapter'] ||
            ($active && $active['status'] !== 'completed')
        ) {
            storyReject(
                $db,
                409,
                'CHOICE_UNAVAILABLE',
                'Finish the current chapter before selecting this branch.'
            );
        }

        $puzzle = rudolfGeneratePuzzle(
            $choice['size'],
            $choice['difficulty']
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
            $choice['size'],
            $choice['scene'],
            $choice['difficulty'],
            $puzzle['rating'],
            json_encode($puzzle['board'], JSON_THROW_ON_ERROR),
            json_encode($puzzle['solution'], JSON_THROW_ON_ERROR)
        ]);

        $puzzleId = (int) $db->lastInsertId();

        $insertSession = $db->prepare(
            'INSERT INTO rudolf_game_sessions (
                user_id,
                puzzle_id,
                board_state,
                move_history
             ) VALUES (?, ?, ?, \'[]\')'
        );

        $insertSession->execute([
            $userId,
            $puzzleId,
            json_encode($puzzle['board'], JSON_THROW_ON_ERROR)
        ]);

        $sessionId = (int) $db->lastInsertId();
        $nextChapter = (int) $progress['chapter'] + 1;

        $insertRun = $db->prepare(
            'INSERT INTO rudolf_story_runs (
                session_id,
                user_id,
                chapter,
                branch_code
             ) VALUES (?, ?, ?, ?)'
        );

        $insertRun->execute([
            $sessionId,
            $userId,
            $nextChapter,
            $data['choice']
        ]);

        // Column choice is selected only from application-owned constants.
        $branchColumn = $nextChapter === 1
            ? 'first_branch'
            : 'second_branch';

        $update = $db->prepare(
            'UPDATE rudolf_story_progress
             SET chapter = ?,
                 active_session_id = ?,
                 ' . $branchColumn . ' = ?,
                 revision = revision + 1
             WHERE user_id = ?'
        );

        $update->execute([
            $nextChapter,
            $sessionId,
            $data['choice'],
            $userId
        ]);
    } else {
        if (
            $action === 'spend'
        ) {
            $duplicateQuery = $db->prepare(
                'SELECT id
                 FROM rudolf_magic_spends
                 WHERE user_id = ? AND request_id = ?'
            );

            $duplicateQuery->execute([$userId, $data['requestId']]);

            if ($duplicateQuery->fetch()) {
                storyReject(
                    $db,
                    409,
                    'SPEND_ALREADY_ACCEPTED',
                    'This spend was already accepted. Reload the saved state.'
                );
            }
        }

        if (
            $progress['active_session_id'] === null ||
            (int) $progress['active_session_id'] !== $data['sessionId']
        ) {
            storyReject(
                $db,
                404,
                'STORY_SESSION_NOT_FOUND',
                'The active story session was not found for your account.'
            );
        }

        $run = storyRun($db, $userId, $data['sessionId']);

        if (!$run || $run['status'] !== 'playing') {
            storyReject(
                $db,
                409,
                'STORY_NOT_PLAYING',
                'This story puzzle is not accepting changes.'
            );
        }

        if ((int) $run['revision'] !== $data['revision']) {
            storyReject(
                $db,
                409,
                'STALE_REVISION',
                'Your story board is out of date. Reload before continuing.'
            );
        }

        $size = (int) $run['board_size'];

        $board = json_decode(
            $run['board_state'],
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $history = json_decode(
            $run['move_history'],
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        if ($action === 'move') {
            if (count($history) + count($data['tiles']) > 100000) {
                storyReject(
                    $db,
                    422,
                    'MOVE_LIMIT',
                    'This run has reached its move-history limit.'
                );
            }

            try {
                $nextBoard = rudolfReplay($board, $size, $data['tiles']);
            } catch (InvalidArgumentException $error) {
                storyReject(
                    $db,
                    422,
                    'ILLEGAL_MOVE',
                    'The submitted slides are not legal for this board.'
                );
            }

            $completed = rudolfIsSolved($nextBoard, $size);

            $updateRun = $db->prepare(
                'UPDATE rudolf_game_sessions
                 SET board_state = ?,
                     move_history = ?,
                     moves = moves + ?,
                     revision = revision + 1
                 WHERE id = ?'
            );

            $updateRun->execute([
                json_encode($nextBoard, JSON_THROW_ON_ERROR),
                json_encode(
                    array_merge($history, $data['tiles']),
                    JSON_THROW_ON_ERROR
                ),
                count($data['tiles']),
                $data['sessionId']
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

                $finish->execute([$data['sessionId']]);

                $advance = $db->prepare(
                    'UPDATE rudolf_story_progress
                     SET revision = revision + 1
                     WHERE user_id = ?'
                );

                $advance->execute([$userId]);
            }
        } else {
            $cost = $data['power'] === 'preview' ? 1 : 2;
            $wallet = storyWallet($db, $userId);

            if ($wallet['balance'] < $cost) {
                storyReject(
                    $db,
                    409,
                    'INSUFFICIENT_MAGIC',
                    'You do not have enough magic points for this power.'
                );
            }

            if ($data['power'] === 'preview') {
                $effect = [
                    'solvedBoard' => rudolfSolvedBoard($size),
                    'expiresAtMs' =>
                        (int) floor(microtime(true) * 1000) + 5000
                ];
            } else {
                $solution = json_decode(
                    $run['solution_path'],
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );

                // Retracing a legal path guarantees a legal next slide.
                // This is guidance, not an optimal-path solver.
                $tile = count($history) > 0
                    ? $history[count($history) - 1]
                    : ($solution[0] ?? null);

                if (!is_int($tile)) {
                    throw new RuntimeException('Hint path is unavailable.');
                }

                rudolfSlide($board, $size, $tile);

                $effect = [
                    'tile' => $tile,
                    'explanation' =>
                        'This legal slide retraces a recorded path. ' .
                        'It is not guaranteed to be the shortest route.'
                ];
            }

            $nextRevision = (int) $run['revision'] + 1;

            $spend = $db->prepare(
                'INSERT INTO rudolf_magic_spends (
                    user_id,
                    session_id,
                    request_id,
                    power,
                    cost,
                    session_revision,
                    effect_data
                 ) VALUES (?, ?, ?, ?, ?, ?, ?)'
            );

            $spend->execute([
                $userId,
                $data['sessionId'],
                $data['requestId'],
                $data['power'],
                $cost,
                $nextRevision,
                json_encode($effect, JSON_THROW_ON_ERROR)
            ]);

            $markAssisted = $db->prepare(
                'UPDATE rudolf_game_sessions
                 SET assisted = 1,
                     revision = revision + 1
                 WHERE id = ?'
            );

            $markAssisted->execute([$data['sessionId']]);
        }
    }

    $snapshot = storySnapshot($db, $userId);

    $db->commit();
} catch (Throwable $error) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }

    throw $error;
}

succeed([
    'story' => $snapshot,
    'message' => 'Story state saved.'
]);