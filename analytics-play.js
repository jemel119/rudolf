/* Rudolf | Jeremy Henry-Atohengbe | CSC 6370 */

(function () {
    'use strict';

    const $ = selector => document.querySelector(selector);

    const ui = {
        status: $('#insight-status'),
        reload: $('#insight-reload'),
        form: $('#insight-form'),
        fields: $('#insight-fields'),
        size: $('#insight-size'),
        scene: $('#insight-scene'),
        format: $('#insight-format'),
        target: $('#insight-target'),
        recommend: $('#recommend-match'),
        summary: $('#recommendation-summary'),
        rule: $('#recommendation-rule'),
        context: $('#recommendation-context'),
        sample: $('#recommendation-sample'),
        record: $('#recommendation-record'),
        candidates: $('#candidate-rows'),
        matchStatus: $('#recommended-match-status'),
        matchInstructions: $('#match-instructions'),
        openMatch: $('#open-match'),
        evaluationSummary: $('#evaluation-summary'),
        evaluationMethod: $('#evaluation-method'),
        evaluationRows: $('#evaluation-rows'),
        history: $('#history-rows'),
        limitations: $('#prediction-limitations')
    };

    const sceneNames = {
        forest: 'Snowy Forest',
        stables: 'Reindeer Stables',
        sky: 'Christmas Eve Sky'
    };

    let account = null;
    let token = null;
    let busy = false;
    let uncertain = false;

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

    function controls() {
        ui.reload.disabled = busy;
        ui.fields.disabled = busy || uncertain || !account;
    }

    function clearReport() {
        ui.summary.textContent = 'Load a report to see a recommendation.';
        ui.rule.textContent = '';
        ui.context.textContent = '';
        ui.sample.textContent = '';
        ui.record.textContent = '';

        ui.candidates.replaceChildren();
        ui.evaluationRows.replaceChildren();
        ui.history.replaceChildren();
        ui.limitations.replaceChildren();

        ui.evaluationSummary.textContent = 'No evaluation loaded.';
        ui.evaluationMethod.textContent = '';

        ui.matchStatus.textContent =
            'No match requested from this page yet.';

        ui.matchInstructions.hidden = true;
        ui.openMatch.hidden = true;
    }

    function showError(error) {
        uncertain = true;

        ui.status.textContent =
            error.message + ' Reload account and report before continuing.';

        if (error.status === 401) {
            account = null;
            token = null;
            clearReport();

            ui.status.textContent =
                'Sign in through Competitive play, then reload this page.';
        }

        controls();
    }

    function filters() {
        if (!ui.form.reportValidity()) {
            return null;
        }

        const targetSeconds = Number(ui.target.value);

        if (
            !Number.isInteger(targetSeconds) ||
            targetSeconds < 10 ||
            targetSeconds > 7200
        ) {
            ui.status.textContent =
                'Enter a whole-number target between 10 and 7200 seconds.';
            return null;
        }

        return {
            size: Number(ui.size.value),
            scene: ui.scene.value,
            competition: ui.format.value,
            targetSeconds
        };
    }

    function addRow(container, values) {
        const row = document.createElement('tr');

        for (const value of values) {
            const cell = document.createElement('td');
            cell.textContent = String(value);
            row.append(cell);
        }

        container.append(row);
    }

    function seconds(value) {
        return Number(value).toFixed(3);
    }

    function renderReport(report, recommendationId = null) {
        ui.summary.textContent =
            `${report.recommendedDifficulty.toUpperCase()} | ` +
            `${seconds(report.predictedSeconds)} predicted seconds | ` +
            `${report.targetSeconds}-second target. ` +
            (report.withinTarget
                ? 'The selected estimate fits your target.'
                : 'No difficulty estimate fits your target; easy is selected.') +
            (report.coldStart
                ? ' This recommendation uses a cold-start estimate.'
                : ' This recommendation uses stored performance history.');

        ui.rule.textContent =
            `${report.model}. ${report.rule}`;

        ui.context.textContent =
            `${report.context.size} × ${report.context.size} | ` +
            `${sceneNames[report.context.scene]} | ` +
            `${report.context.competition} | Unassisted competitive results`;

        ui.sample.textContent =
            `${report.historyCount} results used out of ` +
            `${report.availableCount} available. ` +
            `At most the latest ${report.historyLimit} are loaded.`;

        ui.record.textContent = recommendationId === null
            ? 'Report only. No recommendation event recorded.'
            : `Saved recommendation event: ${recommendationId}.`;

        ui.candidates.replaceChildren();

        for (const difficulty of ['easy', 'normal', 'hard']) {
            const estimate = report.candidates[difficulty];

            addRow(ui.candidates, [
                difficulty,
                seconds(estimate.seconds),
                estimate.sampleSize,
                estimate.source === 'stored_history'
                    ? `Stored results: ${estimate.resultIds.join(', ')}`
                    : 'Cold-start assumption'
            ]);
        }

        const evaluation = report.evaluation;

        if (evaluation.sampleSize === 0) {
            ui.evaluationSummary.textContent = evaluation.message;
        } else {
            ui.evaluationSummary.textContent =
                `${evaluation.sampleSize} replayed observations. ` +
                `Model mean absolute error: ` +
                `${seconds(evaluation.modelMaeSeconds)} seconds. ` +
                `Baseline mean absolute error: ` +
                `${seconds(evaluation.baselineMaeSeconds)} seconds. ` +
                'Lower is better.';
        }

        ui.evaluationMethod.textContent =
            `${evaluation.method}. Baseline: ${evaluation.baseline}.`;

        ui.evaluationRows.replaceChildren();

        for (const observation of evaluation.observations) {
            addRow(ui.evaluationRows, [
                observation.resultId,
                observation.difficulty,
                seconds(observation.actualSeconds),
                seconds(observation.modelSeconds),
                seconds(observation.baselineSeconds),
                seconds(observation.modelAbsoluteErrorSeconds),
                seconds(observation.baselineAbsoluteErrorSeconds)
            ]);
        }

        ui.history.replaceChildren();

        for (const result of report.recentResults) {
            addRow(ui.history, [
                result.resultId,
                result.difficulty,
                result.moves,
                seconds(result.seconds),
                result.completedAt
            ]);
        }

        ui.limitations.replaceChildren();

        for (const limitation of report.limitations) {
            const item = document.createElement('li');
            item.textContent = limitation;
            ui.limitations.append(item);
        }
    }

    async function readReport(selected) {
        const query = new URLSearchParams({
            action: 'report',
            size: String(selected.size),
            scene: selected.scene,
            competition: selected.competition,
            targetSeconds: String(selected.targetSeconds)
        });

        return request(`analytics.php?${query}`);
    }

    async function reloadAccount() {
        if (busy) return;

        const selected = filters();
        if (!selected) return;

        busy = true;
        controls();

        try {
            const session = await request('auth.php?action=session');

            if (!session.user) {
                account = null;
                token = session.csrfToken;
                clearReport();

                ui.status.textContent =
                    'Sign in through Competitive play, then reload this page.';
                return;
            }

            if (account?.id !== session.user.id) {
                clearReport();
            }

            account = session.user;
            token = session.csrfToken;

            const data = await readReport(selected);

            uncertain = false;
            renderReport(data.report);

            ui.status.textContent =
                `Performance report loaded for ${account.display_name}.`;
        } catch (error) {
            showError(error);
        } finally {
            busy = false;
            controls();
        }
    }

    ui.reload.addEventListener('click', reloadAccount);

    ui.form.addEventListener('submit', async event => {
        event.preventDefault();

        if (busy || uncertain || !account) return;

        const selected = filters();
        if (!selected) return;

        busy = true;
        controls();

        try {
            const data = await readReport(selected);
            renderReport(data.report);
            ui.status.textContent = 'Performance report loaded.';
        } catch (error) {
            showError(error);
        } finally {
            busy = false;
            controls();
        }
    });

    ui.recommend.addEventListener('click', async () => {
        if (busy || uncertain || !account) return;

        const selected = filters();
        if (!selected) return;

        busy = true;
        controls();

        ui.matchInstructions.hidden = true;
        ui.openMatch.hidden = true;
        ui.matchStatus.textContent =
            'Recording a fresh recommendation and requesting a match.';

        let recommendationId = null;

        try {
            // Recompute from current server history rather than reuse
            // a potentially outdated report already on the page.
            const recommendation = await request(
                'analytics.php?action=recommend',
                selected
            );

            recommendationId = recommendation.recommendationId;

            renderReport(
                recommendation.report,
                recommendationId
            );

            const expected = {
                size: recommendation.report.context.size,
                scene: recommendation.report.context.scene,
                competition: recommendation.report.context.competition,
                difficulty:
                    recommendation.report.recommendedDifficulty
            };

            const assignment = await request(
                'matches.php?action=find',
                expected
            );

            const snapshot = await request(
                `matches.php?action=get&id=${assignment.matchId}`
            );

            const actual = snapshot.match;

            const matchesRecommendation =
                actual.size === expected.size &&
                actual.scene === expected.scene &&
                actual.competition === expected.competition &&
                actual.difficulty === expected.difficulty;

            ui.matchStatus.textContent =
                `Recommendation event ${recommendationId}. ` +
                `Assigned match ${actual.id}: ` +
                `${actual.size} × ${actual.size}, ` +
                `${sceneNames[actual.scene]}, ` +
                `${actual.difficulty}, ${actual.competition}. ` +
                (matchesRecommendation
                    ? 'The assigned settings match the recommendation.'
                    : 'Your existing open match was resumed. Its settings ' +
                      'take precedence over this new recommendation.');

            ui.matchInstructions.hidden = false;
            ui.openMatch.hidden = false;

            ui.status.textContent =
                'Match assignment confirmed. Open Competitive play to continue.';

            ui.openMatch.focus();
        } catch (error) {
            showError(error);

            ui.matchStatus.textContent =
                (recommendationId === null
                    ? 'Recommendation or matchmaking was not confirmed.'
                    : `Recommendation ${recommendationId} was recorded, ` +
                      'but match assignment was not confirmed.') +
                ' Use Find or resume match on Competitive play to check ' +
                'for an existing assignment before requesting another.';

            ui.openMatch.hidden = false;
        } finally {
            busy = false;
            controls();
        }
    });

    window.addEventListener('pageshow', event => {
        if (event.persisted) {
            reloadAccount();
        }
    });

    reloadAccount();
})();