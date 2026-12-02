/* Rudolf | Jeremy Henry-Atohengbe | CSC 6370 */

(function () {
    'use strict';

    const Puzzle = window.RudolfPuzzle;
    const $ = selector => document.querySelector(selector);

    const ui = {
        connection: $('#connection-status'),
        accountSummary: $('#account-summary'),
        accountForms: $('#account-forms'),
        login: $('#login-form'),
        register: $('#register-form'),
        accountRefresh: $('#account-refresh'),
        logout: $('#logout'),
        matchForm: $('#match-form'),
        settings: $('#match-settings'),
        size: $('#match-size'),
        scene: $('#match-scene'),
        difficulty: $('#match-difficulty'),
        format: $('#match-format'),
        cancel: $('#cancel-match'),
        sync: $('#sync-match'),
        board: $('#competitive-board'),
        chain: $('#competitive-chain'),
        moves: $('#competitive-moves'),
        timer: $('#competitive-timer'),
        boardSize: $('#competitive-size'),
        status: $('#match-status'),
        description: $('#match-description'),
        message: $('#game-message'),
        players: $('#players'),
        rankings: $('#refresh-rankings'),
        rankingSummary: $('#ranking-summary'),
        rankingCaption: $('#ranking-caption'),
        rankingRows: $('#ranking-rows'),
        theme: $('#theme-toggle')
    };

    const sceneNames = {
        forest: 'Snowy Forest',
        stables: 'Reindeer Stables',
        sky: 'Christmas Eve Sky'
    };

    let user = null;
    let csrfToken = null;
    let match = null;
    let state = null;
    let busy = false;
    let uncertain = false;
    let pollTimer = null;
    let generation = 0;

    class ApiError extends Error {
        constructor(message, code, status) {
            super(message);
            this.code = code;
            this.status = status;
        }
    }

    async function api(path, body) {
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 10000);

        try {
            const response = await fetch(path, {
                method: body === undefined ? 'GET' : 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                signal: controller.signal,
                headers: body === undefined
                    ? { Accept: 'application/json' }
                    : {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': csrfToken || ''
                    },
                body: body === undefined
                    ? undefined
                    : JSON.stringify(body)
            });

            let payload;

            try {
                payload = await response.json();
            } catch (error) {
                throw new ApiError(
                    'The server returned an unreadable response.',
                    'UNREADABLE_RESPONSE',
                    response.status
                );
            }

            if (!response.ok || payload.ok !== true) {
                throw new ApiError(
                    payload.error?.message || 'The request failed.',
                    payload.error?.code || 'REQUEST_FAILED',
                    response.status
                );
            }

            return payload.data;
        } catch (error) {
            if (error instanceof ApiError) {
                throw error;
            }

            throw new ApiError(
                error.name === 'AbortError'
                    ? 'The request timed out.'
                    : 'The server could not be reached.',
                'CONNECTION_UNCERTAIN',
                0
            );
        } finally {
            clearTimeout(timeout);
        }
    }

    function openMatch() {
        return match &&
            ['waiting', 'playing'].includes(match.status);
    }

    function canPlay() {
        return Boolean(
            user &&
            match?.status === 'playing' &&
            match.session?.status === 'playing' &&
            state &&
            !busy &&
            !uncertain
        );
    }

    function updateControls() {
        ui.settings.disabled =
            !user || busy || uncertain || Boolean(openMatch());

        ui.cancel.disabled =
            !user || busy || uncertain || match?.status !== 'waiting';

        ui.sync.disabled = !user || !match || busy;
        ui.chain.disabled = !canPlay();
        ui.logout.disabled = busy;
        ui.accountRefresh.disabled = busy;
        ui.rankings.disabled = !user || busy;

        for (const button of ui.accountForms.querySelectorAll('button')) {
            button.disabled = busy || !csrfToken;
        }

        for (const tile of ui.board.querySelectorAll('button')) {
            tile.disabled = !canPlay();
        }

        ui.accountForms.hidden = Boolean(user);
        ui.logout.hidden = !user;
    }

    function stopPolling() {
        clearTimeout(pollTimer);
        pollTimer = null;
    }

    function resetCompetition() {
        generation++;
        stopPolling();
        match = null;
        state = null;
        uncertain = false;

        ui.board.replaceChildren();
        ui.players.replaceChildren();
        ui.rankingRows.replaceChildren();
        ui.moves.textContent = '0';
        ui.timer.textContent = '00:00';
        ui.status.textContent = 'No match';
        ui.description.textContent = 'Find or resume a competitive match.';
        ui.message.textContent = 'No competitive board has been assigned.';
        ui.rankingSummary.textContent = 'Refresh to load rankings.';
    }

    function showError(error, target = ui.connection) {
        target.textContent = error.message;

        if (error.status === 401) {
            user = null;
            resetCompetition();
            ui.accountSummary.textContent = 'Your session ended. Sign in again.';
        }

        updateControls();
    }

    function picture(scene) {
        let sky;
        let artwork;

        if (scene === 'stables') {
            sky = '#bdd7df';
            artwork = `
                <path d="M40 180 L200 60 L360 180Z" fill="#653e3b"/>
                <path d="M65 175 H335 V335 H65Z" fill="#a94440"/>
                <path d="M40 180 L200 60 L360 180"
                      fill="none" stroke="#fff4df" stroke-width="14"/>
                <path d="M150 220 H250 V335 H150Z" fill="#e7bd7c"/>
                <path d="M200 220 V335 M150 220 L250 335
                         M250 220 L150 335"
                      stroke="#795438" stroke-width="6"/>
                <circle cx="200" cy="170" r="24"
                        fill="none" stroke="#2d674c" stroke-width="12"/>
                <path d="M90 220 H125 V265 H90Z
                         M275 220 H310 V265 H275Z" fill="#ffe4a4"/>
            `;
        } else if (scene === 'sky') {
            sky = '#15334f';
            artwork = `
                <circle cx="315" cy="78" r="35" fill="#ffe7a8"/>
                <g fill="#fff0c0">
                    <circle cx="50" cy="60" r="4"/>
                    <circle cx="140" cy="100" r="4"/>
                    <circle cx="225" cy="40" r="3"/>
                    <circle cx="355" cy="185" r="4"/>
                    <circle cx="70" cy="210" r="3"/>
                </g>
                <path d="M70 155 H150 L170 190 H95Z" fill="#c95349"/>
                <path d="M80 205 H175 Q190 205 190 187"
                      fill="none" stroke="#efcc81" stroke-width="6"/>
                <path d="M160 165 L245 145"
                      stroke="#efcc81" stroke-width="3"/>
                <ellipse cx="265" cy="145" rx="25" ry="13"
                         fill="#bc956c"/>
                <path d="M280 145 L295 120 M295 120 L285 100
                         M295 120 L307 104 M250 151 L239 174
                         M270 151 L283 174"
                      stroke="#bc956c" stroke-width="6" fill="none"/>
                <circle cx="302" cy="124" r="5" fill="#ff7065"/>
                <path d="M0 330 L60 270 L120 330
                         L200 255 L280 330 L340 280 L400 330Z"
                      fill="#647d94"/>
            `;
        } else {
            sky = '#bbdce1';
            artwork = `
                <circle cx="320" cy="75" r="34" fill="#fff0cc"/>
                <g fill="#285a4b" stroke="#e8f1e9" stroke-width="7">
                    <path d="M80 110 L20 285 H140Z"/>
                    <path d="M195 55 L110 310 H280Z"/>
                    <path d="M320 135 L260 300 H380Z"/>
                </g>
                <g stroke="#785c45" stroke-width="10">
                    <path d="M80 280 V330"/>
                    <path d="M195 290 V340"/>
                    <path d="M320 285 V330"/>
                </g>
            `;
        }

        const svg = `
            <svg xmlns="http://www.w3.org/2000/svg"
                 width="400" height="400" viewBox="0 0 400 400">
                <rect width="400" height="400" fill="${sky}"/>
                <path d="M0 330 Q100 310 200 335 T400 325 V400 H0Z"
                      fill="#eaf1ed"/>
                ${artwork}
            </svg>
        `;

        return `data:image/svg+xml;charset=utf-8,${encodeURIComponent(svg)}`;
    }

    function renderBoard(focusIndex = null) {
        if (!state || !match) {
            ui.board.replaceChildren();
            return;
        }

        const fragment = document.createDocumentFragment();

        ui.board.style.setProperty('--size', state.size);
        ui.board.style.setProperty(
            '--picture',
            `url("${picture(match.scene)}")`
        );

        state.board.forEach((tile, index) => {
            const row = Math.floor(index / state.size);
            const column = index % state.size;

            if (tile === 0) {
                const blank = document.createElement('div');
                blank.className = 'blank';
                blank.setAttribute('role', 'img');
                blank.setAttribute(
                    'aria-label',
                    `Empty space, row ${row + 1}, column ${column + 1}`
                );
                fragment.append(blank);
                return;
            }

            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'tile';
            button.dataset.index = String(index);

            const legal = Puzzle.legalPath(
                state.board,
                state.size,
                index,
                ui.chain.checked
            ).length > 0;

            button.classList.toggle('movable', legal);
            button.setAttribute(
                'aria-label',
                `Tile ${tile}, row ${row + 1}, column ${column + 1}. ` +
                (legal ? 'Can move.' : 'Cannot move.')
            );

            const target = tile - 1;

            button.style.backgroundPosition =
                `${target % state.size * 100 / (state.size - 1)}% ` +
                `${Math.floor(target / state.size) * 100 / (state.size - 1)}%`;

            const label = document.createElement('span');
            label.className = 'tile-number';
            label.textContent = String(tile);
            label.setAttribute('aria-hidden', 'true');

            button.append(label);
            fragment.append(button);
        });

        ui.board.replaceChildren(fragment);
        updateControls();

        if (focusIndex !== null) {
            const tile = ui.board.querySelector(
                `[data-index="${focusIndex}"]`
            );

            if (tile && !tile.disabled) {
                tile.focus({ preventScroll: true });
            } else {
                ui.sync.focus({ preventScroll: true });
            }
        }
    }

    function applyMatch(next, focusIndex = null) {
        if (
            match?.id === next.id &&
            (
                next.revision < match.revision ||
                (
                    next.session &&
                    match.session &&
                    next.session.revision < match.session.revision
                )
            )
        ) {
            return;
        }

        const previousSessionRevision = match?.session?.revision;
        const previousSessionId = match?.session?.id;

        match = next;

        ui.size.value = String(match.size);
        ui.scene.value = match.scene;
        ui.difficulty.value = match.difficulty;
        ui.format.value = match.competition;

        ui.status.textContent = match.status;
        ui.boardSize.textContent = `${match.size} × ${match.size}`;
        ui.description.textContent =
            `Match ${match.id} | ${sceneNames[match.scene]} | ` +
            `${match.difficulty} | ` +
            (match.competition === 'speed' ? 'Speed solving' : 'Fewest moves');

        const players = document.createDocumentFragment();

        for (const player of match.players) {
            const item = document.createElement('li');

            item.textContent =
                `${player.displayName}` +
                (player.userId === user.id ? ' (you)' : '') +
                `: ${player.moves} moves, ${player.status}` +
                (player.result
                    ? `, ${(player.result.elapsedMs / 1000).toFixed(3)} seconds`
                    : '');

            players.append(item);
        }

        ui.players.replaceChildren(players);

        if (match.session) {
            state = {
                size: match.size,
                board: match.session.board.slice(),
                moves: match.session.moves,
                status: match.session.status
            };

            ui.moves.textContent = String(state.moves);

            if (
                previousSessionId !== match.session.id ||
                previousSessionRevision !== match.session.revision ||
                !ui.board.childElementCount
            ) {
                renderBoard(focusIndex);
            }
        } else {
            state = null;
            ui.board.replaceChildren();
        }

        updateControls();
        updateTimer();
    }

    function updateTimer() {
        if (!match?.startedAt) {
            ui.timer.textContent = '00:00';
            return;
        }

        const own = match.players.find(player => player.userId === user?.id);

        let elapsed = own?.result?.elapsedMs;

        if (elapsed === undefined) {
            const starts = Date.parse(
                match.startedAt.replace(' ', 'T') + 'Z'
            );

            elapsed = Math.max(0, Date.now() - starts);
        }

        const seconds = Math.floor(elapsed / 1000);

        ui.timer.textContent =
            `${String(Math.floor(seconds / 60)).padStart(2, '0')}:` +
            `${String(seconds % 60).padStart(2, '0')}`;
    }

    async function readMatch(id) {
        const data = await api(
            `matches.php?action=get&id=${encodeURIComponent(id)}`
        );

        return data.match;
    }

    function schedulePoll() {
        stopPolling();

        if (!user || !openMatch() || uncertain) {
            return;
        }

        const expectedGeneration = generation;
        const id = match.id;

        pollTimer = setTimeout(async () => {
            try {
                if (!busy && !document.hidden) {
                    const next = await readMatch(id);

                    if (
                        generation === expectedGeneration &&
                        match?.id === id &&
                        !busy &&
                        !uncertain
                    ) {
                        applyMatch(next);
                        ui.connection.textContent = 'Match state synchronized.';
                    }
                }
            } catch (error) {
                if (generation === expectedGeneration) {
                    showError(error);
                }
            } finally {
                if (generation === expectedGeneration) {
                    schedulePoll();
                }
            }
        }, 1500);
    }

    async function refreshAccount() {
        if (busy) return;

        busy = true;
        updateControls();

        try {
            const data = await api('auth.php?action=session');

            resetCompetition();
            user = data.user;
            csrfToken = data.csrfToken;

            ui.accountSummary.textContent = user
                ? `Signed in as ${user.display_name} (${user.username}).`
                : 'Not signed in.';

            ui.connection.textContent = user
                ? 'Account ready. Find or resume your match.'
                : 'Account connection ready.';
        } catch (error) {
            showError(error);
        } finally {
            busy = false;
            updateControls();
        }
    }

    async function submitAccount(event, action) {
        event.preventDefault();

        if (busy || !csrfToken) return;

        const form = event.currentTarget;
        const values = new FormData(form);
        const password = String(values.get('password'));

        if (
            action === 'register' &&
            new TextEncoder().encode(password).length > 72
        ) {
            ui.connection.textContent = 'The password exceeds 72 bytes.';
            return;
        }

        const body = {
            username: String(values.get('username')),
            password
        };

        if (action === 'register') {
            body.displayName = String(values.get('displayName'));
        }

        busy = true;
        updateControls();

        try {
            const data = await api(`auth.php?action=${action}`, body);

            resetCompetition();
            user = data.user;
            csrfToken = data.csrfToken;
            ui.accountSummary.textContent =
                `Signed in as ${user.display_name} (${user.username}).`;
            ui.connection.textContent = 'Signed in successfully.';
            form.reset();
        } catch (error) {
            showError(error);
        } finally {
            form.querySelector('input[type="password"]').value = '';
            busy = false;
            updateControls();
        }
    }

    ui.login.addEventListener('submit', event => {
        submitAccount(event, 'login');
    });

    ui.register.addEventListener('submit', event => {
        submitAccount(event, 'register');
    });

    ui.accountRefresh.addEventListener('click', refreshAccount);

    ui.logout.addEventListener('click', async () => {
        if (busy) return;

        busy = true;
        updateControls();

        try {
            const data = await api('auth.php?action=logout', {});

            user = null;
            csrfToken = data.csrfToken;
            resetCompetition();
            ui.accountSummary.textContent = 'Not signed in.';
            ui.connection.textContent = 'Signed out.';
        } catch (error) {
            showError(error);
            ui.connection.textContent +=
                ' Use Refresh account to check whether sign-out completed.';
        } finally {
            busy = false;
            updateControls();
        }
    });

    ui.matchForm.addEventListener('submit', async event => {
        event.preventDefault();

        if (!user || busy || uncertain) return;

        busy = true;
        stopPolling();
        updateControls();

        try {
            const data = await api('matches.php?action=find', {
                size: Number(ui.size.value),
                scene: ui.scene.value,
                difficulty: ui.difficulty.value,
                competition: ui.format.value
            });

            const next = await readMatch(data.matchId);
            applyMatch(next);

            ui.message.textContent = next.status === 'waiting'
                ? 'Waiting for another player with the same settings.'
                : 'Match ready. Your server timer is running.';

            ui.connection.textContent = 'Match loaded.';
        } catch (error) {
            showError(error);
            ui.connection.textContent +=
                ' Find or resume again to recover the existing match.';
        } finally {
            busy = false;
            updateControls();
            schedulePoll();
        }
    });

    ui.cancel.addEventListener('click', async () => {
        if (!match || busy || uncertain) return;

        busy = true;
        stopPolling();
        updateControls();

        try {
            await api('matches.php?action=cancel', {
                matchId: match.id
            });

            applyMatch(await readMatch(match.id));
            ui.message.textContent = 'Waiting match cancelled.';
        } catch (error) {
            uncertain = true;
            showError(error);
            ui.message.textContent =
                'Cancellation was not confirmed. Refresh match state.';
        } finally {
            busy = false;
            updateControls();
        }
    });

    ui.sync.addEventListener('click', async () => {
        if (!match || busy) return;

        busy = true;
        stopPolling();
        updateControls();

        try {
            const next = await readMatch(match.id);
            uncertain = false;
            applyMatch(next);
            ui.message.textContent =
                'Authoritative match state restored. Accepted results are shown below.';
        } catch (error) {
            uncertain = true;
            showError(error);
        } finally {
            busy = false;
            updateControls();
            schedulePoll();
        }
    });

    ui.board.addEventListener('click', async event => {
        const tile = event.target.closest('button[data-index]');

        if (!tile || !canPlay()) return;

        const index = Number(tile.dataset.index);
        const proposal = Puzzle.move(state, index, ui.chain.checked);

        if (!proposal.accepted) {
            ui.message.textContent = 'Choose a highlighted tile.';
            return;
        }

        const oldBlank = state.board.indexOf(0);

        busy = true;
        stopPolling();
        updateControls();
        ui.message.textContent = 'Saving your move.';

        try {
            const data = await api('games.php?action=move', {
                sessionId: match.session.id,
                revision: match.session.revision,
                tiles: proposal.slides
            });

            // Only acknowledged server state becomes the displayed state.
            const accepted = data.session;

            match.session = {
                id: accepted.id,
                board: accepted.board,
                moves: accepted.moves,
                assisted: accepted.assisted,
                revision: accepted.revision,
                status: accepted.status
            };

            state = {
                size: accepted.size,
                board: accepted.board.slice(),
                moves: accepted.moves,
                status: accepted.status
            };

            const own = match.players.find(player => player.userId === user.id);

            if (own) {
                own.moves = accepted.moves;
                own.status = accepted.status;
                own.result = accepted.result;
            }

            ui.moves.textContent = String(accepted.moves);
            ui.message.textContent = accepted.result
                ? 'Completion saved to MySQL. Refresh rankings to see your result.'
                : 'Move saved.';

            busy = false;
            renderBoard(oldBlank);
            updateTimer();
        } catch (error) {
            uncertain = true;
            showError(error);

            ui.message.textContent =
                'The move outcome needs confirmation. Refresh match state ' +
                'before continuing. Do not submit the same move again.';
        } finally {
            busy = false;
            updateControls();
            schedulePoll();
        }
    });

    ui.board.addEventListener('keydown', event => {
        const tile = event.target.closest('button[data-index]');
        if (!tile) return;

        const directions = {
            ArrowLeft: [0, -1],
            ArrowRight: [0, 1],
            ArrowUp: [-1, 0],
            ArrowDown: [1, 0]
        };

        const direction = directions[event.key];
        if (!direction) return;

        event.preventDefault();

        const index = Number(tile.dataset.index);
        let row = Math.floor(index / state.size);
        let column = index % state.size;

        while (true) {
            row += direction[0];
            column += direction[1];

            if (
                row < 0 || column < 0 ||
                row >= state.size || column >= state.size
            ) {
                return;
            }

            const next = ui.board.querySelector(
                `[data-index="${row * state.size + column}"]`
            );

            if (next) {
                next.focus();
                return;
            }
        }
    });

    ui.chain.addEventListener('change', () => renderBoard());

    ui.rankings.addEventListener('click', async () => {
        if (!user || busy) return;

        busy = true;
        updateControls();
        ui.rankingSummary.textContent = 'Loading saved rankings.';

        try {
            const filters = new URLSearchParams({
                size: ui.size.value,
                scene: ui.scene.value,
                difficulty: ui.difficulty.value,
                competition: ui.format.value,
                assisted: '0'
            });

            const data = await api(`leaderboard.php?${filters}`);
            const fragment = document.createDocumentFragment();

            for (const entry of data.entries) {
                const row = document.createElement('tr');

                for (const value of [
                    entry.position,
                    entry.displayName,
                    entry.moves,
                    (entry.elapsedMs / 1000).toFixed(3)
                ]) {
                    const cell = document.createElement('td');
                    cell.textContent = String(value);
                    row.append(cell);
                }

                fragment.append(row);
            }

            ui.rankingRows.replaceChildren(fragment);
            ui.rankingCaption.textContent =
                `${data.filters.size} × ${data.filters.size} | ` +
                `${sceneNames[data.filters.scene]} | ` +
                `${data.filters.difficulty} | ` +
                `${data.filters.competition} | Unassisted`;

            ui.rankingSummary.textContent =
                `${data.summary.resultCount} saved results from ` +
                `${data.summary.playerCount} players. ` +
                `Showing ${data.returnedCount} results, up to ${data.limit}.`;
        } catch (error) {
            ui.rankingRows.replaceChildren();
            showError(error, ui.rankingSummary);
        } finally {
            busy = false;
            updateControls();
        }
    });

    ui.theme.addEventListener('click', () => {
        const night = document.body.dataset.theme !== 'night';

        document.body.dataset.theme = night ? 'night' : 'day';
        ui.theme.textContent = night ? 'Day theme' : 'Night theme';
        ui.theme.setAttribute('aria-pressed', String(night));
    });

    window.addEventListener('pagehide', () => {
        generation++;
        stopPolling();
    });

    window.addEventListener('pageshow', event => {
        if (event.persisted) {
            refreshAccount();
        }
    });

    setInterval(updateTimer, 250);
    refreshAccount();
})();