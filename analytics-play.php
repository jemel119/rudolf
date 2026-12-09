<?php
/* Rudolf | Jeremy Henry-Atohengbe | CSC 6370 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>Rudolf | Performance Insights</title>

    <link rel="stylesheet" href="styles.css">
    <link rel="stylesheet" href="competitive.css">

    <script src="analytics-play.js" defer></script>
    <script src="site.js" defer></script>

    <style>
        .insight-layout {
            display: grid;
            grid-template-columns: 280px minmax(0, 1fr);
            gap: 24px;
            align-items: start;
            margin-top: 24px;
        }

        .insight-form label {
            display: block;
            margin: 14px 0 6px;
            font-weight: 600;
        }

        .insight-form input {
            width: 100%;
            min-height: 44px;
            padding: 10px;
            border: 1px solid var(--border);
            border-radius: 8px;
            background: var(--background);
            color: var(--text);
        }

        .insight-form button {
            width: 100%;
            margin-top: 16px;
        }

        .insight-section {
            margin-top: 24px;
        }

        #recommendation-summary,
        #recommended-match-status {
            overflow-wrap: anywhere;
        }

        @media (max-width: 850px) {
            .insight-layout {
                grid-template-columns: minmax(0, 1fr);
            }
        }
    </style>
</head>
<body>
    <a class="skip-link" href="#main">Skip to performance insights</a>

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
            <a href="social-play.php">Friends</a>
        </nav>
    </header>

    <main id="main">
        <section class="intro">
            <p class="eyebrow">Learn from your completed runs</p>
            <h1>Find your next challenge.</h1>
            <p>
                Review your performance, compare prediction errors,
                and request a match using a suggested difficulty.
            </p>
        </section>

        <p id="insight-status" role="status" aria-live="polite">
            Checking your account.
        </p>

        <button id="insight-reload" type="button">
            Reload account and report
        </button>

        <div class="insight-layout">
            <aside class="panel">
                <h2>Your next puzzle</h2>

                <form id="insight-form" class="insight-form">
                    <fieldset id="insight-fields" disabled>
                        <label for="insight-size">Board size</label>
                        <select id="insight-size">
                            <option value="3">3 × 3</option>
                            <option value="4" selected>4 × 4</option>
                            <option value="6">6 × 6</option>
                            <option value="8">8 × 8</option>
                            <option value="10">10 × 10</option>
                        </select>

                        <label for="insight-scene">Winter scene</label>
                        <select id="insight-scene">
                            <option value="forest">Snowy Forest</option>
                            <option value="stables">Reindeer Stables</option>
                            <option value="sky">Christmas Eve Sky</option>
                        </select>

                        <label for="insight-format">Competition</label>
                        <select id="insight-format">
                            <option value="speed">Speed solving</option>
                            <option value="moves">Fewest moves</option>
                        </select>

                        <label for="insight-target">
                            Target completion time in seconds
                        </label>
                        <input
                            id="insight-target"
                            type="number"
                            min="10"
                            max="7200"
                            step="1"
                            value="120"
                            required
                        >

                        <button type="submit">
                            Load performance report
                        </button>

                        <button
                            id="recommend-match"
                            type="button"
                            class="primary"
                        >
                            Recommend and find a match
                        </button>
                    </fieldset>
                </form>

                <p class="help">
                    Recommendations use your unassisted competitive results.
                    Story and collaborative puzzles are excluded.
                </p>

                <p class="help">
                    An existing waiting or active competitive match is resumed
                    before another match is created.
                </p>
            </aside>

            <section class="panel" aria-labelledby="recommendation-title">
                <p class="eyebrow">History-based recommendation</p>
                <h2 id="recommendation-title">Suggested difficulty</h2>

                <p id="recommendation-summary">
                    Load a report to see a recommendation.
                </p>

                <p id="recommendation-rule" class="help"></p>
                <p id="recommendation-context" class="help"></p>
                <p id="recommendation-sample" class="help"></p>
                <p id="recommendation-record" class="help"></p>

                <div
                    class="table-scroll"
                    role="region"
                    aria-label="Difficulty estimates scrolling area"
                    tabindex="0"
                >
                    <table>
                        <caption>
                            Predicted completion time by difficulty
                        </caption>
                        <thead>
                            <tr>
                                <th scope="col">Difficulty</th>
                                <th scope="col">Seconds</th>
                                <th scope="col">Recent runs used</th>
                                <th scope="col">Source</th>
                            </tr>
                        </thead>
                        <tbody id="candidate-rows"></tbody>
                    </table>
                </div>

                <section class="insight-section" aria-labelledby="match-title">
                    <h3 id="match-title">Requested match</h3>

                    <p id="recommended-match-status" role="status">
                        No match requested from this page yet.
                    </p>

                    <p id="match-instructions" hidden>
                        Open Competitive play and select
                        <strong>Find or resume match</strong>
                        to load this assigned match.
                    </p>

                    <a id="open-match" href="competitive.php" hidden>
                        Open competitive play
                    </a>
                </section>
            </section>
        </div>

        <section class="panel insight-section" aria-labelledby="evaluation-title">
            <p class="eyebrow">Measured evaluation</p>
            <h2 id="evaluation-title">Prediction versus baseline</h2>

            <p id="evaluation-summary">
                Evaluation appears after a report is loaded.
            </p>

            <p id="evaluation-method" class="help"></p>

            <div
                class="table-scroll"
                role="region"
                aria-label="Prediction evaluation scrolling area"
                tabindex="0"
            >
                <table>
                    <caption>
                        Later results predicted using only earlier observations.
                        All times and errors are in seconds.
                    </caption>
                    <thead>
                        <tr>
                            <th scope="col">Result ID</th>
                            <th scope="col">Difficulty</th>
                            <th scope="col">Actual</th>
                            <th scope="col">Model</th>
                            <th scope="col">Baseline</th>
                            <th scope="col">Model error</th>
                            <th scope="col">Baseline error</th>
                        </tr>
                    </thead>
                    <tbody id="evaluation-rows"></tbody>
                </table>
            </div>
        </section>

        <section class="panel insight-section" aria-labelledby="history-title">
            <h2 id="history-title">Recent matching results</h2>

            <div
                class="table-scroll"
                role="region"
                aria-label="Result history scrolling area"
                tabindex="0"
            >
                <table>
                    <caption>
                        Up to ten recent results from the selected context
                    </caption>
                    <thead>
                        <tr>
                            <th scope="col">Result ID</th>
                            <th scope="col">Difficulty</th>
                            <th scope="col">Moves</th>
                            <th scope="col">Seconds</th>
                            <th scope="col">Completed UTC</th>
                        </tr>
                    </thead>
                    <tbody id="history-rows"></tbody>
                </table>
            </div>

            <h3>What these estimates cannot establish</h3>
            <ul id="prediction-limitations"></ul>
        </section>
    </main>

    <footer>
        <p>Rudolf | Jeremy Henry-Atohengbe | CSC 6370</p>
    </footer>

    <noscript>
        <p class="message">
            Enable JavaScript to view performance insights.
        </p>
    </noscript>
</body>
</html>