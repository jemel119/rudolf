<?php
/* Rudolf | Jeremy Henry-Atohengbe | CSC 6370 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>Rudolf | Competitive Play</title>
    <link rel="stylesheet" href="styles.css">
    <link rel="stylesheet" href="competitive.css">
    <script src="puzzle.js" defer></script>
    <script src="competitive.js" defer></script>
</head>
<body>
    <a class="skip-link" href="#main">Skip to competitive play</a>

    <header class="site-header">
        <a class="brand" href="index.php">
            <span class="brand-mark" aria-hidden="true">R</span>
            <span>Rudolf <small>Reindeer Games</small></span>
        </a>

        <nav class="header-actions" aria-label="Page navigation">
            <a href="index.php">Practice</a>
            <button id="theme-toggle" type="button" aria-pressed="false">
                Night theme
            </button>
        </nav>
    </header>

    <main id="main">
        <section class="intro">
            <p class="eyebrow">One starting board. Two competitors.</p>
            <h1>Race through Christmas Eve.</h1>
            <p>
                Sign in, choose your competition, and meet another
                player on the same winter puzzle.
            </p>
        </section>

        <p id="connection-status" role="status" aria-live="polite">
            Checking your account session.
        </p>

        <section class="panel account-panel" aria-labelledby="account-title">
            <h2 id="account-title">Your account</h2>

            <p id="account-summary">Not signed in.</p>

            <div id="account-forms" class="account-forms">
                <form id="login-form">
                    <h3>Sign in</h3>

                    <label for="login-username">Username</label>
                    <input
                        id="login-username"
                        name="username"
                        autocomplete="username"
                        minlength="3"
                        maxlength="30"
                        pattern="[A-Za-z0-9_]{3,30}"
                        required
                    >

                    <label for="login-password">Password</label>
                    <input
                        id="login-password"
                        name="password"
                        type="password"
                        autocomplete="current-password"
                        required
                    >

                    <button class="primary" type="submit">
                        Sign in
                    </button>
                </form>

                <form id="register-form">
                    <h3>Create an account</h3>

                    <label for="register-name">Display name</label>
                    <input
                        id="register-name"
                        name="displayName"
                        autocomplete="nickname"
                        maxlength="60"
                        required
                    >

                    <label for="register-username">Username</label>
                    <input
                        id="register-username"
                        name="username"
                        autocomplete="username"
                        minlength="3"
                        maxlength="30"
                        pattern="[A-Za-z0-9_]{3,30}"
                        required
                    >

                    <label for="register-password">Password</label>
                    <input
                        id="register-password"
                        name="password"
                        type="password"
                        autocomplete="new-password"
                        minlength="12"
                        required
                        aria-describedby="password-help"
                    >

                    <p id="password-help" class="help">
                        Use 12 to 72 bytes. Letters, numbers, and underscores
                        are allowed in usernames.
                    </p>

                    <button class="primary" type="submit">
                        Create account
                    </button>
                </form>
            </div>

            <div class="header-actions">
                <button id="account-refresh" type="button">
                    Refresh account
                </button>
                <button id="logout" type="button" hidden>
                    Sign out
                </button>
            </div>
        </section>

        <div class="competition-layout">
            <aside class="panel" aria-labelledby="matchmaking-title">
                <h2 id="matchmaking-title">Find a match</h2>

                <form id="match-form">
                    <fieldset id="match-settings" disabled>
                        <label for="match-size">Board size</label>
                        <select id="match-size" name="size">
                            <option value="3">3 × 3</option>
                            <option value="4" selected>4 × 4</option>
                            <option value="6">6 × 6</option>
                            <option value="8">8 × 8</option>
                            <option value="10">10 × 10</option>
                        </select>

                        <label for="match-scene">Winter scene</label>
                        <select id="match-scene" name="scene">
                            <option value="forest">Snowy Forest</option>
                            <option value="stables">Reindeer Stables</option>
                            <option value="sky">Christmas Eve Sky</option>
                        </select>

                        <label for="match-difficulty">Difficulty</label>
                        <select id="match-difficulty" name="difficulty">
                            <option value="easy">Easy</option>
                            <option value="normal" selected>Normal</option>
                            <option value="hard">Hard</option>
                        </select>

                        <label for="match-format">Competition</label>
                        <select id="match-format" name="competition">
                            <option value="speed">Speed solving</option>
                            <option value="moves">Fewest moves</option>
                        </select>

                        <button class="primary" type="submit">
                            Find or resume match
                        </button>
                    </fieldset>
                </form>

                <p class="help">
                    Your existing waiting or active match is resumed first.
                    Another account must choose the same settings to join.
                </p>

                <button id="cancel-match" type="button" disabled>
                    Cancel waiting match
                </button>

                <button id="sync-match" type="button" disabled>
                    Refresh match state
                </button>

                <p class="help">
                    Server timing begins when the second player joins.
                    Each tile slide counts as one move.
                </p>
            </aside>

            <section class="panel game" aria-labelledby="competition-title">
                <div class="game-heading">
                    <div>
                        <p class="eyebrow">Competitive workshop</p>
                        <h2 id="competition-title">Your match</h2>
                    </div>
                    <span id="match-status" class="badge">No match</span>
                </div>

                <p id="match-description">
                    Sign in to find or resume a match.
                </p>

                <dl class="stats">
                    <div>
                        <dt>Your moves</dt>
                        <dd id="competitive-moves">0</dd>
                    </div>
                    <div>
                        <dt>Time</dt>
                        <dd id="competitive-timer">00:00</dd>
                    </div>
                    <div>
                        <dt>Board</dt>
                        <dd id="competitive-size">4 × 4</dd>
                    </div>
                </dl>

                <label class="check-label">
                    <input id="competitive-chain" type="checkbox">
                    Enable chain moves
                </label>

                <p id="competitive-help" class="help">
                    Tab to a tile and press Enter or Space to move.
                    Arrow keys move focus. Highlighted tiles can move.
                    A chain counts each individual slide.
                </p>

                <div
                    class="board-scroll"
                    role="region"
                    aria-label="Competitive puzzle scrolling area"
                    tabindex="0"
                >
                    <div
                        id="competitive-board"
                        class="board"
                        role="group"
                        aria-label="Competitive sliding puzzle"
                        aria-describedby="competitive-help"
                    ></div>
                </div>

                <p id="game-message" class="message" role="status">
                    No competitive board has been assigned.
                </p>

                <h3>Players</h3>
                <ul id="players" class="player-list"></ul>

                <p class="save-notice">
                    Accepted competitive moves and results are stored in MySQL.
                    An uncertain request must be refreshed before play continues.
                </p>
            </section>
        </div>

        <section class="panel rankings" aria-labelledby="rankings-title">
            <div class="game-heading">
                <div>
                    <p class="eyebrow">Matching competition group</p>
                    <h2 id="rankings-title">Leaderboard</h2>
                </div>

                <button id="refresh-rankings" type="button" disabled>
                    Refresh rankings
                </button>
            </div>

            <p id="ranking-summary" role="status">
                Sign in to load rankings.
            </p>

            <div
                class="table-scroll"
                role="region"
                aria-label="Leaderboard scrolling area"
                tabindex="0"
            >
                <table>
                    <caption id="ranking-caption">
                        Unassisted competitive results
                    </caption>
                    <thead>
                        <tr>
                            <th scope="col">Position</th>
                            <th scope="col">Player</th>
                            <th scope="col">Moves</th>
                            <th scope="col">Seconds</th>
                        </tr>
                    </thead>
                    <tbody id="ranking-rows"></tbody>
                </table>
            </div>
        </section>
    </main>

    <footer>
        <p>Rudolf | Jeremy Henry-Atohengbe | CSC 6370</p>
    </footer>

    <noscript>
        <p class="message">Enable JavaScript to use competitive play.</p>
    </noscript>
</body>
</html>