/* Rudolf | Jeremy Henry-Atohengbe | CSC 6370 */

(function () {
    'use strict';

    if (!document.querySelector('#competitive-board')) return;
    if (document.querySelector('#competitive-feedback')) return;

    const $ = selector => document.querySelector(selector);

    const game = document.querySelector('.game');
    const accountSummary = $('#account-summary');

    const panel = document.createElement('section');
    panel.id = 'competitive-feedback';
    panel.className = 'panel rankings';
    panel.setAttribute('aria-labelledby', 'feedback-title');

    const heading = document.createElement('h2');
    heading.id = 'feedback-title';
    heading.textContent = 'Sound and player performance';

    const actions = document.createElement('div');
    actions.className = 'header-actions';

    const soundButton = document.createElement('button');
    soundButton.type = 'button';
    soundButton.textContent = 'Start competitive sound';
    soundButton.setAttribute('aria-pressed', 'false');

    const refreshButton = document.createElement('button');
    refreshButton.type = 'button';
    refreshButton.textContent = 'Refresh my statistics';

    actions.append(soundButton, refreshButton);

    const soundStatus = document.createElement('p');
    soundStatus.className = 'help';
    soundStatus.setAttribute('role', 'status');
    soundStatus.textContent = 'Sound is off. It never starts automatically.';

    const statsStatus = document.createElement('p');
    statsStatus.setAttribute('role', 'status');
    statsStatus.textContent = 'Sign in to load your statistics.';

    const context = document.createElement('p');
    context.className = 'help';

    const summary = document.createElement('p');
    const trend = document.createElement('p');

    const tableRegion = document.createElement('div');
    tableRegion.className = 'table-scroll';
    tableRegion.tabIndex = 0;
    tableRegion.setAttribute('role', 'region');
    tableRegion.setAttribute('aria-label', 'Recent match outcomes');

    const table = document.createElement('table');
    const caption = document.createElement('caption');
    caption.textContent = 'Up to ten recent resolved match outcomes';

    const thead = document.createElement('thead');
    const headerRow = document.createElement('tr');

    for (const label of [
        'Match',
        'Outcome',
        'Your moves',
        'Other moves',
        'Your seconds',
        'Other seconds'
    ]) {
        const cell = document.createElement('th');
        cell.scope = 'col';
        cell.textContent = label;
        headerRow.append(cell);
    }

    thead.append(headerRow);

    const rows = document.createElement('tbody');
    table.append(caption, thead, rows);
    tableRegion.append(table);

    const rules = document.createElement('ul');
    rules.className = 'help';

    panel.append(
        heading,
        actions,
        soundStatus,
        statsStatus,
        context,
        summary,
        trend,
        tableRegion,
        rules
    );

    document.querySelector('main').append(panel);

    let audio = null;
    let soundOn = false;
    let soundPending = false;
    let musicTimer = null;
    let noteIndex = 0;

    const oscillators = new Set();
    const celebratedMatches = new Set();

    let previousMatch = null;
    let previousMoves = 0;
    let previousAccount = accountSummary.textContent;
    let statsRequestNumber = 0;
    let statsBusy = false;
    let refreshTimer = null;

    function signedIn() {
        return accountSummary.textContent.trim().startsWith('Signed in as ');
    }

    function currentMatchId() {
        const text = $('#match-description').textContent;
        const match = text.match(/^Match (\d+)/);

        return match ? match[1] : null;
    }

    function tone(frequency, delay = 0, duration = 0.2) {
        if (!soundOn || !audio || audio.state !== 'running') return;

        const oscillator = audio.createOscillator();
        const gain = audio.createGain();
        const start = audio.currentTime + delay;

        oscillator.type = 'sine';
        oscillator.frequency.value = frequency;

        gain.gain.setValueAtTime(0, start);
        gain.gain.linearRampToValueAtTime(0.03, start + 0.015);
        gain.gain.exponentialRampToValueAtTime(
            0.0001,
            start + duration
        );

        oscillator.connect(gain);
        gain.connect(audio.destination);

        oscillators.add(oscillator);

        oscillator.onended = () => {
            oscillators.delete(oscillator);
            oscillator.disconnect();
            gain.disconnect();
        };

        oscillator.start(start);
        oscillator.stop(start + duration + 0.02);
    }

    function stopSound() {
        soundOn = false;
        clearInterval(musicTimer);
        musicTimer = null;

        for (const oscillator of oscillators) {
            try {
                oscillator.stop();
            } catch (error) {
                // A previously scheduled oscillator may already be stopped.
            }
        }

        oscillators.clear();

        soundButton.textContent = 'Start competitive sound';
        soundButton.setAttribute('aria-pressed', 'false');
        soundStatus.textContent = 'Competitive sound is off.';
    }

    soundButton.addEventListener('click', async () => {
        if (soundPending) return;

        if (soundOn) {
            stopSound();
            return;
        }

        const AudioContextClass =
            window.AudioContext || window.webkitAudioContext;

        if (!AudioContextClass) {
            soundStatus.textContent =
                'Generated audio is unavailable in this browser.';
            return;
        }

        soundPending = true;
        soundButton.disabled = true;

        try {
            audio = audio || new AudioContextClass();
            await audio.resume();

            soundOn = true;
            soundButton.textContent = 'Stop competitive sound';
            soundButton.setAttribute('aria-pressed', 'true');
            soundStatus.textContent =
                'Music, accepted-move sounds, and victory sound are on.';

            const melody = [
                523.25, 659.25, 783.99, 659.25,
                587.33, 698.46, 880, 698.46
            ];

            musicTimer = setInterval(() => {
                if (document.hidden) return;
                if ($('#match-status').textContent.trim() !== 'playing') return;
                if (celebratedMatches.has(currentMatchId())) return;

                const time = $('#competitive-timer').textContent.split(':');
                const seconds = Number(time[0]) * 60 + Number(time[1]);

                tone(
                    melody[noteIndex % melody.length],
                    0,
                    seconds >= 30 ? 0.14 : 0.25
                );

                if (seconds >= 30) {
                    tone(261.63, 0.17, 0.12);
                }

                noteIndex++;
            }, 400);
        } catch (error) {
            stopSound();
            soundStatus.textContent =
                'Audio could not start. You can try again.';
        } finally {
            soundPending = false;
            soundButton.disabled = false;
        }
    });

    function clearStatistics() {
        context.textContent = '';
        summary.textContent = '';
        trend.textContent = '';
        rows.replaceChildren();
        rules.replaceChildren();
    }

    async function loadStatistics() {
        if (statsBusy) return;

        if (!signedIn()) {
            clearStatistics();
            statsStatus.textContent = 'Sign in to load your statistics.';
            return;
        }

        const requestNumber = ++statsRequestNumber;
        const expectedAccount = accountSummary.textContent;

        const filters = new URLSearchParams({
            size: $('#match-size').value,
            scene: $('#match-scene').value,
            difficulty: $('#match-difficulty').value,
            competition: $('#match-format').value
        });

        statsBusy = true;
        refreshButton.disabled = true;
        statsStatus.textContent = 'Loading saved player statistics.';

        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 10000);

        try {
            const response = await fetch(`player_stats.php?${filters}`, {
                credentials: 'same-origin',
                cache: 'no-store',
                signal: controller.signal,
                headers: { Accept: 'application/json' }
            });

            const payload = await response.json();

            if (
                requestNumber !== statsRequestNumber ||
                expectedAccount !== accountSummary.textContent
            ) {
                return;
            }

            if (!response.ok || payload.ok !== true) {
                throw new Error(
                    payload.error?.message || 'Statistics could not load.'
                );
            }

            const data = payload.data;
            const performance = data.performance;
            const competition = data.competition;

            clearStatistics();

            context.textContent =
                `${data.context.size} × ${data.context.size} | ` +
                `${data.context.scene} | ${data.context.difficulty} | ` +
                `${data.context.competition} | Unassisted`;

            statsStatus.textContent =
                `${performance.sampleSize} recent results used from ` +
                `${performance.availableResults} available; ` +
                `limit ${performance.sampleLimit}.`;

            summary.textContent =
                `${competition.wins} wins, ` +
                `${competition.losses} losses, ` +
                `${competition.draws} draws from ` +
                `${competition.sampleSize} resolved matches ` +
                `(up to ${competition.sampleLimit}). ` +
                (performance.sampleSize > 0
                    ? `Average: ${performance.averageMoves} moves and ` +
                      `${performance.averageSeconds} seconds.`
                    : 'No matching completed results yet.');

            if (data.trend.available) {
                trend.textContent =
                    `Recent five-run mean: ${data.trend.recentMean} ` +
                    `${data.trend.metric}. Previous five: ` +
                    `${data.trend.previousMean} ${data.trend.metric}. ` +
                    (data.trend.improvementPercent === null
                        ? ''
                        : `Improvement: ${data.trend.improvementPercent}%. `) +
                    data.trend.message;
            } else {
                trend.textContent = data.trend.message;
            }

            for (const outcome of competition.recentOutcomes) {
                const row = document.createElement('tr');

                for (const value of [
                    outcome.matchId,
                    outcome.outcome,
                    outcome.ownMoves,
                    outcome.opponentMoves,
                    Number(outcome.ownSeconds).toFixed(3),
                    Number(outcome.opponentSeconds).toFixed(3)
                ]) {
                    const cell = document.createElement('td');
                    cell.textContent = String(value);
                    row.append(cell);
                }

                rows.append(row);
            }

            for (const rule of data.rules) {
                const item = document.createElement('li');
                item.textContent = rule;
                rules.append(item);
            }
        } catch (error) {
            if (
                requestNumber === statsRequestNumber &&
                expectedAccount === accountSummary.textContent
            ) {
                clearStatistics();

                statsStatus.textContent =
                    error.name === 'AbortError'
                        ? 'Statistics timed out. Use Refresh my statistics to retry.'
                        : error.message;
            }
        } finally {
            clearTimeout(timeout);
            statsBusy = false;
            refreshButton.disabled = false;
        }
    }

    function queueStatistics() {
        clearTimeout(refreshTimer);
        refreshTimer = setTimeout(loadStatistics, 500);
    }

    function observeGame() {
        const matchId = currentMatchId();
        const moves = Number($('#competitive-moves').textContent) || 0;

        if (matchId !== previousMatch) {
            previousMatch = matchId;
            previousMoves = moves;
            game.classList.remove('is-complete');

            if (matchId) {
                queueStatistics();
            }
        } else {
            if (moves > previousMoves) {
                tone(659.25, 0, 0.09);
            }

            previousMoves = moves;
        }

        const ownCompletion =
            $('#game-message').textContent.includes(
                'Completion saved to MySQL'
            );

        const matchCompleted =
            $('#match-status').textContent.trim() === 'completed';

        if (
            matchId &&
            (ownCompletion || matchCompleted) &&
            !celebratedMatches.has(matchId)
        ) {
            celebratedMatches.add(matchId);
            game.classList.add('is-complete');

            [523.25, 659.25, 783.99, 1046.5].forEach(
                (frequency, index) => {
                    tone(frequency, index * 0.13, 0.3);
                }
            );

            queueStatistics();
        }
    }

    for (const selector of [
        '#competitive-moves',
        '#game-message',
        '#match-status',
        '#match-description'
    ]) {
        new MutationObserver(observeGame).observe($(selector), {
            childList: true,
            characterData: true,
            subtree: true
        });
    }

    new MutationObserver(() => {
        const current = accountSummary.textContent;

        if (current !== previousAccount) {
            previousAccount = current;
            statsRequestNumber++;
            clearStatistics();

            if (!signedIn()) {
                stopSound();
                statsStatus.textContent = 'Sign in to load your statistics.';
            } else {
                queueStatistics();
            }
        }
    }).observe(accountSummary, {
        childList: true,
        characterData: true,
        subtree: true
    });

    refreshButton.addEventListener('click', loadStatistics);

    for (const selector of [
        '#match-size',
        '#match-scene',
        '#match-difficulty',
        '#match-format'
    ]) {
        $(selector).addEventListener('change', () => {
            clearStatistics();
            statsStatus.textContent =
                'Filters changed. Refresh statistics for this group.';
        });
    }

    window.addEventListener('pagehide', stopSound);

    if (signedIn()) {
        queueStatistics();
    }
})();