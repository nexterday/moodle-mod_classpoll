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
 * Answer screen of a student.
 *
 * @module     mod_classpoll/responder
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Pending from 'core/pending';
import {getString} from 'core/str';
import Heartbeat from './heartbeat';
import {student, visitor} from './repository';

/** Milliseconds between two heartbeats. */
const PAUSE = 2000;

/** Places in a picture are given in thousandths of its width and height. */
const SCALE = 1000;

/** How far an arrow key moves the mark in a picture, alone and together with the shift key. */
const STEP = 20;
const LARGE_STEP = 100;

/** Labels with more characters are sentences and get a line of their own. */
const LONGLABEL = 30;

/** Direction of the arrow keys. */
const ARROWS = {ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1]};

class Responder {
    /**
     * Constructor.
     *
     * @param {HTMLElement} root Root of the template.
     */
    constructor(root) {
        this.root = root;
        this.service = (root.dataset.visitor ? visitor : student)(Number(root.dataset.pollid));
        this.ticket = root.dataset.ticket;
        this.state = null;
        this.saved = root.dataset.answer;
        this.wanted = null;
        this.sending = false;
        this.draft = null;
        this.region('place').addEventListener('click', (e) => this.place(e));
        this.region('place').addEventListener('keydown', (e) => this.movePlace(e));
        this.region('choices').addEventListener('click', (e) => {
            const button = e.target.closest('button');
            if (button) {
                this.choose(button.dataset.key);
            }
        });
        this.region('typed').addEventListener('submit', (e) => {
            e.preventDefault();
            this.sendTyped();
        });
        this.region('lost')?.addEventListener('click', () => this.signalConfusion());
        if (Number(root.dataset.wait)) {
            this.pauseConfusion(Number(root.dataset.wait));
        }
        this.show(JSON.parse(root.dataset.state));
        new Heartbeat(() => this.refresh(), PAUSE).start();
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
     * Ask for the state of the room.
     */
    async refresh() {
        try {
            const state = await this.service.getState(this.ticket);
            this.ticket = state.ticket || this.ticket;
            this.region('offline').hidden = true;
            this.show(state);
        } catch (error) {
            this.region('offline').hidden = false;
            throw error;
        }
    }

    /**
     * Show a state.
     *
     * @param {Object} state State from the server.
     */
    show(state) {
        const old = this.state;
        this.state = state;
        const sameQuestion = old && old.sessionid === state.sessionid && old.round === state.round;
        if (sameQuestion && old.status === state.status && old.discussing === state.discussing) {
            return;
        }
        const waiting = state.status === 'waiting';
        this.region('waiting').hidden = !waiting;
        this.region('question').hidden = waiting;
        if (!sameQuestion) {
            if (old) {
                this.saved = '';
            }
            this.wanted = null;
            this.draft = null;
            this.showQuestion(state);
            if (old) {
                this.announce(state);
            }
        }
        this.mark();
        this.report();
    }

    /**
     * Tell screen readers that the question has changed, because this happens without any action of the student.
     *
     * @param {Object} state State from the server.
     */
    async announce(state) {
        let text = '';
        if (state.status === 'waiting') {
            text = await getString('waiting', 'mod_classpoll');
        } else {
            const prompt = state.prompt || await getString('lookatslide', 'mod_classpoll');
            text = await getString(state.round > 1 ? 'news:round' : 'news:question', 'mod_classpoll', prompt);
        }
        if (this.state.sessionid === state.sessionid && this.state.round === state.round) {
            this.region('news').textContent = text;
        }
    }

    /**
     * Fill in question and choices.
     *
     * @param {Object} state State from the server.
     */
    async showQuestion(state) {
        this.region('choices').replaceChildren(...state.choices.map(({key, label}) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'clp-choice';
            button.dataset.key = key;
            button.textContent = label;
            return button;
        }));
        this.region('choices').classList.toggle('clp-choices-long', state.choices.some(({label}) => label.length > LONGLABEL));
        const typed = state.maxlength > 0;
        const input = this.region('input');
        this.region('choices').hidden = typed || state.picture !== '';
        this.region('tap').hidden = !state.picture;
        if (state.picture) {
            this.region('image').src = state.picture;
            this.region('image').alt = state.picturetext;
        } else {
            this.region('image').removeAttribute('src');
        }
        this.region('typed').hidden = !typed;
        // Phones offer a keyboard with digits and a minus sign for this type.
        input.type = state.qtype === 'numeric' ? 'number' : 'text';
        input.step = 'any';
        input.maxLength = state.maxlength || 1;
        input.value = this.saved;
        this.region('anonymous').hidden = !state.anonymous;
        this.region('round').hidden = state.round < 2;
        const [prompt, round, label] = await Promise.all([
            state.prompt || getString('lookatslide', 'mod_classpoll'),
            getString('round', 'mod_classpoll', state.round),
            typed ? getString(`answerlabel:${state.qtype}`, 'mod_classpoll') : '',
        ]);
        if (this.state.sessionid === state.sessionid) {
            this.region('prompt').textContent = prompt;
            this.region('round').textContent = round;
            this.region('typedlabel').textContent = label;
        }
    }

    /**
     * Mark the chosen button and lock all of them while voting is paused.
     */
    mark() {
        const answer = this.wanted ?? this.saved;
        this.region('choices').querySelectorAll('button').forEach((button) => {
            button.setAttribute('aria-pressed', String(button.dataset.key === answer));
            button.disabled = this.state.status !== 'open';
        });
        this.region('typed').querySelectorAll('input, button').forEach((element) => {
            element.disabled = this.state.status !== 'open';
        });
        this.region('place').disabled = this.state.status !== 'open';
        this.markPlace(this.draft ?? answer);
    }

    /**
     * Show the mark in the picture.
     *
     * @param {String} place Place, empty for none.
     */
    markPlace(place) {
        const spot = this.region('spot');
        spot.hidden = !this.state.picture || !place;
        if (!spot.hidden) {
            const [x, y] = place.split(',').map((value) => `${100 * value / SCALE}%`);
            spot.style.left = x;
            spot.style.top = y;
        }
    }

    /**
     * Take the place that was tapped, or the one chosen with the arrow keys.
     *
     * @param {MouseEvent} e Event.
     */
    place(e) {
        // Keyboards and screen readers send a click without a position.
        if (e.detail === 0) {
            if (this.draft) {
                this.choose(this.draft);
            } else {
                this.movePlace(e);
            }
            return;
        }
        const box = this.region('image').getBoundingClientRect();
        const share = (value, size) => Math.round(Math.min(1, Math.max(0, value / size)) * SCALE);
        this.choose(`${share(e.clientX - box.left, box.width)},${share(e.clientY - box.top, box.height)}`);
    }

    /**
     * Move the mark with the arrow keys. Nothing is sent until the student presses Enter.
     *
     * @param {Event} e Event.
     */
    async movePlace(e) {
        const direction = e.type === 'click' ? [0, 0] : ARROWS[e.key];
        if (!direction || this.state.status !== 'open') {
            return;
        }
        e.preventDefault();
        const step = e.shiftKey ? LARGE_STEP : STEP;
        const start = (this.draft || this.saved || `${SCALE / 2},${SCALE / 2}`).split(',');
        const [x, y] = start.map((value, i) => Math.min(SCALE, Math.max(0, Number(value) + direction[i] * step)));
        const draft = this.draft = `${x},${y}`;
        this.markPlace(draft);
        const position = {left: Math.round(100 * x / SCALE), top: Math.round(100 * y / SCALE)};
        const text = await getString('picture:position', 'mod_classpoll', position);
        if (this.draft === draft) {
            this.region('status').textContent = text;
        }
    }

    /**
     * An answer as people read it.
     *
     * @param {String} key Key of a choice or typed text.
     * @returns {String}
     */
    label(key) {
        if (this.state.maxlength || this.state.picture) {
            return key;
        }
        return this.state.choices.find((choice) => choice.key === key)?.label ?? '';
    }

    /**
     * Say where the student stands.
     */
    async report() {
        const {status, discussing, picture} = this.state;
        // The place of a mark is easier to see than to read.
        const kind = picture ? ':picture' : '';
        const answer = this.label(this.saved);
        let text = '';
        if (discussing) {
            text = await getString('discuss', 'mod_classpoll');
        } else if (status === 'frozen') {
            text = await getString(answer ? `pausedwith${kind}` : 'paused', 'mod_classpoll', answer);
        } else if (status === 'open' && answer) {
            text = await getString(`saved${kind}`, 'mod_classpoll', answer);
        }
        // A newer report may have finished first.
        if (this.state.status === status && this.state.discussing === discussing && this.label(this.saved) === answer) {
            this.region('status').textContent = text;
        }
    }

    /**
     * Tell the lecturer that somebody is lost.
     */
    async signalConfusion() {
        const pending = new Pending('mod_classpoll/lost');
        this.region('lost').disabled = true;
        try {
            const {wait} = await this.service.signalConfusion(this.ticket);
            await this.pauseConfusion(wait);
        } catch (error) {
            this.region('lost').disabled = false;
            this.region('lostnote').textContent = await getString('lost:failed', 'mod_classpoll', error.message ?? '');
        }
        pending.resolve();
    }

    /**
     * Say that the signal has arrived and lock the button until it can be used again.
     *
     * @param {Number} seconds Seconds.
     */
    async pauseConfusion(seconds) {
        this.region('lost').disabled = true;
        setTimeout(() => {
            this.region('lost').disabled = false;
            this.region('lostnote').textContent = '';
        }, seconds * 1000);
        this.region('lostnote').textContent = await getString('lost:sent', 'mod_classpoll');
    }

    /**
     * Take what was typed.
     */
    async sendTyped() {
        const input = this.region('input');
        const answer = input.value.trim();
        if (answer) {
            this.choose(answer);
            return;
        }
        const name = this.state.qtype === 'numeric' ? 'error:notanumber' : 'error:emptyanswer';
        this.region('status').textContent = await getString(name, 'mod_classpoll');
        input.focus();
    }

    /**
     * Take an answer. Taps during a request are kept, only the last one is sent.
     *
     * @param {String} key Key of the choice or typed text.
     */
    async choose(key) {
        this.wanted = key;
        this.draft = null;
        this.mark();
        if (this.sending) {
            return;
        }
        const pending = new Pending('mod_classpoll/vote');
        this.sending = true;
        while (this.wanted !== null) {
            const sent = this.wanted;
            const {sessionid, round} = this.state;
            let failure = null;
            let answer = '';
            try {
                ({answer} = await this.service.vote(this.ticket, sessionid, round, sent));
            } catch (error) {
                failure = error;
            }
            const current = this.state.sessionid === sessionid && this.state.round === round;
            if (current && !failure) {
                this.saved = answer;
            }
            if (failure || this.wanted === sent) {
                this.wanted = null;
            }
            this.mark();
            await this.report();
            if (current && failure) {
                this.region('status').textContent = await getString('notsaved', 'mod_classpoll', failure.message ?? '');
            }
        }
        this.sending = false;
        pending.resolve();
    }
}

/**
 * Start the answer screen.
 *
 * @param {String} id ID of the root element.
 */
export const init = (id) => {
    new Responder(document.getElementById(id));
};
