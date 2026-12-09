<?php
/* Rudolf | Jeremy Henry-Atohengbe | CSC 6370 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>Rudolf | Christmas Story</title>

    <link rel="stylesheet" href="styles.css">
    <link rel="stylesheet" href="competitive.css">
    <link rel="stylesheet" href="story-play.css">

    <script src="puzzle.js" defer></script>
    <script src="story-play.js" defer></script>
    <script src="site.js" defer></script>
</head>
<body>
    <a class="skip-link" href="#main">Skip to story</a>

    <header class="site-header">
        <a class="brand" href="index.php">
            <span class="brand-mark" aria-hidden="true">R</span>
            <span>Rudolf <small>Reindeer Games</small></span>
        </a>

        <nav class="header-actions" aria-label="Page navigation">
            <a href="index.php">Practice</a>
            <a href="competitive.php">Competitive play</a>
            <a href="cabin.php">Your cabin</a>

            <button id="story-theme" type="button" aria-pressed="false">
                Night theme
            </button>
        </nav>
    </header>

    <main id="main">
        <section class="intro">
            <p class="eyebrow">Your choices shape the delivery</p>
            <h1>Rudolf’s Christmas journey.</h1>
            <p>
                Choose your route, complete its puzzles,
                and decide how to spend your earned magic.
            </p>
        </section>

        <p id="story-status" role="status" aria-live="polite">
            Loading your saved story.
        </p>

        <button id="story-reload" type="button">
            Reload saved story
        </button>

        <div class="story-layout">
            <aside class="panel" aria-labelledby="chapter-title">
                <p class="eyebrow">Christmas Eve</p>
                <h2 id="chapter-title">Your journey</h2>

                <p id="story-narrative"></p>
                <p id="story-path" class="help"></p>

                <div id="story-choices" class="story-choices"></div>

                <section aria-labelledby="magic-title">
                    <h3 id="magic-title">Your magic</h3>

                    <dl class="stats">
                        <div>
                            <dt>Earned</dt>
                            <dd id="magic-earned">0</dd>
                        </div>
                        <div>
                            <dt>Spent</dt>
                            <dd id="magic-spent">0</dd>
                        </div>
                        <div>
                            <dt>Balance</dt>
                            <dd id="magic-balance">0</dd>
                        </div>
                    </dl>

                    <p class="help">
                        Every completed competitive or story puzzle earns
                        3 magic points. Spending is recorded on the server.
                    </p>

                    <div class="button-stack">
                        <button id="magic-preview" type="button" disabled>
                            Preview for 5 seconds | 1 point
                        </button>

                        <button id="magic-hint" type="button" disabled>
                            Reveal a legal slide | 2 points
                        </button>
                    </div>

                    <p id="magic-effect" role="status"></p>

                    <p class="help">
                        Magic marks this story run as assisted.
                        Story runs do not enter competitive rankings.
                    </p>
                </section>
            </aside>

            <section class="panel game" aria-labelledby="story-board-title">
                <div class="game-heading">
                    <div>
                        <p class="eyebrow">Your current chapter</p>
                        <h2 id="story-board-title">Choose a route</h2>
                    </div>

                    <span id="story-run-status" class="badge">
                        Not started
                    </span>
                </div>

                <dl class="stats">
                    <div>
                        <dt>Moves</dt>
                        <dd id="story-moves">0</dd>
                    </div>
                    <div>
                        <dt>Time</dt>
                        <dd id="story-timer">00:00</dd>
                    </div>
                    <div>
                        <dt>Board</dt>
                        <dd id="story-size">Not assigned</dd>
                    </div>
                </dl>

                <label class="check-label">
                    <input id="story-chain" type="checkbox" disabled>
                    Enable chain moves
                </label>

                <p id="story-board-help" class="help">
                    Tab to a tile and press Enter or Space.
                    Arrow keys move focus between tiles.
                    Highlighted tiles can move.
                    Every individual slide counts as one move.
                </p>

                <div
                    class="board-scroll"
                    role="region"
                    aria-label="Story puzzle scrolling area"
                    tabindex="0"
                >
                    <div
                        id="story-board"
                        class="board"
                        role="group"
                        aria-label="Story sliding puzzle"
                        aria-describedby="story-board-help"
                    ></div>
                </div>

                <p id="story-message" class="message" role="status">
                    Your saved chapter will appear here.
                </p>

                <section
                    id="preview-section"
                    class="preview-section"
                    aria-labelledby="story-preview-title"
                    hidden
                >
                    <h3 id="story-preview-title">Solved-board preview</h3>

                    <p id="preview-countdown" role="status"></p>

                    <div
                        id="story-preview"
                        class="solved-preview"
                        role="img"
                        aria-label="The solved board in ascending tile order"
                    ></div>
                </section>

                <p class="save-notice">
                    Accepted moves, story choices, and magic spending are saved
                    in MySQL. Reload saved story to recover after an uncertain
                    request.
                </p>
            </section>
        </div>
    </main>

    <footer>
        <p>Rudolf | Jeremy Henry-Atohengbe | CSC 6370</p>
    </footer>

    <noscript>
        <p class="message">Enable JavaScript to play the story.</p>
    </noscript>
</body>
</html>