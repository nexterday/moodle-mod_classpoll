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
            this.showQuestion(state);
        }
        this.mark();
        this.report();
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
        const typed = state.maxlength > 0;
        const input = this.region('input');
        this.region('choices').hidden = typed;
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
    }

    /**
     * An answer as people read it.
     *
     * @param {String} key Key of a choice or typed text.
     * @returns {String}
     */
    label(key) {
        if (this.state.maxlength) {
            return key;
        }
        return this.state.choices.find((choice) => choice.key === key)?.label ?? '';
    }

    /**
     * Say where the student stands.
     */
    async report() {
        const {status, discussing} = this.state;
        const answer = this.label(this.saved);
        let text = '';
        if (discussing) {
            text = await getString('discuss', 'mod_classpoll');
        } else if (status === 'frozen') {
            text = await getString(answer ? 'pausedwith' : 'paused', 'mod_classpoll', answer);
        } else if (status === 'open' && answer) {
            text = await getString('saved', 'mod_classpoll', answer);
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
