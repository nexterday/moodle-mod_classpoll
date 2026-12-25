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
import {draw} from './heatmap';
import Heartbeat from './heartbeat';
import {askQuestion, controlSession, getEntry, getResults, startSession} from './repository';

/** Milliseconds between two counts. */
const PAUSE = 1500;

/** The same while no question is running. */
const IDLE_PAUSE = 5000;

/** Milliseconds before another try to open the next round. */
const RETRY = 3000;

/** How far the clock may run apart from the server before it is corrected, in milliseconds. */
const TOLERANCE = 1500;

/** Actions that undo each other. Their buttons take turns. */
const OPPOSITES = {freeze: 'resume', resume: 'freeze', reveal: 'hide', hide: 'reveal'};

/** Labels with more characters are words or sentences. They get a line of their own on phones, sentences also on tablets. */
const WORD = 5;
const SENTENCE = 30;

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
        this.announced = '';
        this.next = Number(root.dataset.next);
        this.clock = null;
        this.deadline = 0;
        this.retryat = 0;
        this.heartbeat = new Heartbeat(() => this.refresh(), PAUSE);
        const rotating = Number(root.dataset.rotating);
        if (rotating) {
            this.entry = new Heartbeat(() => this.refreshEntry(), rotating * 1000);
            this.entry.start();
        }
        root.dataset.clpTheme = this.storedTheme() ?? root.dataset.clpTheme;
        root.addEventListener('click', (e) => this.click(e.target.closest('button')));
        this.region('ask').addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
            }
        });
        this.showNext();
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
        const {preset, action, tool, ask} = button?.dataset ?? {};
        if (preset) {
            this.change(() => startSession(this.pollid, preset, this.region('ask').value));
        } else if (ask) {
            this.change(() => askQuestion(this.pollid, Number(ask)));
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
     * @param {Function} fail Takes the error if there is one.
     */
    async change(request, fail = Notification.exception) {
        const pending = new Pending('mod_classpoll/change');
        const buttons = this.root.querySelectorAll('[data-action], [data-preset], [data-ask]');
        const focused = [...buttons].find((button) => button === document.activeElement);
        this.changes++;
        buttons.forEach((button) => {
            button.disabled = true;
        });
        try {
            await this.show(await request());
            this.region('ask').value = '';
        } catch (error) {
            fail(error);
        }
        buttons.forEach((button) => {
            button.disabled = false;
        });
        if (focused) {
            this.restoreFocus(focused);
        }
        pending.resolve();
    }

    /**
     * Give the focus back after a change. Browsers take it from buttons that are disabled or hidden, and people who use the
     * keyboard would have to start again at the top of the page. It never moves to a button that does something unrelated,
     * so pressing Enter twice does no harm.
     *
     * @param {HTMLButtonElement} button Button that had the focus.
     */
    restoreFocus(button) {
        const active = document.activeElement;
        if (active && active !== document.body && active !== button) {
            return;
        }
        const opposite = this.root.querySelector(`[data-action="${OPPOSITES[button.dataset.action]}"]`);
        [button, opposite, this.region('ask'), this.region('prompt')]
            .find((element) => element?.getClientRects().length > 0)
            ?.focus();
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
     * Get the next PIN and QR code.
     */
    async refreshEntry() {
        const {pin, qr, seconds} = await getEntry(this.pollid);
        this.region('pin').textContent = pin;
        const image = new DOMParser().parseFromString(qr, 'image/svg+xml').documentElement;
        this.region('qrcode').replaceChildren(document.importNode(image, true));
        this.entry.pause = seconds * 1000;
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
            const {lost, recap} = results;
            results = {...old, status: 'closed', discussing: false, lost, recap};
        }
        this.results = results;
        if (results.questionid && results.questionid !== old?.questionid) {
            this.passQuestion(results.questionid);
        }
        const running = ['open', 'frozen'].includes(results.status);
        const revealed = results.revealed || results.status === 'closed';
        if (running || this.region('pace')) {
            this.heartbeat.setPause(running ? PAUSE : IDLE_PAUSE);
            this.heartbeat.start();
        } else {
            this.heartbeat.stop();
        }
        this.showClock(results);
        this.showPace(results);
        this.region('launcher').hidden = running;
        this.region('stage').hidden = !results.sessionid;
        this.region('controls').hidden = !running;
        this.region('concealed').hidden = revealed;
        this.region('answers').hidden = !revealed;
        this.showPicture(results, revealed);
        this.region('round').hidden = results.round < 2;
        this.region('total').textContent = results.total;
        this.toggleActions({
            reveal: !revealed,
            solve: results.solvable && !results.solution,
            hide: revealed,
            freeze: results.status === 'open',
            resume: results.status === 'frozen',
            discuss: !results.discussing && this.root.dataset.discussion !== '',
            reopen: results.discussing,
            repoll: !results.discussing,
            finish: true,
        });
        if (results.sessionid) {
            await this.showTexts(results);
            await this.showBars(results);
            await this.showDetails(results);
        }
    }

    /**
     * Start, correct or stop the clock of a discussion.
     *
     * @param {Object} results Results.
     */
    showClock(results) {
        this.region('discussion').hidden = !results.discussing;
        if (!results.discussing) {
            clearInterval(this.clock);
            this.clock = null;
            return;
        }
        const deadline = Date.now() + results.seconds * 1000;
        // The server counts whole seconds. Small differences would make the clock jump.
        if (!this.clock || Math.abs(deadline - this.deadline) > TOLERANCE) {
            this.deadline = deadline;
        }
        this.clock ??= setInterval(() => this.tick(), 250);
        this.tick();
    }

    /**
     * Show the time that is left and open the next round at the end.
     */
    tick() {
        const now = Date.now();
        const left = Math.max(0, Math.ceil((this.deadline - now) / 1000));
        this.region('timer').textContent = `${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}`;
        if (left === 0 && now >= this.retryat) {
            this.retryat = Infinity;
            const {sessionid} = this.results;
            const retry = () => {
                this.retryat = Date.now() + RETRY;
            };
            this.change(() => controlSession(this.pollid, sessionid, 'reopen'), () => null).then(retry).catch(retry);
        }
    }

    /**
     * Show whether many students are lost.
     *
     * @param {Object} results Results.
     */
    async showPace(results) {
        const {lost, recap} = results;
        const pace = this.region('pace');
        if (pace) {
            pace.textContent = await getString(recap ? 'pace:recap' : 'pace:fine', 'mod_classpoll', lost);
            pace.classList.toggle('clp-recapwanted', recap);
        }
    }

    /**
     * Mark a prepared question as asked and move on to the one after it.
     *
     * @param {Number} questionid Question on the screen. Instant questions are not in the deck and change nothing.
     */
    passQuestion(questionid) {
        const item = this.root.querySelector(`[data-question="${questionid}"]`);
        if (item) {
            item.querySelector('[data-asked]').hidden = false;
            this.next = Number(item.nextElementSibling?.dataset.question ?? 0);
            this.showNext();
        }
    }

    /**
     * Offer the next prepared question. The buttons do not name it, because the class is watching.
     */
    async showNext() {
        const deck = this.region('deck');
        if (!deck) {
            return;
        }
        const next = this.next;
        const number = [...deck.children].findIndex((item) => Number(item.dataset.question) === next) + 1;
        const text = number ? await getString('asknext', 'mod_classpoll', {number, total: deck.children.length}) : '';
        if (next !== this.next) {
            return;
        }
        this.root.querySelectorAll('.clp-next').forEach((button) => {
            button.hidden = !number;
            button.dataset.ask = next || '';
            button.textContent = text;
        });
        this.region('deckend').hidden = number > 0;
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
     */
    async showTexts(results) {
        const [prompt, state, round] = await Promise.all([
            results.prompt || getString('lookatslide', 'mod_classpoll'),
            getString(`status:${results.discussing ? 'discussing' : results.status}`, 'mod_classpoll'),
            getString('round', 'mod_classpoll', results.round),
        ]);
        if (this.results !== results) {
            return;
        }
        this.region('prompt').textContent = prompt;
        this.region('state').textContent = state;
        this.region('state').dataset.status = results.status;
        this.region('round').textContent = round;
        const news = [results.sessionid, state, results.round].join();
        if (this.announced !== news) {
            this.announced = news;
            this.region('live').textContent = results.round > 1 ? `${state}. ${round}` : state;
        }
    }

    /**
     * Show the picture of a question, and what students marked in it.
     *
     * @param {Object} results Results.
     * @param {Boolean} revealed Whether answers may be seen.
     */
    showPicture(results, revealed) {
        const image = this.region('image');
        const map = this.region('heatmap');
        const {picture, picturetext, spots, areas} = results;
        this.region('picture').hidden = !picture;
        map.hidden = !revealed;
        if (!picture) {
            image.removeAttribute('src');
            return;
        }
        image.alt = picturetext;
        // The size is only known when the picture has arrived.
        image.onload = () => draw(map, spots, image.naturalHeight / image.naturalWidth);
        if (image.getAttribute('src') !== picture) {
            image.src = picture;
        } else if (image.naturalWidth) {
            image.onload();
        }
        this.region('areas').replaceChildren(...areas.map(({x, y, w, h}) => {
            const area = document.createElement('span');
            area.className = 'clp-area';
            Object.assign(area.style, {left: `${x / 10}%`, top: `${y / 10}%`, width: `${w / 10}%`, height: `${h / 10}%`});
            return area;
        }));
    }

    /**
     * Draw the bars. Existing rows are updated in place, so they grow smoothly.
     *
     * @param {Object} results Results.
     */
    async showBars(results) {
        const [correct, ...before] = await Promise.all([
            getString('correcttag', 'mod_classpoll'),
            ...(results.round > 1 ? results.bars.map((bar) => getString('before', 'mod_classpoll', bar.previous)) : []),
        ]);
        // Newer results may have arrived in the meantime.
        if (this.results !== results) {
            return;
        }
        const list = this.region('bars');
        // Groups of numbers change while answers come in, choices only with the question.
        const id = JSON.stringify([results.sessionid, results.bars.map((bar) => bar.label)]);
        if (this.rows !== id) {
            this.rows = id;
            list.replaceChildren(...results.bars.map((bar) => this.createRow(bar)));
            const longest = Math.max(0, ...results.bars.map(({label}) => label.length));
            list.classList.toggle('clp-bars-words', longest > WORD);
            list.classList.toggle('clp-bars-long', longest > SENTENCE);
        }
        results.bars.forEach((bar, i) => {
            const row = list.children[i];
            row.querySelector('.clp-fill').style.inlineSize = `${bar.percent}%`;
            row.querySelector('.clp-value').textContent = `${bar.percent}% (${bar.count})`;
            const mark = row.querySelector('.clp-before');
            const text = row.querySelector('.clp-beforetext');
            mark.hidden = text.hidden = results.round < 2;
            mark.style.inlineSize = `${Math.max(bar.previous, 0)}%`;
            text.textContent = before[i] ?? '';
            row.classList.toggle('clp-correct', bar.correct);
            row.querySelector('.clp-mark').textContent = bar.correct ? `✓ ${correct}` : '';
        });
    }

    /**
     * Show words, single answers, statistics and the correct answer.
     *
     * @param {Object} results Results.
     */
    async showDetails(results) {
        const solution = results.solution ? await getString('solution', 'mod_classpoll', results.solution) : '';
        if (this.results !== results) {
            return;
        }
        this.region('solution').textContent = solution;
        this.region('note').textContent = results.note;
        this.region('words').replaceChildren(...results.words.map(({text, count, size}) => {
            const item = document.createElement('li');
            item.dataset.size = size;
            item.textContent = text;
            const number = document.createElement('span');
            number.className = 'clp-times';
            number.textContent = ` ${count}`;
            item.append(number);
            return item;
        }));
        this.region('texts').replaceChildren(...results.texts.map((text) => {
            const item = document.createElement('li');
            item.textContent = text;
            return item;
        }));
        ['bars', 'words', 'texts', 'note', 'solution'].forEach((name) => {
            this.region(name).hidden = !this.region(name).hasChildNodes();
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
        const label = add(row, 'clp-label', bar.label);
        add(label, 'clp-mark');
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
