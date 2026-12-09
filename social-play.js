/* Rudolf | Jeremy Henry-Atohengbe | CSC 6370 */

(function () {
    'use strict';

    const Puzzle = window.RudolfPuzzle;
    const $ = selector => document.querySelector(selector);

    const ui = {
        status: $('#social-status'),
        reload: $('#social-reload'),
        friendForm: $('#friend-form'),
        friendFields: $('#friend-fields'),
        friendUsername: $('#friend-username'),
        friends: $('#friend-list'),
        challengeForm: $('#challenge-form'),
        challengeFields: $('#challenge-fields'),
        friend: $('#challenge-friend'),
        size: $('#challenge-size'),
        scene: $('#challenge-scene'),
        difficulty: $('#challenge-difficulty'),
        selector: $('#shared-selector'),
        refresh: $('#refresh-challenge'),
        join: $('#join-challenge'),
        description: $('#shared-description'),
        runStatus: $('#shared-status'),
        moves: $('#shared-moves'),
        timer: $('#shared-timer'),
        revision: $('#shared-revision'),
        chain: $('#shared-chain'),
        board: $('#shared-board'),
        message: $('#shared-message'),
        game: document.querySelector('.game')
    };

    const sceneNames = {
        forest: 'Snowy Forest',
        stables: 'Reindeer Stables',
        sky: 'Christmas Eve Sky'
    };

    let account = null;
    let token = null;
    let challenge = null;
    let busy = false;
    let uncertain = false;

    let generation = 0;
    let pollTimer = null;
    let receivedAt = performance.now();
    let serverTime = 0;

    class ApiError extends Error {
        constructor(message, status = 0) {
            super(message);
            this.status = status;
        }
    }

    async function request(path, body) {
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
                        'X-CSRF-Token': token || ''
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
                    'The server response could not be read.',
                    response.status
                );
            }

            if (!response.ok || payload.ok !== true) {
                throw new ApiError(
                    payload.error?.message || 'The request failed.',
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
                    : 'The server could not be reached.'
            );
        } finally {
            clearTimeout(timeout);
        }
    }

    function canPlay() {
        return Boolean(
            account &&
            challenge?.status === 'playing' &&
            !busy &&
            !uncertain
        );
    }

    function controls() {
        const blocked = busy || uncertain || !account;

        ui.reload.disabled = busy;
        ui.friendFields.disabled = blocked;

        ui.challengeFields.disabled =
            blocked || ui.friend.options.length === 0;

        ui.selector.disabled =
            blocked || !ui.selector.value;

        ui.refresh.disabled = busy || !account || !challenge;

        ui.join.disabled =
            blocked ||
            challenge?.status !== 'invited' ||
            challenge?.recipientId !== account?.id;

        ui.chain.disabled = !canPlay();

        for (const button of ui.friends.querySelectorAll('button')) {
            button.disabled = blocked;
        }

        for (const button of ui.board.querySelectorAll('button')) {
            button.disabled = !canPlay();
        }
    }

    function stopPolling() {
        clearTimeout(pollTimer);
        pollTimer = null;
    }

    function beginAction() {
        generation++;
        stopPolling();
        busy = true;
        controls();
    }

    function clearChallenge() {
        challenge = null;
        ui.board.replaceChildren();
        ui.moves.textContent = '0';
        ui.timer.textContent = '00:00';
        ui.revision.textContent = '0';
        ui.runStatus.textContent = 'No challenge';
        ui.description.textContent =
            'Share a challenge with an accepted friend.';
        ui.game.classList.remove('is-complete');
    }

    function clearAccount() {
        account = null;
        token = null;
        generation++;
        stopPolling();

        clearChallenge();
        ui.friends.replaceChildren();
        ui.friend.replaceChildren();
        ui.selector.replaceChildren();

        const option = document.createElement('option');
        option.value = '';
        option.textContent = 'Sign in to load challenges';
        ui.selector.append(option);
    }

    function showError(error) {
        uncertain = true;
        stopPolling();

        ui.status.textContent =
            error.message +
            ' Reload the social workshop or refresh the shared board.';

        if (error.status === 401) {
            clearAccount();

            ui.status.textContent =
                'Your account session ended. Sign in through Competitive play, ' +
                'then reload this workshop.';
        }

        controls();
    }

    function imageFor(scene) {
        const skies = {
            forest: '#b8dce1',
            stables: '#c6dce2',
            sky: '#173550'
        };

        const art = {
            forest: `
                <circle cx="320" cy="75" r="32" fill="#fff1ce"/>
                <g fill="#285b48" stroke="#edf5ee" stroke-width="7">
                    <path d="M80 110 L20 295 H140Z"/>
                    <path d="M200 55 L115 315 H285Z"/>
                    <path d="M325 145 L270 300 H380Z"/>
                </g>
            `,
            stables: `
                <path d="M40 180 L200 60 L360 180Z" fill="#67413e"/>
                <path d="M65 175 H335 V335 H65Z" fill="#a94340"/>
                <path d="M145 220 H255 V335 H145Z" fill="#e8bf82"/>
                <path d="M200 220 V335 M145 220 L255 335
                         M255 220 L145 335"
                      stroke="#795336" stroke-width="6"/>
                <circle cx="200" cy="165" r="24"
                        fill="none" stroke="#2c634b" stroke-width="12"/>
            `,
            sky: `
                <circle cx="310" cy="80" r="35" fill="#ffe5a7"/>
                <g fill="#fff1c5">
                    <circle cx="55" cy="65" r="4"/>
                    <circle cx="145" cy="100" r="4"/>
                    <circle cx="225" cy="40" r="3"/>
                    <circle cx="355" cy="185" r="4"/>
                </g>
                <path d="M65 160 H155 L175 195 H90Z" fill="#c75047"/>
                <path d="M75 210 H175 Q195 210 195 190"
                      fill="none" stroke="#efc87d" stroke-width="7"/>
                <path d="M170 170 L250 145"
                      stroke="#efc87d" stroke-width="3"/>
                <ellipse cx="270" cy="145" rx="27" ry="14"
                         fill="#b68c65"/>
                <path d="M285 145 L300 120 M300 120 L290 100
                         M300 120 L312 105 M255 153 L245 177
                         M275 153 L289 177"
                      stroke="#b68c65" stroke-width="6" fill="none"/>
                <circle cx="307" cy="125" r="5" fill="#ff7468"/>
            `
        };

        const svg = `
            <svg xmlns="http://www.w3.org/2000/svg"
                 width="400" height="400" viewBox="0 0 400 400">
                <rect width="400" height="400" fill="${skies[scene]}"/>
                <path d="M0 330 Q100 305 200 330 T400 325 V400 H0Z"
                      fill="#edf4ef"/>
                ${art[scene]}
            </svg>
        `;

        return `data:image/svg+xml;charset=utf-8,${encodeURIComponent(svg)}`;
    }

    function renderBoard(focusIndex = null) {
        ui.board.replaceChildren();

        if (!challenge) return;

        ui.board.style.setProperty('--size', challenge.size);
        ui.board.style.setProperty(
            '--picture',
            `url("${imageFor(challenge.scene)}")`
        );

        ui.board.setAttribute(
            'aria-label',
            `${sceneNames[challenge.scene]}, ` +
            `${challenge.size} by ${challenge.size} shared puzzle`
        );

        const fragment = document.createDocumentFragment();

        challenge.board.forEach((tile, index) => {
            const row = Math.floor(index / challenge.size) + 1;
            const column = index % challenge.size + 1;

            if (tile === 0) {
                const blank = document.createElement('div');
                blank.className = 'blank';
                blank.setAttribute('role', 'img');
                blank.setAttribute(
                    'aria-label',
                    `Empty space, row ${row}, column ${column}`
                );
                fragment.append(blank);
                return;
            }

            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'tile';
            button.dataset.index = String(index);

            const legal = Puzzle.legalPath(
                challenge.board,
                challenge.size,
                index,
                ui.chain.checked
            ).length > 0;

            button.classList.toggle('movable', legal);
            button.setAttribute(
                'aria-label',
                `Tile ${tile}, row ${row}, column ${column}. ` +
                (legal ? 'Can move.' : 'Cannot move.')
            );

            const target = tile - 1;

            button.style.backgroundPosition =
                `${target % challenge.size * 100 / (challenge.size - 1)}% ` +
                `${Math.floor(target / challenge.size) * 100 / (challenge.size - 1)}%`;

            const label = document.createElement('span');
            label.className = 'tile-number';
            label.textContent = String(tile);
            label.setAttribute('aria-hidden', 'true');

            button.append(label);
            fragment.append(button);
        });

        ui.board.append(fragment);
        controls();

        if (focusIndex !== null) {
            const target = ui.board.querySelector(
                `[data-index="${focusIndex}"]`
            );

            if (target && !target.disabled) {
                target.focus({ preventScroll: true });
            } else {
                ui.refresh.focus({ preventScroll: true });
            }
        }
    }

    function updateTimer() {
        if (!challenge?.startedAt) {
            ui.timer.textContent = '00:00';
            return;
        }

        const starts = Date.parse(
            challenge.startedAt.replace(' ', 'T') + 'Z'
        );

        const now = serverTime + performance.now() - receivedAt;

        const elapsed = challenge.elapsedMs === null
            ? Math.max(0, now - starts)
            : challenge.elapsedMs;

        const seconds = Math.floor(elapsed / 1000);

        ui.timer.textContent =
            `${String(Math.floor(seconds / 60)).padStart(2, '0')}:` +
            `${String(seconds % 60).padStart(2, '0')}`;
    }

    function applyChallenge(next, focusIndex = null) {
        if (
            challenge?.id === next.id &&
            next.revision < challenge.revision
        ) {
            return;
        }

        const changed =
            challenge?.id !== next.id ||
            challenge?.revision !== next.revision;

        const previousFocus = ui.board.contains(document.activeElement)
            ? Number(document.activeElement.dataset.index)
            : null;

        challenge = next;
        serverTime = next.serverTimeMs;
        receivedAt = performance.now();

        ui.runStatus.textContent = challenge.status;
        ui.moves.textContent = String(challenge.moves);
        ui.revision.textContent = String(challenge.revision);

        ui.description.textContent =
            `Challenge ${challenge.id} | ` +
            `${challenge.ownerName} and ${challenge.recipientName} | ` +
            `${sceneNames[challenge.scene]} | ` +
            `${challenge.size} × ${challenge.size} | ${challenge.difficulty}`;

        ui.game.classList.toggle(
            'is-complete',
            challenge.status === 'completed'
        );

        if (changed) {
            renderBoard(
                focusIndex !== null
                    ? focusIndex
                    : Number.isInteger(previousFocus)
                        ? previousFocus
                        : null
            );

            ui.message.textContent =
                challenge.status === 'completed'
                    ? 'Shared puzzle completed and saved.'
                    : challenge.status === 'invited'
                        ? 'Waiting for the invited friend to accept and start.'
                        : `Shared board synchronized at revision ${challenge.revision}.`;
        }

        updateTimer();
        controls();
    }

    async function readChallenge(id) {
        const data = await request(
            `social.php?action=challenge&id=${encodeURIComponent(id)}`
        );

        return data.challenge;
    }

    function schedulePoll() {
        stopPolling();

        if (
            !account ||
            !challenge ||
            challenge.status === 'completed' ||
            uncertain ||
            busy
        ) {
            return;
        }

        const expectedGeneration = generation;
        const id = challenge.id;

        pollTimer = setTimeout(async () => {
            try {
                if (!document.hidden) {
                    const next = await readChallenge(id);

                    if (
                        generation === expectedGeneration &&
                        challenge?.id === id &&
                        !busy &&
                        !uncertain
                    ) {
                        applyChallenge(next);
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

    async function loadOverview() {
        const overview = await request('social.php?action=list');

        const previousFriend = ui.friend.value;
        const previousChallenge =
            challenge ? String(challenge.id) : ui.selector.value;

        ui.friends.replaceChildren();
        ui.friend.replaceChildren();
        ui.selector.replaceChildren();

        if (overview.friends.length === 0) {
            const empty = document.createElement('p');
            empty.className = 'help';
            empty.textContent = 'No friends or pending requests yet.';
            ui.friends.append(empty);
        }

        for (const friend of overview.friends) {
            const entry = document.createElement('div');
            entry.className = 'friend-entry';

            const name = document.createElement('p');
            name.textContent =
                `${friend.displayName} (${friend.username})`;

            const status = document.createElement('p');
            status.className = 'help';
            status.textContent = friend.status === 'accepted'
                ? 'Friendship accepted'
                : friend.incoming
                    ? 'Incoming friend request'
                    : 'Waiting for your friend to accept';

            entry.append(name, status);

            if (friend.status === 'pending' && friend.incoming) {
                const accept = document.createElement('button');
                accept.type = 'button';
                accept.dataset.friendship = String(friend.id);
                accept.textContent = 'Accept friend request';
                entry.append(accept);
            }

            if (friend.status === 'accepted') {
                const option = document.createElement('option');
                option.value = String(friend.userId);
                option.textContent =
                    `${friend.displayName} (${friend.username})`;
                ui.friend.append(option);
            }

            ui.friends.append(entry);
        }

        if (
            Array.from(ui.friend.options).some(
                option => option.value === previousFriend
            )
        ) {
            ui.friend.value = previousFriend;
        }

        for (const shared of overview.challenges) {
            const option = document.createElement('option');
            option.value = String(shared.id);
            option.textContent =
                `#${shared.id}: ${shared.ownerName} + ` +
                `${shared.recipientName} | ${shared.status}`;
            ui.selector.append(option);
        }

        if (overview.challenges.length === 0) {
            const option = document.createElement('option');
            option.value = '';
            option.textContent = 'No challenges available';
            ui.selector.append(option);
        } else if (
            Array.from(ui.selector.options).some(
                option => option.value === previousChallenge
            )
        ) {
            ui.selector.value = previousChallenge;
        }

        controls();
    }

    async function reloadWorkshop() {
        if (busy) return;

        beginAction();

        try {
            const session = await request('auth.php?action=session');

            if (!session.user) {
                clearAccount();
                ui.status.textContent =
                    'Sign in through Competitive play, then reload this workshop.';
                return;
            }

            if (account?.id !== session.user.id) {
                clearAccount();
            }

            account = session.user;
            token = session.csrfToken;

            await loadOverview();

            if (ui.selector.value) {
                applyChallenge(
                    await readChallenge(Number(ui.selector.value))
                );
            } else {
                clearChallenge();
            }

            uncertain = false;
            ui.status.textContent =
                `Social workshop loaded for ${account.display_name}.`;
        } catch (error) {
            showError(error);
        } finally {
            busy = false;
            controls();
            schedulePoll();
        }
    }

    async function selectChallenge() {
        if (busy || !account || uncertain || !ui.selector.value) return;

        beginAction();

        try {
            const next = await readChallenge(Number(ui.selector.value));
            clearChallenge();
            applyChallenge(next);
            ui.status.textContent = 'Shared challenge loaded.';
        } catch (error) {
            showError(error);
        } finally {
            busy = false;
            controls();
            schedulePoll();
        }
    }

    async function mutate(action, body, focusIndex = null) {
        if (busy || uncertain || !account) return;

        beginAction();

        try {
            const data = await request(
                `social.php?action=${action}`,
                body
            );

            uncertain = false;
            busy = false;

            if (data.challenge) {
                applyChallenge(data.challenge, focusIndex);

                if (action === 'join') {
                    ui.refresh.focus({ preventScroll: true });
                }
            } else {
                busy = true;
                controls();
                await loadOverview();

                if (data.challengeId) {
                    ui.selector.value = String(data.challengeId);
                    applyChallenge(await readChallenge(data.challengeId));
                }
            }

            ui.status.textContent = data.message;
        } catch (error) {
            showError(error);

            ui.message.textContent =
                'The action was not confirmed. Reload saved state before retrying.';
        } finally {
            busy = false;
            controls();
            schedulePoll();
        }
    }

    ui.reload.addEventListener('click', reloadWorkshop);

    ui.friendForm.addEventListener('submit', event => {
        event.preventDefault();

        mutate('request', {
            username: ui.friendUsername.value.trim()
        });
    });

    ui.friends.addEventListener('click', event => {
        const button = event.target.closest('button[data-friendship]');

        if (button) {
            mutate('accept', {
                friendshipId: Number(button.dataset.friendship)
            });
        }
    });

    ui.challengeForm.addEventListener('submit', event => {
        event.preventDefault();

        mutate('share', {
            friendId: Number(ui.friend.value),
            size: Number(ui.size.value),
            scene: ui.scene.value,
            difficulty: ui.difficulty.value
        });
    });

    ui.selector.addEventListener('change', selectChallenge);

    ui.refresh.addEventListener('click', async () => {
        if (!challenge || busy || !account) return;

        beginAction();

        try {
            const next = await readChallenge(challenge.id);
            uncertain = false;
            applyChallenge(next);
            ui.status.textContent = 'Authoritative shared board restored.';
        } catch (error) {
            showError(error);
        } finally {
            busy = false;
            controls();
            schedulePoll();
        }
    });

    ui.join.addEventListener('click', () => {
        if (!challenge) return;

        mutate('join', {
            challengeId: challenge.id,
            revision: challenge.revision
        });
    });

    ui.board.addEventListener('click', event => {
        const button = event.target.closest('button[data-index]');

        if (!button || !canPlay()) return;

        const proposed = Puzzle.move(
            {
                size: challenge.size,
                board: challenge.board,
                moves: challenge.moves,
                status: challenge.status
            },
            Number(button.dataset.index),
            ui.chain.checked
        );

        if (!proposed.accepted) {
            ui.message.textContent = 'Choose a highlighted tile.';
            return;
        }

        mutate(
            'move',
            {
                challengeId: challenge.id,
                revision: challenge.revision,
                tiles: proposed.slides
            },
            challenge.board.indexOf(0)
        );
    });

    ui.board.addEventListener('keydown', event => {
        const button = event.target.closest('button[data-index]');

        if (!button || !challenge) return;

        const directions = {
            ArrowLeft: [0, -1],
            ArrowRight: [0, 1],
            ArrowUp: [-1, 0],
            ArrowDown: [1, 0]
        };

        const direction = directions[event.key];
        if (!direction) return;

        event.preventDefault();

        const index = Number(button.dataset.index);
        const size = challenge.size;

        let row = Math.floor(index / size);
        let column = index % size;

        while (true) {
            row += direction[0];
            column += direction[1];

            if (
                row < 0 || row >= size ||
                column < 0 || column >= size
            ) {
                return;
            }

            const next = ui.board.querySelector(
                `[data-index="${row * size + column}"]`
            );

            if (next) {
                next.focus();
                return;
            }
        }
    });

    ui.chain.addEventListener('change', () => renderBoard());

    window.addEventListener('pagehide', () => {
        generation++;
        stopPolling();
    });

    window.addEventListener('pageshow', event => {
        if (event.persisted) {
            reloadWorkshop();
        }
    });

    setInterval(updateTimer, 250);
    reloadWorkshop();
})();