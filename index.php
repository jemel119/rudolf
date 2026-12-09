<?php
/* Rudolf | Jeremy Henry-Atohengbe | CSC 6370 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>Rudolf | Reindeer Games</title>

    <link rel="stylesheet" href="styles.css">
    <link rel="stylesheet" href="competitive.css">

    <script src="puzzle.js" defer></script>
    <script src="app.js" defer></script>
    <script src="site.js" defer></script>
</head>
<body>
    <a class="skip-link" href="#main">Skip to puzzle</a>

    <header class="site-header">
        <a class="brand" href="index.php" aria-label="Rudolf home">
            <span class="brand-mark" aria-hidden="true">R</span>
            <span>Rudolf <small>Reindeer Games</small></span>
        </a>

        <button id="theme-button" type="button" aria-pressed="false">
            Night theme
        </button>
    </header>

    <main id="main">
        <section class="intro" aria-labelledby="page-title">
            <p class="eyebrow">Christmas Eve starts with one move</p>
            <h1 id="page-title">Clear the path for Rudolf.</h1>
            <p>
                Rebuild a winter scene, sharpen your strategy,
                and get ready for the Christmas Eve race.
            </p>
        </section>

        <div class="workshop">
            <aside class="panel settings" aria-labelledby="settings-title">
                <h2 id="settings-title">Your workshop</h2>

                <label for="mode">Winter scene</label>
                <select id="mode">
                    <option value="forest">Snowy Forest</option>
                    <option value="stables">Reindeer Stables</option>
                    <option value="sky">Christmas Eve Sky</option>
                </select>

                <label for="size">Board size</label>
                <select id="size">
                    <option value="3">3 × 3</option>
                    <option value="4" selected>4 × 4</option>
                    <option value="6">6 × 6</option>
                    <option value="8">8 × 8</option>
                    <option value="10">10 × 10</option>
                </select>

                <label class="check-label">
                    <input id="chain" type="checkbox">
                    Enable chain moves
                </label>

                <p class="help">
                    A chain slides every tile between your selected tile
                    and the blank in the same row or column.
                    Each tile slide counts as one move.
                </p>

                <div class="button-stack">
                    <button id="shuffle" class="primary" type="button">
                        New puzzle
                    </button>
                    <button id="reset" type="button">
                        Reset this puzzle
                    </button>
                    <button id="anchor" type="button">
                        Load one-move board
                    </button>
                </div>

                <h3>Sound</h3>

                <button id="music" type="button" aria-pressed="false">
                    Start music
                </button>

                <p id="audio-status" class="help" role="status">
                    Sound is off.
                </p>
            </aside>

            <section class="panel game" aria-labelledby="game-title">
                <div class="game-heading">
                    <div>
                        <p class="eyebrow">Practice workshop</p>
                        <h2 id="game-title">Snowy Forest</h2>
                    </div>
                    <span id="run-status" class="badge">Ready</span>
                </div>

                <dl class="stats">
                    <div>
                        <dt>Moves</dt>
                        <dd id="moves">0</dd>
                    </div>
                    <div>
                        <dt>Time</dt>
                        <dd><span id="timer">00:00</span></dd>
                    </div>
                    <div>
                        <dt>Board</dt>
                        <dd id="board-size">4 × 4</dd>
                    </div>
                </dl>

                <p id="board-help" class="help">
                    Tab to a tile and press Enter or Space to move it.
                    Arrow keys move focus between tiles.
                    Highlighted tiles can move.
                </p>

                <div
                    class="board-scroll"
                    role="region"
                    aria-label="Puzzle board scrolling area"
                    tabindex="0"
                >
                    <div
                        id="board"
                        class="board"
                        role="group"
                        aria-label="Sliding puzzle"
                        aria-describedby="board-help"
                    ></div>
                </div>

                <p id="message" class="message" role="status" aria-live="polite">
                    Preparing your puzzle.
                </p>

                <p class="save-notice">
                    Practice results stay in memory for this visit.
                    They are not saved to MySQL or entered into rankings.
                </p>
            </section>

            <aside class="panel preview" aria-labelledby="preview-title">
                <p class="eyebrow">The finished picture</p>
                <h2 id="preview-title">Your destination</h2>

                <img
                    id="preview-image"
                    width="400"
                    height="400"
                    alt="Completed winter puzzle illustration"
                >

                <h3>How to play</h3>

                <ol>
                    <li>Slide tiles into the empty space.</li>
                    <li>Arrange the numbers in ascending order.</li>
                    <li>Finish with the blank at the bottom right.</li>
                </ol>

                <p class="help">
                    New puzzles are shuffled using legal moves,
                    so every starting board is solvable.
                </p>
            </aside>
        </div>
    </main>

    <footer>
        <p>Rudolf | Jeremy Henry-Atohengbe | CSC 6370</p>
    </footer>

    <noscript>
        <p class="message">
            Enable JavaScript to play the sliding puzzle.
        </p>
    </noscript>
</body>
</html>