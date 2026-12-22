// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Projector console of a lecturer.
 *
 * @module     mod_classpoll/console
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Notification from 'core/notification';
import Pending from 'core/pending';
import {getString} from 'core/str';
import Heartbeat from './heartbeat';
import {controlSession, getResults, startSession} from './repository';

/** Milliseconds between two counts. */
const PAUSE = 1500;

/** Where the browser remembers the theme of the projector. */
const THEME_KEY = 'mod_classpoll/theme';

class Console {
    /**
     * Constructor.
     *
     * @param {HTMLElement} root Root of the template.
     */
    constructor(root) {
        this.root = root;
        this.pollid = Number(root.dataset.pollid);
        this.results = null;
        this.changes = 0;
        this.heartbeat = new Heartbeat(() => this.refresh(), PAUSE);
        root.dataset.clpTheme = this.storedTheme() ?? root.dataset.clpTheme;
        root.addEventListener('click', (e) => this.click(e.target.closest('button')));
        this.region('ask').addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
            }
        });
        this.show(JSON.parse(root.dataset.results));
    }

    /**
     * Find a part of the template.
     *
     * @param {String} name Name of the region.
     * @returns {HTMLElement}
     */
    region(name) {
        return this.root.querySelector(`[data-region="${name}"]`);
    }

    /**
     * Theme chosen last time.
     *
     * @returns {String|null}
     */
    storedTheme() {
        try {
            return window.localStorage.getItem(THEME_KEY);
        } catch (error) {
            return null;
        }
    }

    /**
     * Handle a click on a button.
     *
     * @param {HTMLButtonElement|null} button Button.
     */
    click(button) {
        const {preset, action, tool} = button?.dataset ?? {};
        if (preset) {
            this.change(() => startSession(this.pollid, preset, this.region('ask').value));
        } else if (action) {
            this.change(() => controlSession(this.pollid, this.results.sessionid, action));
        } else if (tool) {
            this.useTool(tool, button);
        }
    }

    /**
     * Use one of the buttons in the header.
     *
     * @param {String} tool Name of the tool.
     * @param {HTMLButtonElement} button Button.
     */
    useTool(tool, button) {
        if (tool === 'qr') {
            const qr = this.region('qr');
            qr.hidden = !qr.hidden;
            button.setAttribute('aria-expanded', String(!qr.hidden));
        } else if (tool === 'theme') {
            const theme = this.root.dataset.clpTheme === 'dark' ? 'light' : 'dark';
            this.root.dataset.clpTheme = theme;
            try {
                window.localStorage.setItem(THEME_KEY, theme);
            } catch (error) {
                // Private windows may refuse storage. The theme then lasts until the page is closed.
            }
        } else if (document.fullscreenElement) {
            document.exitFullscreen();
        } else {
            this.root.requestFullscreen?.().catch(Notification.exception);
        }
    }

    /**
     * Change the session and show the result.
     *
     * @param {Function} request Sends the change.
     */
    async change(request) {
        const pending = new Pending('mod_classpoll/change');
        const buttons = this.root.querySelectorAll('[data-action], [data-preset]');
        this.changes++;
        buttons.forEach((button) => {
            button.disabled = true;
        });
        try {
            await this.show(await request());
            this.region('ask').value = '';
        } catch (error) {
            Notification.exception(error);
        }
        buttons.forEach((button) => {
            button.disabled = false;
        });
        pending.resolve();
    }

    /**
     * Ask for new counts.
     */
    async refresh() {
        const changes = this.changes;
        try {
            const results = await getResults(this.pollid);
            this.region('offline').hidden = true;
            // Counts requested before a click must not undo what the click changed.
            if (changes === this.changes) {
                await this.show(results);
            }
        } catch (error) {
            this.region('offline').hidden = false;
            throw error;
        }
    }

    /**
     * Show results.
     *
     * @param {Object} results Results from the server.
     */
    async show(results) {
        const old = this.results;
        // Another tab may have ended the question. Keep the last results on the screen.
        if (results.status === 'waiting' && old?.sessionid) {
            results = {...old, status: 'closed'};
        }
        this.results = results;
        const running = ['open', 'frozen'].includes(results.status);
        const revealed = results.revealed || results.status === 'closed';
        if (running) {
            this.heartbeat.start();
        } else {
            this.heartbeat.stop();
        }
        this.region('launcher').hidden = running;
        this.region('stage').hidden = !results.sessionid;
        this.region('controls').hidden = !running;
        this.region('concealed').hidden = revealed;
        this.region('bars').hidden = !revealed;
        this.region('round').hidden = results.round < 2;
        this.region('total').textContent = results.total;
        this.toggleActions({
            reveal: !revealed,
            hide: revealed,
            freeze: results.status === 'open',
            resume: results.status === 'frozen',
            repoll: true,
            finish: true,
        });
        if (results.sessionid) {
            await this.showTexts(results, old);
            await this.showBars(results);
        }
    }

    /**
     * Show the buttons that make sense now.
     *
     * @param {Object} actions Action => whether it is offered.
     */
    toggleActions(actions) {
        Object.entries(actions).forEach(([action, offered]) => {
            this.root.querySelector(`[data-action="${action}"]`).hidden = !offered;
        });
    }

    /**
     * Show question, state and round, and announce a new state to screen readers.
     *
     * @param {Object} results Results.
     * @param {Object|null} old Results shown before.
     */
    async showTexts(results, old) {
        const [prompt, state, round] = await Promise.all([
            results.prompt || getString('lookatslide', 'mod_classpoll'),
            getString(`status:${results.status}`, 'mod_classpoll'),
            getString('round', 'mod_classpoll', results.round),
        ]);
        this.region('prompt').textContent = prompt;
        this.region('state').textContent = state;
        this.region('state').dataset.status = results.status;
        this.region('round').textContent = round;
        if (old?.status !== results.status || old?.round !== results.round) {
            this.region('live').textContent = results.round > 1 ? `${state}. ${round}` : state;
        }
    }

    /**
     * Draw the bars. Existing rows are updated in place, so they grow smoothly.
     *
     * @param {Object} results Results.
     */
    async showBars(results) {
        const list = this.region('bars');
        const id = String(results.sessionid);
        if (list.dataset.session !== id) {
            list.dataset.session = id;
            list.replaceChildren(...results.bars.map((bar) => this.createRow(bar)));
        }
        const before = results.round > 1
            ? await Promise.all(results.bars.map((bar) => getString('before', 'mod_classpoll', bar.previous)))
            : [];
        results.bars.forEach((bar, i) => {
            const row = list.children[i];
            row.querySelector('.clp-fill').style.inlineSize = `${bar.percent}%`;
            row.querySelector('.clp-value').textContent = `${bar.percent}% (${bar.count})`;
            const mark = row.querySelector('.clp-before');
            const text = row.querySelector('.clp-beforetext');
            mark.hidden = text.hidden = results.round < 2;
            mark.style.inlineSize = `${Math.max(bar.previous, 0)}%`;
            text.textContent = before[i] ?? '';
        });
    }

    /**
     * Create the row of a choice.
     *
     * @param {Object} bar Bar from the server.
     * @returns {HTMLElement}
     */
    createRow(bar) {
        const row = document.createElement('li');
        row.className = 'clp-row';
        const add = (parent, className, text = '') => {
            const element = document.createElement('span');
            element.className = className;
            element.textContent = text;
            parent.append(element);
            return element;
        };
        add(row, 'clp-label', bar.label);
        const track = add(row, 'clp-track');
        add(track, 'clp-fill');
        add(track, 'clp-before');
        add(row, 'clp-value');
        add(row, 'clp-beforetext');
        return row;
    }
}

/**
 * Start the console.
 *
 * @param {String} id ID of the root element.
 */
export const init = (id) => {
    new Console(document.getElementById(id));
};
