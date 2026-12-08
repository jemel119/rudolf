/* Rudolf | Jeremy Henry-Atohengbe | CSC 6370 */

(function () {
    'use strict';

    const Puzzle = window.RudolfPuzzle;
    const $ = selector => document.querySelector(selector);

    const ui = {
        status: $('#story-status'),
        reload: $('#story-reload'),
        chapter: $('#chapter-title'),
        narrative: $('#story-narrative'),
        path: $('#story-path'),
        choices: $('#story-choices'),
        earned: $('#magic-earned'),
        spent: $('#magic-spent'),
        balance: $('#magic-balance'),
        previewButton: $('#magic-preview'),
        hintButton: $('#magic-hint'),
        effect: $('#magic-effect'),
        boardTitle: $('#story-board-title'),
        runStatus: $('#story-run-status'),
        moves: $('#story-moves'),
        timer: $('#story-timer'),
        size: $('#story-size'),
        chain: $('#story-chain'),
        board: $('#story-board'),
        message: $('#story-message'),
        previewSection: $('#preview-section'),
        countdown: $('#preview-countdown'),
        preview: $('#story-preview'),
        theme: $('#story-theme'),
        game: document.querySelector('.game')
    };

    const sceneNames = {
        forest: 'Snowy Forest',
        stables: 'Reindeer Stables',
        sky: 'Christmas Eve Sky'
    };

    const branchNames = {
        forest_route: 'Forest lanterns',
        stable_route: 'Reindeer stables',
        sky_delivery: 'Christmas Eve sky delivery',
        village_delivery: 'Village gift collection'
    };

    let token = null;
    let story = null;
    let userId = null;
    let busy = false;
    let uncertain = false;
    let receivedAt = performance.now();
    let snapshotServerTime = 0;
    let announcedPreviewExpiry = false;

    class RequestError extends Error {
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
                throw new RequestError(
                    'The server response could not be read.',
                    response.status
                );
            }

            if (!response.ok || payload.ok !== true) {
                throw new RequestError(
                    payload.error?.message || 'The request failed.',
                    response.status
                );
            }

            return payload.data;
        } catch (error) {
            if (error instanceof RequestError) {
                throw error;
            }

            throw new RequestError(
                error.name === 'AbortError'
                    ? 'The request timed out.'
                    : 'The server could not be reached.'
            );
        } finally {
            clearTimeout(timeout);
        }
    }

    function serverNow() {
        return snapshotServerTime + performance.now() - receivedAt;
    }

    function playable() {
        return Boolean(
            userId &&
            story?.session?.status === 'playing' &&
            !busy &&
            !uncertain
        );
    }

    function controls() {
        const enabled = playable();

        ui.reload.disabled = busy;
        ui.chain.disabled = !enabled;

        ui.previewButton.disabled =
            !enabled || story.wallet.balance < 1;

        ui.hintButton.disabled =
            !enabled || story.wallet.balance < 2;

        for (const button of ui.board.querySelectorAll('button')) {
            button.disabled = !enabled;
        }

        for (const button of ui.choices.querySelectorAll('button')) {
            button.disabled = busy || uncertain || !userId;
        }
    }

    function clearStory() {
        story = null;

        ui.board.replaceChildren();
        ui.choices.replaceChildren();
        ui.preview.replaceChildren();
        ui.previewSection.hidden = true;

        ui.chapter.textContent = 'Your journey';
        ui.narrative.textContent = '';
        ui.path.textContent = '';
        ui.effect.textContent = '';
        ui.earned.textContent = '0';
        ui.spent.textContent = '0';
        ui.balance.textContent = '0';
        ui.moves.textContent = '0';
        ui.timer.textContent = '00:00';
        ui.size.textContent = 'Not assigned';
        ui.runStatus.textContent = 'Not started';
        ui.boardTitle.textContent = 'Choose a route';
        ui.game.classList.remove('is-complete');
    }

    function displayError(error) {
        uncertain = true;

        ui.status.textContent =
            error.message +
            ' Reload saved story before making another change.';

        if (error.status === 401) {
            userId = null;
            token = null;
            clearStory();

            ui.status.textContent =
                'Your account session ended. Sign in on Competitive play, ' +
                'then reload saved story.';
        }

        controls();
    }

    function sceneImage(scene) {
        const skies = {
            forest: '#badce1',
            stables: '#c7dce3',
            sky: '#183652'
        };

        const pictures = {
            forest: `
                <circle cx="320" cy="75" r="32" fill="#fff0c9"/>
                <g fill="#285c49" stroke="#edf5ef" stroke-width="7">
                    <path d="M80 110 L20 295 H140Z"/>
                    <path d="M200 55 L115 315 H285Z"/>
                    <path d="M325 145 L270 300 H380Z"/>
                </g>
                <g stroke="#795b43" stroke-width="10">
                    <path d="M80 280 V330"/>
                    <path d="M200 295 V340"/>
                    <path d="M325 285 V330"/>
                </g>
            `,
            stables: `
                <path d="M40 180 L200 60 L360 180Z" fill="#67413e"/>
                <path d="M65 175 H335 V335 H65Z" fill="#a94340"/>
                <path d="M145 220 H255 V335 H145Z" fill="#e8bf82"/>
                <path d="M200 220 V335 M145 220 L255 335
                         M255 220 L145 335"
                      stroke="#795336" stroke-width="6"/>
                <path d="M90 215 H125 V260 H90Z
                         M275 215 H310 V260 H275Z" fill="#ffe4a4"/>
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
                ${pictures[scene]}
            </svg>
        `;

        return `data:image/svg+xml;charset=utf-8,${encodeURIComponent(svg)}`;
    }

    function renderChoices() {
        ui.choices.replaceChildren();

        for (const choice of story.choices) {
            const container = document.createElement('div');
            container.className = 'story-choice';

            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'primary';
            button.dataset.choice = choice.code;
            button.textContent = choice.label;

            const description = document.createElement('p');
            description.className = 'help';
            description.textContent =
                `${choice.description} ` +
                `${choice.size} × ${choice.size}, ` +
                `${choice.difficulty}, ${sceneNames[choice.scene]}.`;

            container.append(button, description);
            ui.choices.append(container);
        }
    }

    function renderBoard(focusIndex = null) {
        ui.board.replaceChildren();

        const session = story?.session;

        if (!session) {
            return;
        }

        ui.board.style.setProperty('--size', session.size);
        ui.board.style.setProperty(
            '--picture',
            `url("${sceneImage(session.scene)}")`
        );

        ui.board.setAttribute(
            'aria-label',
            `${sceneNames[session.scene]}, ` +
            `${session.size} by ${session.size} story puzzle`
        );

        const hint = story.effect?.power === 'hint'
            ? story.effect.data.tile
            : null;

        const fragment = document.createDocumentFragment();

        session.board.forEach((tile, index) => {
            const row = Math.floor(index / session.size) + 1;
            const column = index % session.size + 1;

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
                session.board,
                session.size,
                index,
                ui.chain.checked
            ).length > 0;

            button.classList.toggle('movable', legal);
            button.classList.toggle('hint-tile', tile === hint);

            button.setAttribute(
                'aria-label',
                `Tile ${tile}, row ${row}, column ${column}. ` +
                (legal ? 'Can move.' : 'Cannot move.') +
                (tile === hint ? ' Suggested by your magic hint.' : '')
            );

            const target = tile - 1;

            button.style.backgroundPosition =
                `${target % session.size * 100 / (session.size - 1)}% ` +
                `${Math.floor(target / session.size) * 100 / (session.size - 1)}%`;

            const number = document.createElement('span');
            number.className = 'tile-number';
            number.textContent = String(tile);
            number.setAttribute('aria-hidden', 'true');

            button.append(number);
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
                const choice = ui.choices.querySelector('button');

                if (choice && !choice.disabled) {
                    choice.focus({ preventScroll: true });
                } else {
                    ui.reload.focus({ preventScroll: true });
                }
            }
        }
    }

    function renderEffect() {
        ui.preview.replaceChildren();
        ui.previewSection.hidden = true;
        announcedPreviewExpiry = false;

        const effect = story.effect;

        if (!effect) {
            ui.effect.textContent = '';
            return;
        }

        if (effect.power === 'hint') {
            ui.effect.textContent =
                `Magic receipt ${effect.receiptId}: ` +
                `slide tile ${effect.data.tile}. ` +
                effect.data.explanation;

            return;
        }

        ui.effect.textContent =
            `Magic receipt ${effect.receiptId}: ` +
            `${effect.cost} point spent on a timed preview.`;

        ui.preview.style.setProperty(
            '--preview-size',
            story.session.size
        );

        for (const tile of effect.data.solvedBoard) {
            const cell = document.createElement('span');
            cell.className = 'preview-cell';

            if (tile === 0) {
                cell.classList.add('empty');
            } else {
                cell.textContent = String(tile);
            }

            ui.preview.append(cell);
        }

        updatePreview();
    }

    function updatePreview() {
        if (story?.effect?.power !== 'preview') {
            ui.previewSection.hidden = true;
            return;
        }

        const remaining = story.effect.data.expiresAtMs - serverNow();

        ui.previewSection.hidden = remaining <= 0;

        if (remaining > 0) {
            const seconds = Math.ceil(remaining / 1000);
            const text = `Preview closes in ${seconds} seconds.`;

            if (ui.countdown.textContent !== text) {
                ui.countdown.textContent = text;
            }
        } else if (!announcedPreviewExpiry) {
            announcedPreviewExpiry = true;
            ui.effect.textContent =
                'Preview expired. Your recorded magic balance is unchanged.';
        }
    }

    function updateTimer() {
        const session = story?.session;

        if (!session) {
            ui.timer.textContent = '00:00';
            return;
        }

        const starts = Date.parse(
            session.startedAt.replace(' ', 'T') + 'Z'
        );

        const elapsed = session.elapsedMs === null
            ? Math.max(0, serverNow() - starts)
            : session.elapsedMs;

        const seconds = Math.floor(elapsed / 1000);

        ui.timer.textContent =
            `${String(Math.floor(seconds / 60)).padStart(2, '0')}:` +
            `${String(seconds % 60).padStart(2, '0')}`;
    }

    function applyStory(next, focusIndex = null) {
        story = next;
        receivedAt = performance.now();
        snapshotServerTime = next.serverTimeMs;

        ui.earned.textContent = String(story.wallet.earned);
        ui.spent.textContent = String(story.wallet.spent);
        ui.balance.textContent = String(story.wallet.balance);

        const path = [
            story.firstBranch,
            story.secondBranch
        ].filter(Boolean).map(code => branchNames[code]);

        ui.path.textContent = path.length
            ? `Saved route: ${path.join(' → ')}`
            : 'No route chosen yet.';

        if (story.ending) {
            ui.chapter.textContent = 'Delivery complete';
            ui.narrative.textContent = story.ending;
        } else if (story.chapter === 0) {
            ui.chapter.textContent = 'Chapter 1: Prepare to depart';
            ui.narrative.textContent =
                'Rudolf must reach the departure point before Christmas Eve. ' +
                'Follow the forest lanterns or prepare the reindeer stables.';
        } else if (story.chapter === 1) {
            ui.chapter.textContent = 'Chapter 1: The departure route';
            ui.narrative.textContent =
                story.session?.status === 'completed'
                    ? 'The first route is complete. Choose the next delivery path.'
                    : 'Complete your chosen route to unlock the delivery decision.';
        } else {
            ui.chapter.textContent = 'Chapter 2: The final delivery';
            ui.narrative.textContent =
                'Finish this puzzle to complete your chosen Christmas delivery.';
        }

        const session = story.session;

        ui.boardTitle.textContent = session
            ? sceneNames[session.scene]
            : 'Choose a route';

        ui.runStatus.textContent = session
            ? session.status
            : 'Not started';

        ui.moves.textContent = session ? String(session.moves) : '0';

        ui.size.textContent = session
            ? `${session.size} × ${session.size}`
            : 'Not assigned';

        ui.game.classList.toggle(
            'is-complete',
            session?.status === 'completed'
        );

        renderChoices();
        renderBoard(focusIndex);
        renderEffect();
        updateTimer();
        controls();
    }

    async function reloadStory() {
        if (busy) return;

        busy = true;
        controls();

        try {
            const account = await request('auth.php?action=session');

            token = account.csrfToken;

            if (!account.user) {
                userId = null;
                clearStory();

                ui.status.textContent =
                    'Sign in on Competitive play, then reload saved story.';

                return;
            }

            if (userId !== account.user.id) {
                clearStory();
            }

            userId = account.user.id;

            const data = await request('story.php?action=get');

            uncertain = false;
            applyStory(data.story);

            ui.status.textContent =
                `Saved story loaded for ${account.user.display_name}.`;

            ui.message.textContent =
                data.story.session?.status === 'playing'
                    ? 'Your saved puzzle is ready. Its timer includes time away.'
                    : data.story.ending
                        ? 'Your completed ending has been restored.'
                        : 'Choose an available route to continue.';
        } catch (error) {
            displayError(error);
        } finally {
            busy = false;
            controls();
        }
    }

    async function changeStory(action, body, focusIndex = null) {
        if (busy || uncertain || !userId) return;

        busy = true;
        controls();

        ui.status.textContent = 'Saving your story action.';

        try {
            const data = await request(
                `story.php?action=${action}`,
                body
            );

            uncertain = false;
            busy = false;
            applyStory(data.story, focusIndex);

            ui.status.textContent = data.message;

            if (action === 'spend') {
                ui.message.textContent =
                    'Magic spending saved. Your balance has been updated.';
            } else if (action === 'choose') {
                ui.message.textContent =
                    'Route saved. Your chapter timer has started.';

                const firstTile = ui.board.querySelector('button');

                if (firstTile && !firstTile.disabled) {
                    firstTile.focus({ preventScroll: true });
                }
            } else if (data.story.session.status === 'completed') {
                ui.message.textContent =
                    'Chapter completed and saved. You earned 3 magic points.';
            } else {
                ui.message.textContent = 'Move saved.';
            }
        } catch (error) {
            displayError(error);
        } finally {
            busy = false;
            controls();
        }
    }

    function requestId() {
        const bytes = new Uint8Array(16);
        window.crypto.getRandomValues(bytes);

        return Array.from(
            bytes,
            value => value.toString(16).padStart(2, '0')
        ).join('');
    }

    function spend(power) {
        if (!playable()) return;

        const cost = power === 'preview' ? 1 : 2;

        if (story.wallet.balance < cost) {
            ui.status.textContent =
                'Complete another puzzle to earn more magic points.';
            return;
        }

        changeStory('spend', {
            sessionId: story.session.id,
            revision: story.session.revision,
            power,
            requestId: requestId()
        });
    }

    ui.reload.addEventListener('click', reloadStory);

    ui.choices.addEventListener('click', event => {
        const button = event.target.closest('button[data-choice]');

        if (!button || !story) return;

        changeStory('choose', {
            choice: button.dataset.choice,
            revision: story.revision
        });
    });

    ui.board.addEventListener('click', event => {
        const button = event.target.closest('button[data-index]');

        if (!button || !playable()) return;

        const session = story.session;

        const result = Puzzle.move(
            {
                size: session.size,
                board: session.board,
                moves: session.moves,
                status: session.status
            },
            Number(button.dataset.index),
            ui.chain.checked
        );

        if (!result.accepted) {
            ui.message.textContent =
                'That tile cannot move. Choose a highlighted tile.';
            return;
        }

        changeStory(
            'move',
            {
                sessionId: session.id,
                revision: session.revision,
                tiles: result.slides
            },
            session.board.indexOf(0)
        );
    });

    ui.board.addEventListener('keydown', event => {
        const button = event.target.closest('button[data-index]');

        if (!button || !story?.session) return;

        const directions = {
            ArrowLeft: [0, -1],
            ArrowRight: [0, 1],
            ArrowUp: [-1, 0],
            ArrowDown: [1, 0]
        };

        const direction = directions[event.key];

        if (!direction) return;

        event.preventDefault();

        const size = story.session.size;
        const index = Number(button.dataset.index);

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

    ui.chain.addEventListener('change', () => {
        if (story) {
            renderBoard();
        }
    });

    ui.previewButton.addEventListener('click', () => spend('preview'));
    ui.hintButton.addEventListener('click', () => spend('hint'));

    ui.theme.addEventListener('click', () => {
        const night = document.body.dataset.theme !== 'night';

        document.body.dataset.theme = night ? 'night' : 'day';
        ui.theme.textContent = night ? 'Day theme' : 'Night theme';
        ui.theme.setAttribute('aria-pressed', String(night));
    });

    window.addEventListener('pageshow', event => {
        if (event.persisted) {
            reloadStory();
        }
    });

    setInterval(() => {
        updateTimer();
        updatePreview();
    }, 250);

    reloadStory();
})();