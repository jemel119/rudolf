/* Rudolf | Jeremy Henry-Atohengbe | CSC 6370 */

(function () {
    'use strict';

    const $ = selector => document.querySelector(selector);

    const ui = {
        status: $('#cabin-status'),
        reload: $('#reload-cabin'),
        form: $('#appearance-form'),
        fields: $('#appearance-fields'),
        theme: $('#saved-theme'),
        scene: $('#saved-scene'),
        size: $('#saved-size'),
        mode: $('#transition-mode'),
        palette: $('#saved-palette'),
        preview: $('#scene-preview'),
        summary: $('#effective-summary'),
        reason: $('#effective-reason'),
        statistics: $('#cabin-statistics'),
        gifts: $('#gift-list'),
        shareForm: $('#share-form'),
        shareFields: $('#share-fields'),
        shareGift: $('#share-gift'),
        recipient: $('#share-recipient'),
        shared: $('#shared-list')
    };

    const sceneNames = {
        forest: 'Snowy Forest',
        stables: 'Reindeer Stables',
        sky: 'Christmas Eve Sky'
    };

    let token = null;
    let profile = null;
    let busy = false;
    let uncertain = false;
    let signedIn = false;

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
                throw new Error(
                    'The response could not be read. Reload your saved cabin.'
                );
            }

            if (!response.ok || payload.ok !== true) {
                if (response.status === 401) {
                    signedIn = false;
                }

                throw new Error(
                    payload.error?.message || 'The request failed.'
                );
            }

            return payload.data;
        } catch (error) {
            if (error.name === 'AbortError') {
                throw new Error(
                    'The request timed out. Reload to confirm the saved state.'
                );
            }

            throw error;
        } finally {
            clearTimeout(timeout);
        }
    }

    function updateControls() {
        const disabled = busy || uncertain || !profile || !signedIn;

        ui.reload.disabled = busy;
        ui.fields.disabled = disabled;
        ui.shareFields.disabled =
            disabled || ui.shareGift.options.length === 0;

        for (const button of ui.gifts.querySelectorAll('button')) {
            button.disabled =
                disabled || button.dataset.eligible !== 'true';
        }
    }

    function previewImage(scene) {
        const backgrounds = {
            forest: '#b9dce1',
            stables: '#d5dfe2',
            sky: '#183451'
        };

        const art = {
            forest: `
                <circle cx="320" cy="75" r="30" fill="#fff0c9"/>
                <g fill="#285b48" stroke="#edf6ee" stroke-width="7">
                    <path d="M90 90 L25 295 H155Z"/>
                    <path d="M220 55 L135 315 H305Z"/>
                    <path d="M325 150 L270 300 H380Z"/>
                </g>
            `,
            stables: `
                <path d="M45 180 L200 65 L355 180Z" fill="#68413d"/>
                <path d="M65 175 H335 V335 H65Z" fill="#a9403d"/>
                <path d="M145 220 H255 V335 H145Z" fill="#e8bf82"/>
                <path d="M200 220 V335 M145 220 L255 335
                         M255 220 L145 335"
                      stroke="#785235" stroke-width="6"/>
                <circle cx="200" cy="165" r="23"
                        fill="none" stroke="#2c6248" stroke-width="12"/>
            `,
            sky: `
                <circle cx="305" cy="80" r="35" fill="#ffe4a0"/>
                <g fill="#fff2c7">
                    <circle cx="60" cy="60" r="4"/>
                    <circle cx="150" cy="100" r="4"/>
                    <circle cx="240" cy="35" r="3"/>
                    <circle cx="350" cy="185" r="4"/>
                </g>
                <path d="M65 160 H155 L175 195 H90Z" fill="#c64e44"/>
                <path d="M75 210 H175 Q195 210 195 190"
                      fill="none" stroke="#efc77c" stroke-width="7"/>
                <path d="M170 170 L250 145"
                      stroke="#efc77c" stroke-width="3"/>
                <ellipse cx="270" cy="145" rx="27" ry="14"
                         fill="#b58a63"/>
                <path d="M285 145 L300 120 M300 120 L290 100
                         M300 120 L312 105 M255 153 L245 177
                         M275 153 L289 177"
                      stroke="#b58a63" stroke-width="6" fill="none"/>
                <circle cx="307" cy="125" r="5" fill="#ff776c"/>
            `
        };

        const svg = `
            <svg xmlns="http://www.w3.org/2000/svg"
                 viewBox="0 0 400 400" width="400" height="400">
                <rect width="400" height="400"
                      fill="${backgrounds[scene]}"/>
                <path d="M0 330 Q100 305 200 330 T400 325 V400 H0Z"
                      fill="#edf4ef"/>
                ${art[scene]}
            </svg>
        `;

        return `data:image/svg+xml;charset=utf-8,${encodeURIComponent(svg)}`;
    }

    function applyAppearance(effective) {
        document.body.dataset.theme = effective.theme;

        const night = effective.theme === 'night';

        const palettes = {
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

        const colors = palettes[effective.palette];

        document.body.style.setProperty('--accent', colors[0]);
        document.body.style.setProperty('--accent-text', colors[1]);

        ui.preview.src = previewImage(effective.scene);
        ui.preview.alt = `${sceneNames[effective.scene]} illustration`;
        ui.preview.hidden = false;

        ui.summary.textContent =
            `${effective.theme === 'night' ? 'Night' : 'Day'} theme | ` +
            `${sceneNames[effective.scene]} | ${effective.palette} palette`;

        ui.reason.textContent =
            effective.reason +
            (effective.resultId
                ? ` Source result: ${effective.resultId}.`
                : '');
    }

    function paragraph(text) {
        const element = document.createElement('p');
        element.textContent = text;
        return element;
    }

    function render() {
        const settings = profile.settings;

        ui.theme.value = settings.theme;
        ui.scene.value = settings.scene;
        ui.size.value = String(settings.size);
        ui.mode.value = settings.transitionMode;
        ui.palette.value = settings.palette;

        applyAppearance(profile.effective);

        ui.statistics.textContent =
            `${profile.statistics.completions} accepted completions ` +
            `across ${profile.statistics.scenes} winter scenes.`;

        ui.gifts.replaceChildren();
        ui.shareGift.replaceChildren();

        for (const gift of profile.gifts) {
            const article = document.createElement('article');
            article.className = 'gift';

            const title = document.createElement('h3');
            title.textContent = gift.name;

            article.append(
                title,
                paragraph(gift.description)
            );

            if (gift.earnedAt) {
                article.append(
                    paragraph(`Earned: ${gift.earnedAt} UTC`)
                );

                const option = document.createElement('option');
                option.value = gift.code;
                option.textContent = gift.name;
                ui.shareGift.append(option);
            } else {
                article.append(
                    paragraph(
                        gift.eligible
                            ? 'Your results qualify. Claim this gift.'
                            : 'Keep playing to unlock this gift.'
                    )
                );

                const claim = document.createElement('button');
                claim.type = 'button';
                claim.textContent = `Claim ${gift.name}`;
                claim.dataset.code = gift.code;
                claim.dataset.eligible = String(gift.eligible);

                article.append(claim);
            }

            ui.gifts.append(article);
        }

        ui.shared.replaceChildren();

        if (profile.inbox.length === 0) {
            ui.shared.append(
                paragraph('No achievement gifts have been shared with you yet.')
            );
        }

        for (const share of profile.inbox) {
            const article = document.createElement('article');
            article.className = 'gift';

            const title = document.createElement('h3');
            title.textContent = `${share.ownerName}: ${share.name}`;

            article.append(
                title,
                paragraph(
                    `Their achievement was earned on ` +
                    `${share.ownerEarnedAt} UTC.`
                ),
                paragraph(
                    share.viewerEarnedAt
                        ? `You also earned this gift on ` +
                          `${share.viewerEarnedAt} UTC.`
                        : 'You have not earned this gift yet.'
                ),
                paragraph(
                    `Shared on ${share.sharedAt} UTC. ` +
                    `Share record ${share.shareId}.`
                )
            );

            ui.shared.append(article);
        }

        updateControls();
    }

    async function readProfile() {
        const data = await request('profile.php?action=get');
        profile = data.profile;
        render();
    }

    async function reloadCabin() {
        if (busy) return;

        busy = true;
        updateControls();

        try {
            const session = await request('auth.php?action=session');

            token = session.csrfToken;
            signedIn = Boolean(session.user);

            if (!signedIn) {
                profile = null;
                ui.gifts.replaceChildren();
                ui.shared.replaceChildren();
                ui.shareGift.replaceChildren();
                ui.preview.hidden = true;
                ui.summary.textContent = '';
                ui.reason.textContent = '';
                ui.statistics.textContent = '';
                ui.status.textContent =
                    'Sign in on the Competitive play page, then reload your cabin.';
                return;
            }

            await readProfile();
            uncertain = false;

            ui.status.textContent =
                `Cabin loaded for ${session.user.display_name}.`;
        } catch (error) {
            uncertain = true;
            ui.status.textContent = error.message;
        } finally {
            busy = false;
            updateControls();
        }
    }

    async function mutate(action, body) {
        if (busy || uncertain || !signedIn) return;

        busy = true;
        updateControls();

        try {
            const result = await request(
                `profile.php?action=${action}`,
                body
            );

            await readProfile();
            ui.status.textContent = result.message;
        } catch (error) {
            // Do not repeat an uncertain write automatically.
            uncertain = true;
            ui.status.textContent =
                error.message + ' Use Reload saved cabin before another change.';
        } finally {
            busy = false;
            updateControls();
        }
    }

    ui.reload.addEventListener('click', reloadCabin);

    ui.form.addEventListener('submit', event => {
        event.preventDefault();

        if (!profile) return;

        mutate('save', {
            theme: ui.theme.value,
            scene: ui.scene.value,
            size: Number(ui.size.value),
            transitionMode: ui.mode.value,
            palette: ui.palette.value,
            revision: profile.settings.revision
        });
    });

    ui.gifts.addEventListener('click', event => {
        const button = event.target.closest('button[data-code]');

        if (button) {
            mutate('claim', { code: button.dataset.code });
        }
    });

    ui.shareForm.addEventListener('submit', event => {
        event.preventDefault();

        mutate('share', {
            code: ui.shareGift.value,
            recipient: ui.recipient.value.trim()
        });
    });

    reloadCabin();
})();