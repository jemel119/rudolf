<?php
/* Rudolf | Jeremy Henry-Atohengbe | CSC 6370 */

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/prediction_rules.php';

function analyticsFilters(array $data, bool $queryStrings): array
{
    requireFields(
        $data,
        ['size', 'scene', 'competition', 'targetSeconds']
    );

    if ($queryStrings) {
        foreach (['size', 'targetSeconds'] as $field) {
            if (
                !is_string($data[$field]) ||
                !preg_match('/\A[1-9][0-9]*\z/D', $data[$field])
            ) {
                fail(
                    422,
                    'INVALID_FILTER',
                    'Use a positive integer for ' . $field . '.'
                );
            }

            $parsed = filter_var(
                $data[$field],
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );

            if ($parsed === false) {
                fail(422, 'INVALID_FILTER', 'A numeric filter is out of range.');
            }

            $data[$field] = $parsed;
        }
    }

    if (
        !is_int($data['size']) ||
        !in_array($data['size'], [3, 4, 6, 8, 10], true)
    ) {
        fail(422, 'INVALID_SIZE', 'Choose a supported board size.');
    }

    if (
        !is_string($data['scene']) ||
        !in_array($data['scene'], ['forest', 'stables', 'sky'], true)
    ) {
        fail(422, 'INVALID_SCENE', 'Choose a supported scene.');
    }

    if (
        !is_string($data['competition']) ||
        !in_array($data['competition'], ['speed', 'moves'], true)
    ) {
        fail(422, 'INVALID_COMPETITION', 'Choose speed or moves.');
    }

    if (
        !is_int($data['targetSeconds']) ||
        $data['targetSeconds'] < 10 ||
        $data['targetSeconds'] > 7200
    ) {
        fail(
            422,
            'INVALID_TARGET',
            'Choose a target between 10 and 7200 seconds.'
        );
    }

    return [
        'size' => $data['size'],
        'scene' => $data['scene'],
        'competition' => $data['competition'],
        'targetSeconds' => $data['targetSeconds']
    ];
}

function analyticsHistory(
    PDO $db,
    int $userId,
    array $filters
): array {
    $parameters = [
        $userId,
        $filters['size'],
        $filters['scene'],
        $filters['competition']
    ];

    $query = $db->prepare(
        'SELECT
            id,
            difficulty,
            moves,
            elapsed_ms,
            completed_at
         FROM rudolf_results
         WHERE user_id = ?
           AND board_size = ?
           AND scene = ?
           AND competition = ?
           AND assisted = 0
         ORDER BY id DESC
         LIMIT 200'
    );

    $query->execute($parameters);
    $rows = array_reverse($query->fetchAll());
    $history = [];

    foreach ($rows as $row) {
        $history[] = [
            'resultId' => (int) $row['id'],
            'difficulty' => $row['difficulty'],
            'moves' => (int) $row['moves'],
            'seconds' => (int) $row['elapsed_ms'] / 1000,
            'completedAt' => $row['completed_at']
        ];
    }

    $countQuery = $db->prepare(
        'SELECT COUNT(*)
         FROM rudolf_results
         WHERE user_id = ?
           AND board_size = ?
           AND scene = ?
           AND competition = ?
           AND assisted = 0'
    );

    $countQuery->execute($parameters);

    return [
        'history' => $history,
        'availableCount' => (int) $countQuery->fetchColumn()
    ];
}

$userId = requireUser();
$action = $_GET['action'] ?? 'report';

if (
    !is_string($action) ||
    !in_array($action, ['report', 'recommend'], true)
) {
    fail(404, 'UNKNOWN_ACTION', 'The analytics action was not found.');
}

if ($action === 'report') {
    requireMethod('GET');

    $queryData = $_GET;
    unset($queryData['action']);

    $filters = analyticsFilters($queryData, true);
} else {
    requireMethod('POST');
    requireCsrf();

    $filters = analyticsFilters(readJson(), false);
}

$db = database();
$db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
$db->beginTransaction();

try {
    $dataset = analyticsHistory($db, $userId, $filters);
    $history = $dataset['history'];

    $report = predictionReport(
        $history,
        $filters['size'],
        $filters['targetSeconds']
    );

    $report['context'] = [
        'size' => $filters['size'],
        'scene' => $filters['scene'],
        'competition' => $filters['competition'],
        'assisted' => false,
        'source' => 'Accepted competitive results'
    ];

    $report['historyCount'] = count($history);
    $report['availableCount'] = $dataset['availableCount'];
    $report['historyLimit'] = 200;
    $report['historyOrder'] = 'Ascending result ID';
    $report['recentResults'] = array_slice($history, -10);
    $report['timestampZone'] = 'UTC';

    $recommendationId = null;

    if ($action === 'recommend') {
        $record = $db->prepare(
            'INSERT INTO rudolf_analytics (
                user_id,
                event_name,
                event_data
             ) VALUES (?, ?, ?)'
        );

        $record->execute([
            $userId,
            'difficulty_recommendation',
            json_encode([
                'model' => $report['model'],
                'context' => $report['context'],
                'targetSeconds' => $report['targetSeconds'],
                'recommendedDifficulty' =>
                    $report['recommendedDifficulty'],
                'predictedSeconds' => $report['predictedSeconds'],
                'coldStart' => $report['coldStart'],
                'historyResultIds' =>
                    array_column($history, 'resultId'),
                'candidates' => $report['candidates'],
                'evaluation' => $report['evaluation']
            ], JSON_THROW_ON_ERROR)
        ]);

        $recommendationId = (int) $db->lastInsertId();
    }

    $db->commit();
} catch (Throwable $error) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }

    throw $error;
}

succeed([
    'report' => $report,
    'recommendationId' => $recommendationId
]);