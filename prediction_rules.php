<?php
/* Rudolf | Jeremy Henry-Atohengbe | CSC 6370 */

declare(strict_types=1);

function predictionModelName(): string
{
    return 'Recent five-run mean by difficulty';
}

function predictionEstimate(
    array $history,
    int $size,
    string $difficulty
): array {
    $matching = array_values(array_filter(
        $history,
        function (array $row) use ($difficulty): bool {
            return $row['difficulty'] === $difficulty;
        }
    ));

    $recent = array_slice($matching, -5);

    if (count($recent) > 0) {
        $seconds = array_sum(array_column($recent, 'seconds')) /
            count($recent);

        return [
            'seconds' => round($seconds, 3),
            'sampleSize' => count($recent),
            'source' => 'stored_history',
            'resultIds' => array_column($recent, 'resultId')
        ];
    }

    // Initial estimates are assumptions, not measured performance.
    $secondsPerCell = [
        'easy' => 7.5,
        'normal' => 12.0,
        'hard' => 20.0
    ];

    return [
        'seconds' => round(
            $size * $size * $secondsPerCell[$difficulty],
            3
        ),
        'sampleSize' => 0,
        'source' => 'cold_start_estimate',
        'resultIds' => []
    ];
}

function predictionEvaluate(array $history, int $size): array
{
    $count = count($history);

    if ($count < 2) {
        return [
            'method' => 'Chronological replay with expanding training history',
            'sampleSize' => 0,
            'modelMaeSeconds' => null,
            'baselineMaeSeconds' => null,
            'baseline' => 'Mean of all earlier results in the same context',
            'observations' => [],
            'message' =>
                'At least two matching completed results are needed.'
        ];
    }

    // Evaluate at most the latest 20 observations.
    // Each prediction uses only observations preceding that result.
    $start = max(1, $count - 20);
    $observations = [];
    $modelError = 0.0;
    $baselineError = 0.0;

    for ($index = $start; $index < $count; $index++) {
        $training = array_slice($history, 0, $index);
        $actual = $history[$index];

        $estimate = predictionEstimate(
            $training,
            $size,
            $actual['difficulty']
        );

        $baseline = array_sum(array_column($training, 'seconds')) /
            count($training);

        $modelAbsoluteError = abs(
            $estimate['seconds'] - $actual['seconds']
        );

        $baselineAbsoluteError = abs(
            $baseline - $actual['seconds']
        );

        $modelError += $modelAbsoluteError;
        $baselineError += $baselineAbsoluteError;

        $observations[] = [
            'resultId' => $actual['resultId'],
            'difficulty' => $actual['difficulty'],
            'actualSeconds' => $actual['seconds'],
            'modelSeconds' => $estimate['seconds'],
            'baselineSeconds' => round($baseline, 3),
            'modelAbsoluteErrorSeconds' =>
                round($modelAbsoluteError, 3),
            'baselineAbsoluteErrorSeconds' =>
                round($baselineAbsoluteError, 3),
            'trainingSampleSize' => count($training),
            'difficultySampleSize' => $estimate['sampleSize'],
            'predictionSource' => $estimate['source']
        ];
    }

    $evaluated = count($observations);

    return [
        'method' => 'Chronological replay with expanding training history',
        'sampleSize' => $evaluated,
        'modelMaeSeconds' => round($modelError / $evaluated, 3),
        'baselineMaeSeconds' => round($baselineError / $evaluated, 3),
        'baseline' => 'Mean of all earlier results in the same context',
        'observations' => $observations,
        'message' =>
            'Lower mean absolute error is better. ' .
            'The model is not assumed to outperform the baseline.'
    ];
}

function predictionReport(
    array $history,
    int $size,
    int $targetSeconds
): array {
    $candidates = [];

    foreach (['easy', 'normal', 'hard'] as $difficulty) {
        $candidates[$difficulty] = predictionEstimate(
            $history,
            $size,
            $difficulty
        );
    }

    // Select the highest listed difficulty predicted to fit the target.
    // If none fits, choose easy and explicitly report that limitation.
    $selected = 'easy';
    $withinTarget = false;

    foreach (['easy', 'normal', 'hard'] as $difficulty) {
        if ($candidates[$difficulty]['seconds'] <= $targetSeconds) {
            $selected = $difficulty;
            $withinTarget = true;
        }
    }

    return [
        'model' => predictionModelName(),
        'rule' =>
            'Choose the highest difficulty whose predicted completion time ' .
            'does not exceed the requested target. If none fits, choose easy.',
        'targetSeconds' => $targetSeconds,
        'recommendedDifficulty' => $selected,
        'predictedSeconds' => $candidates[$selected]['seconds'],
        'withinTarget' => $withinTarget,
        'coldStart' => $candidates[$selected]['sampleSize'] === 0,
        'candidates' => $candidates,
        'evaluation' => predictionEvaluate($history, $size),
        'limitations' => [
            'Completed runs exclude abandoned and unfinished attempts.',
            'Elapsed time includes network delay and time away from the page.',
            'Small samples and test accounts can produce misleading estimates.',
            'Cold-start estimates are assumptions rather than measurements.',
            'Difficulty labels control shuffle depth, not optimal solution length.',
            'Predictions are estimates and do not guarantee completion time.'
        ]
    ];
}