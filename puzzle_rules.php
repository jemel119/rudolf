<?php
/* Rudolf | Jeremy Henry-Atohengbe | CSC 6370
 *
 * Server-owned puzzle rules.
 * Chain operations are submitted as individual adjacent tile slides.
 */

declare(strict_types=1);

function rudolfSizes(): array
{
    return [3, 4, 6, 8, 10];
}

function rudolfSolvedBoard(int $size): array
{
    if (!in_array($size, rudolfSizes(), true)) {
        throw new InvalidArgumentException('Unsupported board size.');
    }

    $board = range(1, $size * $size - 1);
    $board[] = 0;

    return $board;
}

function rudolfValidateBoard(array $board, int $size): void
{
    $expected = rudolfSolvedBoard($size);

    if (
        array_keys($board) !== range(0, count($expected) - 1) ||
        count($board) !== count($expected)
    ) {
        throw new InvalidArgumentException('Invalid board structure.');
    }

    foreach ($board as $tile) {
        if (!is_int($tile)) {
            throw new InvalidArgumentException('Tiles must be integers.');
        }
    }

    $sorted = $board;
    sort($sorted, SORT_NUMERIC);

    $expectedSorted = $expected;
    sort($expectedSorted, SORT_NUMERIC);

    if ($sorted !== $expectedSorted) {
        throw new InvalidArgumentException('Invalid tile values.');
    }
}

function rudolfIsSolved(array $board, int $size): bool
{
    return $board === rudolfSolvedBoard($size);
}

function rudolfNeighbors(int $blank, int $size): array
{
    $row = intdiv($blank, $size);
    $column = $blank % $size;
    $neighbors = [];

    if ($row > 0) {
        $neighbors[] = $blank - $size;
    }

    if ($row < $size - 1) {
        $neighbors[] = $blank + $size;
    }

    if ($column > 0) {
        $neighbors[] = $blank - 1;
    }

    if ($column < $size - 1) {
        $neighbors[] = $blank + 1;
    }

    return $neighbors;
}

function rudolfSlide(array $board, int $size, int $tile): array
{
    if ($tile <= 0 || $tile >= $size * $size) {
        throw new InvalidArgumentException('Invalid moving tile.');
    }

    $blank = array_search(0, $board, true);
    $position = array_search($tile, $board, true);

    if (
        $blank === false ||
        $position === false ||
        !in_array($position, rudolfNeighbors($blank, $size), true)
    ) {
        throw new InvalidArgumentException('The tile is not adjacent.');
    }

    $board[$blank] = $tile;
    $board[$position] = 0;

    return $board;
}

function rudolfReplay(
    array $startingBoard,
    int $size,
    array $history
): array {
    rudolfValidateBoard($startingBoard, $size);

    if (
        count($history) > 100000 ||
        ($history !== [] &&
            array_keys($history) !== range(0, count($history) - 1))
    ) {
        throw new InvalidArgumentException('Invalid move history.');
    }

    $board = $startingBoard;

    foreach ($history as $tile) {
        if (!is_int($tile)) {
            throw new InvalidArgumentException('Moves must be tile integers.');
        }

        // A run cannot continue after its first solved state.
        if (rudolfIsSolved($board, $size)) {
            throw new InvalidArgumentException(
                'The history continues after completion.'
            );
        }

        $board = rudolfSlide($board, $size, $tile);
    }

    return $board;
}

function rudolfGeneratePuzzle(
    int $size,
    string $difficulty
): array {
    $factors = [
        'easy' => 2,
        'normal' => 6,
        'hard' => 12
    ];

    if (!isset($factors[$difficulty])) {
        throw new InvalidArgumentException('Unsupported difficulty.');
    }

    $board = rudolfSolvedBoard($size);
    $steps = $size * $size * $factors[$difficulty];
    $previousBlank = -1;
    $forwardMoves = [];

    // Every shuffle operation is legal and therefore preserves solvability.
    for ($step = 0; $step < $steps; $step++) {
        $blank = array_search(0, $board, true);

        $options = array_values(array_filter(
            rudolfNeighbors($blank, $size),
            function (int $position) use ($previousBlank): bool {
                return $position !== $previousBlank;
            }
        ));

        $next = $options[random_int(0, count($options) - 1)];
        $tile = $board[$next];

        $forwardMoves[] = $tile;
        $board = rudolfSlide($board, $size, $tile);
        $previousBlank = $blank;
    }

    if (rudolfIsSolved($board, $size)) {
        $blank = array_search(0, $board, true);
        $next = rudolfNeighbors($blank, $size)[0];
        $tile = $board[$next];

        $forwardMoves[] = $tile;
        $board = rudolfSlide($board, $size, $tile);
    }

    $distance = 0;

    foreach ($board as $position => $tile) {
        if ($tile === 0) {
            continue;
        }

        $target = $tile - 1;

        $distance += abs(
            intdiv($position, $size) - intdiv($target, $size)
        );

        $distance += abs(
            ($position % $size) - ($target % $size)
        );
    }

    return [
        'board' => $board,
        'solution' => array_reverse($forwardMoves),
        // Manhattan distance is a lower bound, not an optimal solution length.
        'rating' => $distance,
        'shuffleSlides' => count($forwardMoves)
    ];
}