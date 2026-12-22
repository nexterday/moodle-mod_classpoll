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
 * Repeats a request while the page is visible.
 *
 * Every pause is shifted at random, so hundreds of phones that opened the page together do not ask together. After a
 * failure the pause doubles up to a limit.
 *
 * @module     mod_classpoll/heartbeat
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** Longest pause after repeated failures, in milliseconds. */
const MAXPAUSE = 15000;

/** Largest shift of a pause, as a share of it. */
const JITTER = 0.2;

export default class Heartbeat {
    /**
     * Constructor.
     *
     * @param {Function} beat Sends the request, returns a promise.
     * @param {Number} pause Milliseconds between two requests.
     */
    constructor(beat, pause) {
        this.beat = beat;
        this.pause = pause;
        this.failures = 0;
        this.timer = null;
        this.running = false;
        this.busy = false;
        document.addEventListener('visibilitychange', () => {
            if (this.running && !document.hidden) {
                this.run();
            }
        });
    }

    /**
     * Start, first request after one pause.
     */
    start() {
        if (!this.running) {
            this.running = true;
            this.plan();
        }
    }

    /**
     * Change the pause. It applies at once.
     *
     * @param {Number} pause Milliseconds between two requests.
     */
    setPause(pause) {
        if (this.pause !== pause) {
            this.pause = pause;
            this.plan();
        }
    }

    /**
     * Stop until the next start.
     */
    stop() {
        this.running = false;
        clearTimeout(this.timer);
    }

    /**
     * Plan the next request.
     */
    plan() {
        clearTimeout(this.timer);
        if (!this.running || document.hidden) {
            return;
        }
        const pause = Math.min(this.pause * 2 ** this.failures, MAXPAUSE);
        this.timer = setTimeout(() => this.run(), pause * (1 + JITTER * (2 * Math.random() - 1)));
    }

    /**
     * Send one request, then plan the next.
     */
    async run() {
        if (this.busy) {
            return;
        }
        clearTimeout(this.timer);
        this.busy = true;
        try {
            await this.beat();
            this.failures = 0;
        } catch (error) {
            this.failures++;
        }
        this.busy = false;
        this.plan();
    }
}
