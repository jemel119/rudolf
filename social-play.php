<?php
/* Rudolf | Jeremy Henry-Atohengbe | CSC 6370 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>Rudolf | Friends and Shared Challenges</title>

    <link rel="stylesheet" href="styles.css">
    <link rel="stylesheet" href="competitive.css">
    <link rel="stylesheet" href="social-play.css">

    <script src="puzzle.js" defer></script>
    <script src="social-play.js" defer></script>
    <script src="site.js" defer></script>
</head>
<body>
    <a class="skip-link" href="#main">Skip to shared workshop</a>

    <header class="site-header">
        <a class="brand" href="index.php">
            <span class="brand-mark" aria-hidden="true">R</span>
            <span>Rudolf <small>Reindeer Games</small></span>
        </a>

        <nav class="header-actions" aria-label="Page navigation">
            <a href="index.php">Practice</a>
            <a href="competitive.php">Competitive play</a>
            <a href="cabin.php">Your cabin</a>
            <a href="story-play.php">Christmas story</a>
        </nav>
    </header>

    <main id="main">
        <section class="intro">
            <p class="eyebrow">Two players. One shared board.</p>
            <h1>Bring a friend to the workshop.</h1>
            <p>
                Establish a friendship, share a winter challenge,
                and solve its puzzle together.
            </p>
        </section>

        <p id="social-status" role="status" aria-live="polite">
            Loading your social workshop.
        </p>

        <button id="social-reload" type="button">
            Reload social workshop
        </button>

        <div class="social-layout">
            <aside class="panel" aria-labelledby="friends-title">
                <h2 id="friends-title">Your friends</h2>

                <form id="friend-form" class="social-form">
                    <fieldset id="friend-fields" disabled>
                        <label for="friend-username">Friend’s username</label>
                        <input
                            id="friend-username"
                            autocomplete="off"
                            pattern="[A-Za-z0-9_]{3,30}"
                            minlength="3"
                            maxlength="30"
                            required
                        >

                        <button type="submit" class="primary">
                            Send friend request
                        </button>
                    </fieldset>
                </form>

                <div id="friend-list" class="social-list"></div>

                <h3>Share a challenge</h3>

                <form id="challenge-form" class="social-form">
                    <fieldset id="challenge-fields" disabled>
                        <label for="challenge-friend">Accepted friend</label>
                        <select id="challenge-friend" required></select>

                        <label for="challenge-size">Board size</label>
                        <select id="challenge-size">
                            <option value="3">3 × 3</option>
                            <option value="4" selected>4 × 4</option>
                            <option value="6">6 × 6</option>
                            <option value="8">8 × 8</option>
                            <option value="10">10 × 10</option>
                        </select>

                        <label for="challenge-scene">Winter scene</label>
                        <select id="challenge-scene">
                            <option value="forest">Snowy Forest</option>
                            <option value="stables">Reindeer Stables</option>
                            <option value="sky">Christmas Eve Sky</option>
                        </select>

                        <label for="challenge-difficulty">Difficulty</label>
                        <select id="challenge-difficulty">
                            <option value="easy">Easy</option>
                            <option value="normal" selected>Normal</option>
                            <option value="hard">Hard</option>
                        </select>

                        <button type="submit" class="primary">
                            Share collaborative challenge
                        </button>
                    </fieldset>
                </form>
            </aside>

            <section class="panel game" aria-labelledby="shared-title">
                <div class="game-heading">
                    <div>
                        <p class="eyebrow">Collaborative workshop</p>
                        <h2 id="shared-title">Your shared puzzle</h2>
                    </div>

                    <span id="shared-status" class="badge">
                        No challenge
                    </span>
                </div>

                <label for="shared-selector">Your recent challenges</label>
                <select id="shared-selector" disabled>
                    <option value="">No challenges available</option>
                </select>

                <div class="header-actions shared-actions">
                    <button id="refresh-challenge" type="button" disabled>
                        Refresh shared board
                    </button>

                    <button id="join-challenge" type="button" disabled>
                        Accept and start challenge
                    </button>
                </div>

                <p id="shared-description">
                    Sign in through Competitive play to continue.
                </p>

                <dl class="stats">
                    <div>
                        <dt>Shared moves</dt>
                        <dd id="shared-moves">0</dd>
                    </div>
                    <div>
                        <dt>Time</dt>
                        <dd id="shared-timer">00:00</dd>
                    </div>
                    <div>
                        <dt>Revision</dt>
                        <dd id="shared-revision">0</dd>
                    </div>
                </dl>

                <label class="check-label">
                    <input id="shared-chain" type="checkbox" disabled>
                    Enable chain moves
                </label>

                <p id="shared-help" class="help">
                    Both players change this same board.
                    Tab to a tile and press Enter or Space to move.
                    Arrow keys move focus.
                    Each individual slide counts as one move.
                </p>

                <div
                    class="board-scroll"
                    role="region"
                    aria-label="Shared puzzle scrolling area"
                    tabindex="0"
                >
                    <div
                        id="shared-board"
                        class="board"
                        role="group"
                        aria-label="Collaborative sliding puzzle"
                        aria-describedby="shared-help"
                    ></div>
                </div>

                <p id="shared-message" class="message" role="status">
                    Share or select a challenge to begin.
                </p>

                <p class="save-notice">
                    The server owns the board and revision.
                    Stale moves are rejected and must be refreshed.
                    Collaborative results do not enter competitive rankings
                    or earn story magic.
                </p>
            </section>
        </div>
    </main>

    <footer>
        <p>Rudolf | Jeremy Henry-Atohengbe | CSC 6370</p>
    </footer>

    <noscript>
        <p class="message">Enable JavaScript to use shared challenges.</p>
    </noscript>
</body>
</html>