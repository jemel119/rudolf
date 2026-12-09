<?php
/* Rudolf | Jeremy Henry-Atohengbe | CSC 6370 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>Rudolf | Your Winter Cabin</title>

    <link rel="stylesheet" href="styles.css">
    <link rel="stylesheet" href="competitive.css">
    <script src="cabin.js" defer></script>

    <style>
        .site-header {
            flex-wrap: wrap;
        }

        .site-header nav {
            flex: 1 1 360px;
            justify-content: flex-end;
        }

        .cabin-layout {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 24px;
            align-items: start;
            margin-top: 24px;
        }

        .cabin-form label {
            display: block;
            margin: 14px 0 6px;
            font-weight: 600;
        }

        .cabin-form input {
            width: 100%;
            min-height: 44px;
            padding: 10px;
            border: 1px solid var(--border);
            border-radius: 8px;
            background: var(--background);
            color: var(--text);
        }

        .cabin-form button {
            margin-top: 18px;
        }

        .gift {
            padding: 16px 0;
            border-bottom: 1px solid var(--border);
        }

        .gift h3 {
            margin: 0 0 8px;
        }

        .gift p {
            margin: 8px 0;
            overflow-wrap: anywhere;
        }

        #scene-preview {
            display: block;
            width: 100%;
            max-width: 320px;
            height: auto;
            margin: 18px auto;
            border-radius: 14px;
        }

        .full-width {
            grid-column: 1 / -1;
        }

        @media (max-width: 700px) {
            .cabin-layout {
                grid-template-columns: minmax(0, 1fr);
            }
        }
    </style>
</head>
<body>
    <a class="skip-link" href="#main">Skip to cabin</a>

    <header class="site-header">
        <a class="brand" href="index.php">
            <span class="brand-mark" aria-hidden="true">R</span>
            <span>Rudolf <small>Reindeer Games</small></span>
        </a>

        <nav class="header-actions" aria-label="Page navigation">
            <a href="index.php">Practice</a>
            <a href="competitive.php">Competitive play</a>
            <a href="cabin.php" aria-current="page">Your cabin</a>
            <a href="story-play.php">Christmas story</a>
            <a href="social-play.php">Friends</a>
            <a href="analytics-play.php">Performance insights</a>
        </nav>
    </header>

    <main id="main">
        <section class="intro">
            <p class="eyebrow">Your Christmas Eve collection</p>
            <h1>Your winter cabin.</h1>
            <p>Customize your surroundings and share the gifts you earn.</p>
        </section>

        <p id="cabin-status" role="status" aria-live="polite">
            Loading your cabin.
        </p>

        <button id="reload-cabin" type="button">
            Reload saved cabin
        </button>

        <div class="cabin-layout">
            <section class="panel" aria-labelledby="appearance-title">
                <h2 id="appearance-title">Your winter style</h2>

                <form id="appearance-form" class="cabin-form">
                    <fieldset id="appearance-fields" disabled>
                        <label for="saved-theme">Saved theme</label>
                        <select id="saved-theme">
                            <option value="day">Day</option>
                            <option value="night">Night</option>
                        </select>

                        <label for="saved-scene">Saved scene</label>
                        <select id="saved-scene">
                            <option value="forest">Snowy Forest</option>
                            <option value="stables">Reindeer Stables</option>
                            <option value="sky">Christmas Eve Sky</option>
                        </select>

                        <label for="saved-size">Preferred board size</label>
                        <select id="saved-size">
                            <option value="3">3 × 3</option>
                            <option value="4">4 × 4</option>
                            <option value="6">6 × 6</option>
                            <option value="8">8 × 8</option>
                            <option value="10">10 × 10</option>
                        </select>

                        <label for="transition-mode">Theme behavior</label>
                        <select id="transition-mode">
                            <option value="manual">Use my choices</option>
                            <option value="performance">
                                Adapt to my latest completed run
                            </option>
                        </select>

                        <label for="saved-palette">Accent palette</label>
                        <select id="saved-palette">
                            <option value="evergreen">Evergreen</option>
                            <option value="cranberry">Cranberry</option>
                            <option value="gold">Golden lantern</option>
                        </select>

                        <button type="submit" class="primary">
                            Save customization
                        </button>
                    </fieldset>
                </form>
            </section>

            <section class="panel" aria-labelledby="effective-title">
                <h2 id="effective-title">Your current surroundings</h2>

                <img
                    id="scene-preview"
                    width="400"
                    height="400"
                    alt="Your effective winter scene"
                    hidden
                >

                <p id="effective-summary"></p>
                <p id="effective-reason" class="help"></p>
                <p id="cabin-statistics"></p>

                <p class="help">
                    Manual mode keeps your saved theme and scene.
                    Performance mode may override them after a completed run.
                    Your saved choices remain available when you return to
                    manual mode.
                </p>
            </section>

            <section class="panel" aria-labelledby="gifts-title">
                <h2 id="gifts-title">Achievement gifts</h2>

                <p class="help">
                    Claim an eligible gift after completing competitive puzzles.
                    Claiming the same gift again cannot create another award.
                </p>

                <div id="gift-list"></div>
            </section>

            <section class="panel" aria-labelledby="share-title">
                <h2 id="share-title">Share a gift</h2>

                <form id="share-form" class="cabin-form">
                    <fieldset id="share-fields" disabled>
                        <label for="share-gift">Your earned gift</label>
                        <select id="share-gift" required></select>

                        <label for="share-recipient">Recipient username</label>
                        <input
                            id="share-recipient"
                            pattern="[A-Za-z0-9_]{3,30}"
                            minlength="3"
                            maxlength="30"
                            required
                        >

                        <button type="submit" class="primary">
                            Share achievement
                        </button>
                    </fieldset>
                </form>

                <p class="help">
                    Sharing lets the recipient view your achievement and compare
                    it with their own. It does not transfer ownership.
                </p>
            </section>

            <section
                class="panel full-width"
                aria-labelledby="comparison-title"
            >
                <h2 id="comparison-title">Shared with you</h2>

                <p class="help">
                    Compare the sender’s earned gift with your own progress.
                    Up to 50 recent shares are shown.
                </p>

                <div id="shared-list"></div>
            </section>
        </div>
    </main>

    <footer>
        <p>Rudolf | Jeremy Henry-Atohengbe | CSC 6370</p>
    </footer>

    <noscript>
        <p class="message">Enable JavaScript to use your winter cabin.</p>
    </noscript>
</body>
</html>