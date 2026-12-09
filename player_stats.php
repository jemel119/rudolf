<?php
/* Rudolf | Jeremy Henry-Atohengbe | CSC 6370 */

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

requireMethod('GET');
$userId = requireUser();

function statsChoice(
    string $field,
    array $allowed,
    string $default
): string {
    $value = $_GET[$field] ?? $default;

    if (!is_string($value) || !in_array($value, $allowed, true)) {
        fail(422, 'INVALID_FILTER', 'Choose a valid ' . $field . '.');
    }

    return $value;
}

foreach (array_keys($_GET) as $field) {
    if (!in_array(
        $field,
        ['size', 'scene', 'difficulty', 'competition'],
        true
    )) {
        fail(422, 'UNKNOWN_FILTER', 'Unsupported statistics filter.');
    }
}

$size = (int) statsChoice('size', ['3', '4', '6', '8', '10'], '4');
$scene = statsChoice('scene', ['forest', 'stables', 'sky'], 'forest');

$difficulty = statsChoice(
    'difficulty',
    ['easy', 'normal', 'hard'],
    'normal'
);

$competition = statsChoice(
    'competition',
    ['speed', 'moves'],
    'speed'
);

$db = database();
$db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
$db->beginTransaction();

try {
    $resultsQuery = $db->prepare(
        'SELECT
            id,
            match_id,
            moves,
            elapsed_ms,
            completed_at
         FROM rudolf_results
         WHERE user_id = ?
           AND board_size = ?
           AND scene = ?
           AND difficulty = ?
           AND competition = ?
           AND assisted = 0
         ORDER BY id DESC
         LIMIT 200'
    );

    $parameters = [
        $userId,
        $size,
        $scene,
        $difficulty,
        $competition
    ];

    $resultsQuery->execute($parameters);
    $results = $resultsQuery->fetchAll();

    $countQuery = $db->prepare(
        'SELECT COUNT(*)
         FROM rudolf_results
         WHERE user_id = ?
           AND board_size = ?
           AND scene = ?
           AND difficulty = ?
           AND competition = ?
           AND assisted = 0'
    );

    $countQuery->execute($parameters);
    $availableResults = (int) $countQuery->fetchColumn();

    $matchesQuery = $db->prepare(
        'SELECT
            mine.match_id,
            mine.moves AS own_moves,
            mine.elapsed_ms AS own_elapsed_ms,
            opponent.moves AS opponent_moves,
            opponent.elapsed_ms AS opponent_elapsed_ms
         FROM rudolf_results mine
         JOIN rudolf_matches m ON m.id = mine.match_id
         JOIN rudolf_results opponent
           ON opponent.match_id = mine.match_id
          AND opponent.user_id <> mine.user_id
         WHERE mine.user_id = ?
           AND mine.board_size = ?
           AND mine.scene = ?
           AND mine.difficulty = ?
           AND mine.competition = ?
           AND mine.assisted = 0
           AND opponent.assisted = 0
           AND m.status = \'completed\'
         ORDER BY mine.id DESC
         LIMIT 200'
    );

    $matchesQuery->execute($parameters);
    $matches = $matchesQuery->fetchAll();

    $db->commit();
} catch (Throwable $error) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }

    throw $error;
}

$wins = 0;
$losses = 0;
$draws = 0;
$outcomes = [];

foreach ($matches as $match) {
    $ownMoves = (int) $match['own_moves'];
    $otherMoves = (int) $match['opponent_moves'];
    $ownTime = (int) $match['own_elapsed_ms'];
    $otherTime = (int) $match['opponent_elapsed_ms'];

    $ownPrimary = $competition === 'speed' ? $ownTime : $ownMoves;
    $otherPrimary = $competition === 'speed' ? $otherTime : $otherMoves;

    $ownSecondary = $competition === 'speed' ? $ownMoves : $ownTime;
    $otherSecondary = $competition === 'speed' ? $otherMoves : $otherTime;

    if (
        $ownPrimary === $otherPrimary &&
        $ownSecondary === $otherSecondary
    ) {
        $outcome = 'draw';
        $draws++;
    } elseif (
        $ownPrimary < $otherPrimary ||
        (
            $ownPrimary === $otherPrimary &&
            $ownSecondary < $otherSecondary
        )
    ) {
        $outcome = 'win';
        $wins++;
    } else {
        $outcome = 'loss';
        $losses++;
    }

    $outcomes[] = [
        'matchId' => (int) $match['match_id'],
        'outcome' => $outcome,
        'ownMoves' => $ownMoves,
        'opponentMoves' => $otherMoves,
        'ownSeconds' => $ownTime / 1000,
        'opponentSeconds' => $otherTime / 1000
    ];
}

$resultCount = count($results);

$averageMoves = null;
$averageSeconds = null;

if ($resultCount > 0) {
    $averageMoves = round(
        array_sum(array_column($results, 'moves')) / $resultCount,
        2
    );

    $averageSeconds = round(
        array_sum(array_column($results, 'elapsed_ms')) /
        $resultCount / 1000,
        3
    );
}

$trend = [
    'available' => false,
    'message' =>
        'Ten matching completed results are needed for a five-versus-five trend.'
];

if ($resultCount >= 10) {
    $recent = array_slice($results, 0, 5);
    $previous = array_slice($results, 5, 5);

    $field = $competition === 'speed' ? 'elapsed_ms' : 'moves';
    $scale = $competition === 'speed' ? 1000 : 1;

    $recentMean = array_sum(array_column($recent, $field)) / 5 / $scale;
    $previousMean = array_sum(array_column($previous, $field)) / 5 / $scale;

    $trend = [
        'available' => true,
        'metric' => $competition === 'speed' ? 'seconds' : 'moves',
        'recentSampleSize' => 5,
        'previousSampleSize' => 5,
        'recentMean' => round($recentMean, 3),
        'previousMean' => round($previousMean, 3),
        'improvementPercent' => $previousMean > 0
            ? round(
                ($previousMean - $recentMean) / $previousMean * 100,
                2
            )
            : null,
        'recentResultIds' => array_map(
            'intval',
            array_column($recent, 'id')
        ),
        'previousResultIds' => array_map(
            'intval',
            array_column($previous, 'id')
        ),
        'message' =>
            'Lower is better. Positive improvement means the recent mean ' .
            'is lower. This is a descriptive trend, not a validated skill rating.'
    ];
}

$resolvedCount = count($matches);

succeed([
    'context' => [
        'size' => $size,
        'scene' => $scene,
        'difficulty' => $difficulty,
        'competition' => $competition,
        'assisted' => false
    ],
    'performance' => [
        'sampleSize' => $resultCount,
        'availableResults' => $availableResults,
        'sampleLimit' => 200,
        'averageMoves' => $averageMoves,
        'averageSeconds' => $averageSeconds
    ],
    'competition' => [
        'sampleSize' => $resolvedCount,
        'sampleLimit' => 200,
        'wins' => $wins,
        'losses' => $losses,
        'draws' => $draws,
        'winPercent' => $resolvedCount > 0
            ? round($wins / $resolvedCount * 100, 2)
            : null,
        'recentOutcomes' => array_slice($outcomes, 0, 10)
    ],
    'trend' => $trend,
    'rules' => [
        'Performance uses up to 200 recent matching unassisted results.',
        'Outcomes use up to 200 recent completed matching two-player matches.',
        'Both players must have unassisted results for outcome statistics.',
        'Speed compares time first, then moves.',
        'Fewest moves compares moves first, then time.',
        'Equal time and moves count as a draw.',
        'Incomplete matches are excluded from outcome statistics.'
    ]
]);