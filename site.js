/* Rudolf | Jeremy Henry-Atohengbe | CSC 6370
 * Shared navigation and saved appearance.
 */

(function () {
    'use strict';

    const pages = [
        ['index.php', 'Practice'],
        ['competitive.php', 'Competitive play'],
        ['cabin.php', 'Your cabin'],
        ['story-play.php', 'Christmas story'],
        ['social-play.php', 'Friends'],
        ['analytics-play.php', 'Performance insights']
    ];

    const themeButtons = [
        '#theme-button',
        '#theme-toggle',
        '#story-theme'
    ];

    let localThemeOverride = false;
    let gameplayTouched = false;
    let defaultsConsidered = false;
    let refreshTimer = null;
    let requestNumber = 0;
    let activePalette = 'evergreen';

    function navigation() {
        const header = document.querySelector('.site-header');

        if (!header) return;

        let nav = header.querySelector('nav');

        if (!nav) {
            nav = document.createElement('nav');
            nav.className = 'header-actions';
            nav.setAttribute('aria-label', 'Page navigation');

            const existingButton = header.querySelector('#theme-button');

            header.append(nav);

            if (existingButton) {
                nav.append(existingButton);
            }
        }

        const currentPage =
            window.location.pathname.split('/').pop() || 'index.php';

        const firstButton = nav.querySelector('button');

        for (const [filename, label] of pages) {
            let link = Array.from(nav.querySelectorAll('a')).find(
                candidate => {
                    const url = new URL(
                        candidate.href,
                        window.location.href
                    );

                    return url.pathname.split('/').pop() === filename;
                }
            );

            if (!link) {
                link = document.createElement('a');
                link.href = filename;
                link.textContent = label;
                nav.insertBefore(link, firstButton);
            }

            if (filename === currentPage) {
                link.setAttribute('aria-current', 'page');
            }
        }

        header.style.flexWrap = 'wrap';
        nav.style.flex = '1 1 360px';
        nav.style.justifyContent = 'flex-end';
    }

    function loadCompetitiveFeedback() {
        if (!document.querySelector('#competitive-board')) return;

        if (document.querySelector('script[data-rudolf-feedback]')) return;

        const script = document.createElement('script');
        script.src = 'competitive-feedback.js';
        script.dataset.rudolfFeedback = 'true';

        script.addEventListener('error', () => {
            preferenceStatus(
                'Competitive sound and statistics could not load. ' +
                'Reload the page to retry.'
            );
        });

        document.head.append(script);
    }

    function preferenceStatus(message) {
        const footer = document.querySelector('footer');

        if (!footer) return;

        let status = document.querySelector('#saved-appearance-status');

        if (!status) {
            status = document.createElement('p');
            status.id = 'saved-appearance-status';
            status.setAttribute('role', 'status');
            footer.append(status);
        }

        status.textContent = message;
    }

    async function read(path) {
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 10000);

        try {
            const response = await fetch(path, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json' },
                signal: controller.signal
            });

            const payload = await response.json();

            if (!response.ok || payload.ok !== true) {
                throw new Error(
                    payload.error?.message ||
                    'Saved appearance could not be loaded.'
                );
            }

            return payload.data;
        } finally {
            clearTimeout(timeout);
        }
    }

    function applyTheme(theme) {
        document.body.dataset.theme = theme;

        for (const selector of themeButtons) {
            const button = document.querySelector(selector);

            if (!button) continue;

            const night = theme === 'night';

            button.textContent = night ? 'Day theme' : 'Night theme';
            button.setAttribute('aria-pressed', String(night));
        }
    }

    function applyPalette(palette) {
        const night = document.body.dataset.theme === 'night';

        const choices = {
            evergreen: night
                ? ['#a9dbbc', '#10251a']
                : ['#21664d', '#ffffff'],
            cranberry: night
                ? ['#ffc0c8', '#40141e']
                : ['#922b40', '#ffffff'],
            gold: night
                ? ['#f2d18b', '#34250b']
                : ['#74500c', '#ffffff']
        };

        const colors = choices[palette] || choices.evergreen;

        document.body.style.setProperty('--accent', colors[0]);
        document.body.style.setProperty('--accent-text', colors[1]);
    }

    function applyInitialDefaults(profile) {
        if (defaultsConsidered) return;

        defaultsConsidered = true;

        if (gameplayTouched) return;

        const practiceSize = document.querySelector('#size');
        const practiceScene = document.querySelector('#mode');

        if (practiceSize && practiceScene) {
            const changedSize =
                practiceSize.value !== String(profile.settings.size);

            practiceSize.value = String(profile.settings.size);
            practiceScene.value = profile.effective.scene;

            if (changedSize) {
                practiceSize.dispatchEvent(
                    new Event('change', { bubbles: true })
                );
            } else {
                practiceScene.dispatchEvent(
                    new Event('change', { bubbles: true })
                );
            }
        }

        const matchStatus = document.querySelector('#match-status');
        const matchSize = document.querySelector('#match-size');
        const matchScene = document.querySelector('#match-scene');

        if (
            matchSize &&
            matchScene &&
            matchStatus?.textContent.trim() === 'No match'
        ) {
            matchSize.value = String(profile.settings.size);
            matchScene.value = profile.effective.scene;
        }
    }

    async function refreshAppearance() {
        const currentRequest = ++requestNumber;

        try {
            const account = await read('auth.php?action=session');

            if (currentRequest !== requestNumber) return;

            if (!account.user) {
                preferenceStatus(
                    'Sign in to use your saved appearance.'
                );
                return;
            }

            const data = await read('profile.php?action=get');

            if (currentRequest !== requestNumber) return;

            const profile = data.profile;
            activePalette = profile.effective.palette;

            if (!localThemeOverride) {
                applyTheme(profile.effective.theme);
            }

            applyPalette(activePalette);
            applyInitialDefaults(profile);

            preferenceStatus(
                localThemeOverride
                    ? 'Your theme choice applies for this visit. ' +
                      'Saved customization remains available in Your cabin.'
                    : profile.settings.transitionMode === 'performance'
                        ? 'Saved performance appearance applied. ' +
                          'Assigned puzzle settings remain unchanged.'
                        : 'Saved appearance applied. ' +
                          'Use Your cabin to update your saved choices.'
            );
        } catch (error) {
            if (currentRequest !== requestNumber) return;

            preferenceStatus(
                'Saved appearance could not load. ' +
                'You can continue playing and reload the page to retry.'
            );
        }
    }

    function queueAppearanceRefresh() {
        clearTimeout(refreshTimer);
        refreshTimer = setTimeout(refreshAppearance, 300);
    }

    document.addEventListener('click', event => {
        if (!(event.target instanceof Element)) return;

        if (event.target.closest(themeButtons.join(','))) {
            localThemeOverride = true;

            queueMicrotask(() => {
                applyPalette(activePalette);

                preferenceStatus(
                    'Your theme choice applies for this visit. ' +
                    'Use Your cabin to change saved customization.'
                );
            });
        }
    }, true);

    function trackGameplay(event) {
        if (!event.isTrusted || !(event.target instanceof Element)) {
            return;
        }

        if (event.target.closest(
            '.board, #size, #mode, #chain, #shuffle, #reset, #anchor, ' +
            '#match-form, #competitive-chain, #cancel-match'
        )) {
            gameplayTouched = true;
        }
    }

    for (const eventName of ['pointerdown', 'keydown', 'input', 'change']) {
        document.addEventListener(eventName, trackGameplay, true);
    }

    function observeCompletion() {
        for (const id of [
            'run-status',
            'match-status',
            'story-run-status',
            'shared-status'
        ]) {
            const element = document.getElementById(id);

            if (!element) continue;

            let previous = element.textContent.trim().toLowerCase();

            new MutationObserver(() => {
                const current =
                    element.textContent.trim().toLowerCase();

                if (
                    current === 'completed' &&
                    previous !== 'completed'
                ) {
                    queueAppearanceRefresh();
                }

                previous = current;
            }).observe(element, {
                childList: true,
                characterData: true,
                subtree: true
            });
        }

        const completionMessage = document.querySelector('#game-message');

        if (completionMessage) {
            let previousMessage = completionMessage.textContent;

            new MutationObserver(() => {
                const current = completionMessage.textContent;

                if (
                    current !== previousMessage &&
                    current.includes('Completion saved to MySQL')
                ) {
                    queueAppearanceRefresh();
                }

                previousMessage = current;
            }).observe(completionMessage, {
                childList: true,
                characterData: true,
                subtree: true
            });
        }
    }

    navigation();
    loadCompetitiveFeedback();
    observeCompletion();
    refreshAppearance();
})();