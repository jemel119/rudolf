<?php
/* Rudolf | Jeremy Henry-Atohengbe | CSC 6370 */

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

requireMethod('GET');
requireUser();

function leaderboardChoice(
    string $name,
    array $allowed,
    string $default
): string {
    $value = $_GET[$name] ?? $default;

    if (!is_string($value) || !in_array($value, $allowed, true)) {
        fail(
            422,
            'INVALID_FILTER',
            'Choose a valid ' . $name . ' filter.'
        );
    }

    return $value;
}

$allowedFilters = [
    'size',
    'scene',
    'difficulty',
    'competition',
    'assisted'
];

foreach (array_keys($_GET) as $name) {
    if (!in_array($name, $allowedFilters, true)) {
        fail(
            422,
            'UNKNOWN_FILTER',
            'The request contains an unsupported leaderboard filter.'
        );
    }
}

$size = (int) leaderboardChoice(
    'size',
    ['3', '4', '6', '8', '10'],
    '4'
);

$scene = leaderboardChoice(
    'scene',
    ['forest', 'stables', 'sky'],
    'forest'
);

$difficulty = leaderboardChoice(
    'difficulty',
    ['easy', 'normal', 'hard'],
    'normal'
);

$competition = leaderboardChoice(
    'competition',
    ['speed', 'moves'],
    'speed'
);

$assisted = (int) leaderboardChoice(
    'assisted',
    ['0', '1'],
    '0'
);

// Only these fixed application-owned SQL fragments can be selected.
$order = $competition === 'speed'
    ? 'r.elapsed_ms ASC, r.moves ASC, r.id ASC'
    : 'r.moves ASC, r.elapsed_ms ASC, r.id ASC';

$db = database();

$db->exec(
    'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ'
);
$db->beginTransaction();

try {
    $query = $db->prepare(
        'SELECT
            r.id,
            r.user_id,
            p.display_name,
            r.match_id,
            r.moves,
            r.elapsed_ms,
            r.completed_at
         FROM rudolf_results r
         JOIN rudolf_profiles p ON p.user_id = r.user_id
         WHERE r.board_size = ?
           AND r.scene = ?
           AND r.difficulty = ?
           AND r.competition = ?
           AND r.assisted = ?
         ORDER BY ' . $order . '
         LIMIT 25'
    );

    $filters = [
        $size,
        $scene,
        $difficulty,
        $competition,
        $assisted
    ];

    $query->execute($filters);
    $records = $query->fetchAll();

    $summaryQuery = $db->prepare(
        'SELECT
            COUNT(*) AS result_count,
            COUNT(DISTINCT user_id) AS player_count,
            AVG(moves) AS average_moves,
            AVG(elapsed_ms) AS average_elapsed_ms
         FROM rudolf_results
         WHERE board_size = ?
           AND scene = ?
           AND difficulty = ?
           AND competition = ?
           AND assisted = ?'
    );

    $summaryQuery->execute($filters);
    $summary = $summaryQuery->fetch();

    $db->commit();
} catch (Throwable $error) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }

    throw $error;
}

$entries = [];

foreach ($records as $index => $record) {
    $entries[] = [
        'position' => $index + 1,
        'resultId' => (int) $record['id'],
        'userId' => (int) $record['user_id'],
        'displayName' => $record['display_name'],
        'matchId' => $record['match_id'] === null
            ? null
            : (int) $record['match_id'],
        'moves' => (int) $record['moves'],
        'elapsedMs' => (int) $record['elapsed_ms'],
        'completedAt' => $record['completed_at']
    ];
}

succeed([
    'filters' => [
        'size' => $size,
        'scene' => $scene,
        'difficulty' => $difficulty,
        'competition' => $competition,
        'assisted' => (bool) $assisted
    ],
    'ordering' => $competition === 'speed'
        ? ['elapsedMs', 'moves', 'resultId']
        : ['moves', 'elapsedMs', 'resultId'],
    'entries' => $entries,
    'returnedCount' => count($entries),
    'limit' => 25,
    'summary' => [
        'resultCount' => (int) $summary['result_count'],
        'playerCount' => (int) $summary['player_count'],
        'averageMoves' => $summary['average_moves'] === null
            ? null
            : round((float) $summary['average_moves'], 2),
        'averageElapsedMs' => $summary['average_elapsed_ms'] === null
            ? null
            : round((float) $summary['average_elapsed_ms'], 2)
    ],
    'timestampZone' => 'UTC',
    'source' => 'mysql'
]);