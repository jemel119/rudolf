/* Rudolf — Jeremy Henry-Atohengbe — CSC 6370
 * Practice UI. Competitive results will be owned by the PHP API.
 */

(function () {
    'use strict';

    const Puzzle = window.RudolfPuzzle;

    const elements = {
        board: document.querySelector('#board'),
        mode: document.querySelector('#mode'),
        size: document.querySelector('#size'),
        chain: document.querySelector('#chain'),
        shuffle: document.querySelector('#shuffle'),
        reset: document.querySelector('#reset'),
        anchor: document.querySelector('#anchor'),
        moves: document.querySelector('#moves'),
        timer: document.querySelector('#timer'),
        boardSize: document.querySelector('#board-size'),
        status: document.querySelector('#run-status'),
        message: document.querySelector('#message'),
        title: document.querySelector('#game-title'),
        preview: document.querySelector('#preview-image'),
        theme: document.querySelector('#theme-button'),
        music: document.querySelector('#music'),
        audioStatus: document.querySelector('#audio-status'),
        game: document.querySelector('.game')
    };

    // Original vector illustrations used as actual image tile backgrounds.
    const scenes = {
        forest: {
            name: 'Snowy Forest',
            description: 'Snow-covered evergreen trees beneath a pale winter sky.',
            sky: '#b8dbe1',
            ground: '#edf5f1',
            artwork: `
                <circle cx="320" cy="76" r="35" fill="#fff2cd"/>
                <path d="M0 278 Q100 240 200 280 T400 270 V400 H0Z"
                      fill="#cbdedb"/>
                <g fill="#24584b" stroke="#e7f2e9" stroke-width="8">
                    <path d="M85 105 L25 275 H145Z"/>
                    <path d="M190 65 L110 300 H270Z"/>
                    <path d="M315 135 L255 295 H375Z"/>
                </g>
                <g stroke="#745548" stroke-width="12">
                    <path d="M85 265 V315"/>
                    <path d="M190 280 V330"/>
                    <path d="M315 280 V325"/>
                </g>
                <path d="M135 400 Q180 330 240 300"
                      fill="none" stroke="#d0c1a4" stroke-width="28"/>
            `
        },
        stables: {
            name: 'Reindeer Stables',
            description: 'A red reindeer stable with golden doors and a Christmas wreath.',
            sky: '#bcd4dc',
            ground: '#f3eee3',
            artwork: `
                <path d="M45 180 L200 70 L355 180Z" fill="#5d3c3b"/>
                <path d="M65 172 H335 V330 H65Z" fill="#a94440"/>
                <path d="M40 182 L200 68 L360 182"
                      fill="none" stroke="#fff7e4" stroke-width="16"/>
                <path d="M155 215 H245 V330 H155Z" fill="#dfb77a"/>
                <path d="M200 215 V330 M155 215 L245 330
                         M245 215 L155 330"
                      stroke="#795038" stroke-width="7"/>
                <g fill="#ffdf95" stroke="#653e35" stroke-width="6">
                    <path d="M90 210 H130 V255 H90Z"/>
                    <path d="M270 210 H310 V255 H270Z"/>
                </g>
                <circle cx="200" cy="167" r="25"
                        fill="none" stroke="#30664c" stroke-width="13"/>
                <path d="M180 180 L200 170 L220 180"
                      fill="none" stroke="#efcb78" stroke-width="8"/>
                <path d="M10 346 H390 M30 325 V365 M370 325 V365"
                      stroke="#88694e" stroke-width="9"/>
            `
        },
        sky: {
            name: 'Christmas Eve Sky',
            description: 'A sleigh crossing a starry blue sky above snowy rooftops.',
            sky: '#15334f',
            ground: '#dce8f1',
            artwork: `
                <circle cx="310" cy="85" r="38" fill="#ffe8b1"/>
                <g fill="#fff0c2">
                    <circle cx="40" cy="60" r="3"/>
                    <circle cx="125" cy="90" r="4"/>
                    <circle cx="210" cy="40" r="3"/>
                    <circle cx="365" cy="170" r="4"/>
                    <circle cx="65" cy="180" r="3"/>
                    <circle cx="250" cy="170" r="3"/>
                </g>
                <path d="M75 160 H155 L170 190 H98Z" fill="#c45549"/>
                <path d="M80 200 H175 Q190 200 190 185"
                      fill="none" stroke="#e7bd70" stroke-width="7"/>
                <path d="M155 165 Q205 140 240 145"
                      fill="none" stroke="#e7bd70" stroke-width="3"/>
                <ellipse cx="255" cy="145" rx="25" ry="13"
                         fill="#b38960"/>
                <path d="M273 145 L287 123 L300 128
                         M245 151 L235 174 M265 151 L278 172
                         M287 123 L280 107 M287 118 L298 108"
                      fill="none" stroke="#b38960" stroke-width="6"/>
                <circle cx="302" cy="130" r="5" fill="#f66b60"/>
                <g fill="#536e87">
                    <path d="M0 330 V290 L50 250 L100 290 V350Z"/>
                    <path d="M120 350 V280 L180 235 L240 280 V350Z"/>
                    <path d="M265 350 V300 L325 260 L390 300 V350Z"/>
                </g>
                <g fill="#ffdc8c">
                    <path d="M40 300 H60 V325 H40Z"/>
                    <path d="M170 285 H190 V315 H170Z"/>
                    <path d="M315 305 H335 V330 H315Z"/>
                </g>
            `
        }
    };

    let state = Puzzle.shuffle(4);
    let startedAt = null;
    let finishedMilliseconds = null;

    let audio = null;
    let musicInterval = null;
    let musicOn = false;
    let melodyPosition = 0;
    const activeOscillators = new Set();

    function pictureFor(scene) {
        const svg = `
            <svg xmlns="http://www.w3.org/2000/svg"
                 width="400" height="400" viewBox="0 0 400 400">
                <rect width="400" height="400" fill="${scene.sky}"/>
                <path d="M0 325 Q100 300 200 330 T400 320 V400 H0Z"
                      fill="${scene.ground}"/>
                ${scene.artwork}
            </svg>
        `;

        return `data:image/svg+xml;charset=utf-8,${encodeURIComponent(svg)}`;
    }

    function announce(text) {
        elements.message.textContent = text;
    }

    function elapsedMilliseconds() {
        if (finishedMilliseconds !== null) {
            return finishedMilliseconds;
        }

        return startedAt === null ? 0 : performance.now() - startedAt;
    }

    function updateTimer() {
        const seconds = Math.floor(elapsedMilliseconds() / 1000);
        const minutes = Math.floor(seconds / 60);

        elements.timer.textContent =
            `${String(minutes).padStart(2, '0')}:` +
            `${String(seconds % 60).padStart(2, '0')}`;
    }

    function render(focusIndex = null) {
        const scene = scenes[elements.mode.value];
        const picture = pictureFor(scene);

        elements.title.textContent = scene.name;
        elements.preview.src = picture;
        elements.preview.alt = scene.description;

        elements.board.style.setProperty('--size', state.size);
        elements.board.style.setProperty('--picture', `url("${picture}")`);
        elements.board.setAttribute(
            'aria-label',
            `${scene.name}, ${state.size} by ${state.size} sliding puzzle`
        );

        const fragment = document.createDocumentFragment();

        state.board.forEach((tile, index) => {
            const row = Math.floor(index / state.size) + 1;
            const column = index % state.size + 1;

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
            button.disabled = state.status === 'completed';

            const canMove = Puzzle.legalPath(
                state.board,
                state.size,
                index,
                elements.chain.checked
            ).length > 0;

            button.classList.toggle('movable', canMove);

            button.setAttribute(
                'aria-label',
                `Tile ${tile}, row ${row}, column ${column}. ` +
                (canMove ? 'Can move.' : 'Cannot move.')
            );

            const targetRow = Math.floor((tile - 1) / state.size);
            const targetColumn = (tile - 1) % state.size;

            button.style.backgroundPosition =
                `${targetColumn * 100 / (state.size - 1)}% ` +
                `${targetRow * 100 / (state.size - 1)}%`;

            const number = document.createElement('span');
            number.className = 'tile-number';
            number.textContent = String(tile);
            number.setAttribute('aria-hidden', 'true');

            button.append(number);
            fragment.append(button);
        });

        elements.board.replaceChildren(fragment);
        elements.moves.textContent = String(state.moves);
        elements.boardSize.textContent = `${state.size} × ${state.size}`;

        elements.status.textContent = {
            ready: 'Ready',
            playing: 'Playing',
            completed: 'Completed'
        }[state.status];

        elements.game.classList.toggle(
            'is-complete',
            state.status === 'completed'
        );

        updateTimer();

        if (focusIndex !== null) {
            const target = elements.board.querySelector(
                `[data-index="${focusIndex}"]`
            );

            if (target && !target.disabled) {
                target.focus({ preventScroll: true });
            } else {
                elements.shuffle.focus({ preventScroll: true });
            }
        }
    }

    function startRun(nextState, message) {
        state = nextState;
        startedAt = null;
        finishedMilliseconds = null;
        render();
        announce(message);
    }

    function tryMove(index) {
        const result = Puzzle.move(
            state,
            index,
            elements.chain.checked
        );

        if (!result.accepted) {
            announce('That tile cannot move. Choose a highlighted tile.');
            return;
        }

        if (startedAt === null) {
            startedAt = performance.now();
        }

        const oldBlank = state.board.indexOf(0);
        state = result.state;

        if (state.status === 'completed') {
            finishedMilliseconds = performance.now() - startedAt;
        }

        render(oldBlank);

        if (state.status === 'completed') {
            announce(
                `Puzzle complete! ${state.moves} moves in ` +
                `${(elapsedMilliseconds() / 1000).toFixed(1)} seconds. ` +
                'This practice result has not been saved.'
            );

            playVictory();
        } else {
            announce(
                `${result.slides.length} tile ` +
                `${result.slides.length === 1 ? 'slide' : 'slides'}. ` +
                `${state.moves} moves total.`
            );
        }
    }

    elements.board.addEventListener('click', event => {
        const button = event.target.closest('button[data-index]');

        if (button) {
            tryMove(Number(button.dataset.index));
        }
    });

    elements.board.addEventListener('keydown', event => {
        const button = event.target.closest('button[data-index]');

        if (!button) {
            return;
        }

        const directions = {
            ArrowLeft: [0, -1],
            ArrowRight: [0, 1],
            ArrowUp: [-1, 0],
            ArrowDown: [1, 0]
        };

        const direction = directions[event.key];

        if (!direction) {
            return;
        }

        event.preventDefault();

        const index = Number(button.dataset.index);
        let row = Math.floor(index / state.size);
        let column = index % state.size;

        // Skip the blank when moving keyboard focus.
        while (true) {
            row += direction[0];
            column += direction[1];

            if (
                row < 0 || row >= state.size ||
                column < 0 || column >= state.size
            ) {
                return;
            }

            const next = elements.board.querySelector(
                `[data-index="${row * state.size + column}"]`
            );

            if (next) {
                next.focus();
                return;
            }
        }
    });

    elements.shuffle.addEventListener('click', () => {
        startRun(
            Puzzle.shuffle(Number(elements.size.value)),
            'New solvable puzzle ready. Time starts on your first legal move.'
        );
    });

    elements.reset.addEventListener('click', () => {
        startRun(
            Puzzle.reset(state),
            'Starting board restored. Moves and timer reset.'
        );
    });

    elements.size.addEventListener('change', () => {
        startRun(
            Puzzle.shuffle(Number(elements.size.value)),
            'Board size changed. A new solvable puzzle is ready.'
        );
    });

    elements.mode.addEventListener('change', () => {
        render();
        announce('Winter scene changed. Your board and timer are unchanged.');
    });

    elements.chain.addEventListener('change', () => {
        render();

        announce(
            elements.chain.checked
                ? 'Chain moves enabled. Each tile slide counts as one move.'
                : 'Chain moves disabled. Only adjacent tiles can move.'
        );
    });

    elements.anchor.addEventListener('click', () => {
        elements.size.value = '4';

        startRun(
            Puzzle.createState(4, [
                1, 2, 3, 4,
                5, 6, 7, 8,
                9, 10, 11, 12,
                13, 14, 0, 15
            ]),
            'One-move board loaded. Move tile 15 to finish.'
        );
    });

    elements.theme.addEventListener('click', () => {
        const night = document.body.dataset.theme !== 'night';

        document.body.dataset.theme = night ? 'night' : 'day';
        elements.theme.setAttribute('aria-pressed', String(night));
        elements.theme.textContent = night ? 'Day theme' : 'Night theme';
    });

    function tone(frequency, delay = 0, duration = 0.2) {
        if (!musicOn || !audio || audio.state !== 'running') {
            return;
        }

        const oscillator = audio.createOscillator();
        const gain = audio.createGain();
        const begins = audio.currentTime + delay;

        oscillator.type = 'sine';
        oscillator.frequency.value = frequency;

        gain.gain.setValueAtTime(0, begins);
        gain.gain.linearRampToValueAtTime(0.035, begins + 0.015);
        gain.gain.exponentialRampToValueAtTime(
            0.0001,
            begins + duration
        );

        oscillator.connect(gain);
        gain.connect(audio.destination);

        activeOscillators.add(oscillator);

        oscillator.onended = () => {
            activeOscillators.delete(oscillator);
            oscillator.disconnect();
            gain.disconnect();
        };

        oscillator.start(begins);
        oscillator.stop(begins + duration + 0.02);
    }

    function stopMusic() {
        musicOn = false;
        clearInterval(musicInterval);
        musicInterval = null;

        for (const oscillator of activeOscillators) {
            try {
                oscillator.stop();
            } catch (error) {
                // An oscillator may already have reached its scheduled stop.
            }
        }

        activeOscillators.clear();
        elements.music.textContent = 'Start music';
        elements.music.setAttribute('aria-pressed', 'false');
        elements.audioStatus.textContent = 'Sound is off.';
    }

    function playVictory() {
        [523.25, 659.25, 783.99, 1046.5].forEach((note, index) => {
            tone(note, index * 0.13, 0.3);
        });
    }

    elements.music.addEventListener('click', async () => {
        if (musicOn) {
            stopMusic();
            return;
        }

        const AudioContextClass =
            window.AudioContext || window.webkitAudioContext;

        if (!AudioContextClass) {
            elements.audioStatus.textContent =
                'This browser does not support generated audio.';
            return;
        }

        elements.music.disabled = true;

        try {
            audio = audio || new AudioContextClass();
            await audio.resume();

            musicOn = true;
            elements.music.textContent = 'Stop music';
            elements.music.setAttribute('aria-pressed', 'true');
            elements.audioStatus.textContent = 'Music and victory sound are on.';

            const melody = [
                523.25, 659.25, 783.99, 659.25,
                587.33, 698.46, 880, 698.46
            ];

            musicInterval = setInterval(() => {
                if (document.hidden) {
                    return;
                }

                const elapsed = elapsedMilliseconds() / 1000;
                const intensity =
                    state.status === 'playing' && elapsed > 30;

                tone(
                    melody[melodyPosition % melody.length],
                    0,
                    intensity ? 0.15 : 0.25
                );

                if (intensity) {
                    tone(261.63, 0.16, 0.12);
                }

                melodyPosition++;
            }, 400);
        } catch (error) {
            stopMusic();
            elements.audioStatus.textContent =
                'Audio could not start. You can try again.';
        } finally {
            elements.music.disabled = false;
        }
    });

    window.addEventListener('pagehide', stopMusic);

    setInterval(updateTimer, 250);

    render();

    announce(
        'Solvable puzzle ready. Time starts on your first legal move.'
    );
})();