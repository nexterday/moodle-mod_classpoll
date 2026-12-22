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
 * Answer screen of a student in the Moodle App.
 *
 * The app runs this file as it is, with the screen as "this". It is not an AMD module and has no build. It mirrors
 * amd/src/responder.js, but fills the fields of "room" and leaves drawing to responder.html.
 *
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/* eslint-disable babel/no-invalid-this, no-invalid-this */

const screen = this;
const site = screen.CoreSitesProvider.getCurrentSite();
const pollid = Number(screen.CONTENT_OTHERDATA.pollid);

/** Milliseconds between two heartbeats, and the longest pause after repeated failures. */
const PAUSE = 2000;
const MAXPAUSE = 15000;

/** Largest shift of a pause, as a share of it. Phones that opened the room together must not ask together. */
const JITTER = 0.2;

/** Places in a picture are given in thousandths of its width and height. */
const SCALE = 1000;

/** How far an arrow key moves the mark in a picture, alone and together with the shift key. */
const STEP = 20;
const LARGE_STEP = 100;

/** Direction of the arrow keys. */
const ARROWS = {ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1]};

/** Nothing here may come from the cache of the app. */
const LIVE = {getFromCache: false, saveToCache: false, emergencyCache: false, reusePending: false};

/** Where the app remembers who has entered a changing PIN. */
const PASS_KEY = `mod_classpoll/pass/${site.getId()}/${pollid}`;

const room = {
    loaded: false,
    admitted: false,
    problem: '',
    code: '',
    pass: '',
    status: 'waiting',
    state: null,
    saved: '',
    wanted: null,
    draft: '',
    ring: false,
    typed: '',
    empty: false,
    failure: null,
    offline: false,
    busy: false,
    confusion: false,
    lost: false,
    lostfailure: null,
    recap: false,
    attended: 0,
    total: 0,
    percent: 0,
};
screen.room = room;

let ticket = '';
let opened = null;
let sending = false;
let failures = 0;
let timer = null;
let losttimer = null;
let left = false;

/** Tell the app to draw the screen again. */
const draw = () => {
    if (!left) {
        screen.ChangeDetectorRef?.markForCheck?.();
    }
};

const storedPass = () => {
    try {
        return window.localStorage.getItem(PASS_KEY) ?? '';
    } catch (error) {
        return '';
    }
};

const storePass = (pass) => {
    room.pass = pass;
    try {
        window.localStorage.setItem(PASS_KEY, pass);
    } catch (error) {
        // Without storage students enter the PIN again when they come back.
    }
};

/** Whether somebody can see the screen. The app keeps it when another page covers it. */
const isVisible = () => !document.hidden && !screen.componentContainer?.closest?.('.ion-page-hidden');

/** Lock the button for lost students until it can be used again. */
const pauseConfusion = (seconds) => {
    clearTimeout(losttimer);
    room.lost = seconds > 0;
    if (room.lost) {
        losttimer = setTimeout(() => {
            room.lost = false;
            draw();
        }, seconds * 1000);
    }
};

/** Show a state from the server. */
const show = (state) => {
    const old = room.state;
    if (!old || old.sessionid !== state.sessionid || old.round !== state.round) {
        const known = opened && opened.sessionid === state.sessionid && opened.round === state.round;
        room.saved = known ? opened.answer : '';
        room.wanted = null;
        room.draft = '';
        room.typed = room.saved;
        room.empty = false;
        room.failure = null;
        opened = null;
    }
    room.state = state;
    room.status = state.status;
    if (room.status !== 'open') {
        room.draft = '';
    }
};

/** Ask for the state of the room. */
const refresh = async() => {
    const state = await site.read('mod_classpoll_get_state', {pollid, ticket, pass: room.pass}, {...LIVE});
    ticket = state.ticket || ticket;
    show(state);
};

/** Open the room, with a PIN if there is one. */
const open = async(code = '') => {
    const answer = await site.write('mod_classpoll_open_room', {pollid, code, pass: room.pass || storedPass()});
    room.admitted = answer.admitted;
    room.problem = answer.problem;
    storePass(answer.pass);
    if (answer.admitted) {
        opened = answer;
        ['confusion', 'recap', 'attended', 'total', 'percent'].forEach((name) => {
            room[name] = answer[name];
        });
        pauseConfusion(answer.wait);
        await refresh();
    }
    room.loaded = true;
};

/** Go back to the PIN if the pass has run out. */
const checkEntry = (error) => {
    if (error?.errorcode !== 'error:notadmitted') {
        return false;
    }
    ticket = '';
    room.admitted = false;
    room.problem = error.message ?? '';
    room.state = null;
    storePass('');
    return true;
};

/** One heartbeat, then plan the next. */
const beat = async() => {
    if (isVisible() && !room.busy) {
        try {
            if (!room.loaded) {
                await open();
            } else if (room.admitted && room.state) {
                await refresh();
            } else if (room.admitted) {
                await open();
            }
            failures = 0;
            room.offline = false;
        } catch (error) {
            if (!checkEntry(error)) {
                failures++;
                room.offline = true;
                room.loaded = true;
                room.admitted = room.admitted || !room.problem;
            }
        }
        draw();
    }
    if (!left) {
        const pause = Math.min(PAUSE * 2 ** failures, MAXPAUSE);
        timer = setTimeout(beat, pause * (1 + JITTER * (2 * Math.random() - 1)));
    }
};

/** Send the PIN. */
screen.enter = async() => {
    const code = String(room.code ?? '').trim();
    if (!code || room.busy) {
        return;
    }
    room.busy = true;
    try {
        await open(code);
        room.offline = false;
    } catch (error) {
        room.problem = error?.message ?? '';
    }
    room.code = '';
    room.busy = false;
    draw();
};

/** An answer as people read it. */
screen.label = (key) => {
    if (!room.state || room.state.maxlength || room.state.picture) {
        return key;
    }
    return room.state.choices.find((choice) => choice.key === key)?.label ?? '';
};

/** Take an answer. Taps during a request are kept, only the last one is sent. */
screen.choose = async(key) => {
    room.wanted = key;
    room.draft = '';
    room.empty = false;
    room.failure = null;
    if (sending) {
        return;
    }
    sending = true;
    while (room.wanted !== null) {
        const sent = room.wanted;
        const {sessionid, round} = room.state;
        let failure = null;
        let answer = '';
        try {
            ({answer} = await site.write(
                'mod_classpoll_submit_vote',
                {pollid, sessionid, round, answer: sent, pass: room.pass}
            ));
        } catch (error) {
            failure = error ?? {};
        }
        const current = room.state?.sessionid === sessionid && room.state?.round === round;
        if (current && !failure) {
            room.saved = answer;
        }
        if (failure || room.wanted === sent) {
            room.wanted = null;
        }
        if (failure && !checkEntry(failure) && current) {
            room.failure = {message: failure.message ?? ''};
        }
        draw();
    }
    sending = false;
};

/** The place of the mark, empty for none. */
screen.mark = () => room.draft || (room.wanted ?? room.saved);

/** Move the mark with the arrow keys. Nothing is sent until the student presses Enter. */
screen.movePlace = (event) => {
    const direction = event.type === 'click' ? [0, 0] : ARROWS[event.key];
    if (!direction || room.status !== 'open') {
        return;
    }
    event.preventDefault();
    const step = event.shiftKey ? LARGE_STEP : STEP;
    const start = (screen.mark() || `${SCALE / 2},${SCALE / 2}`).split(',');
    room.draft = start.map((value, i) => Math.min(SCALE, Math.max(0, Number(value) + direction[i] * step))).join(',');
};

/** Show where the keyboard is. The app takes the outline away from everything. */
screen.focusPlace = (event) => {
    room.ring = event.currentTarget.matches(':focus-visible');
};

/** Take the place in the picture that was tapped, or the one chosen with the arrow keys. */
screen.place = (event) => {
    if (room.status !== 'open') {
        return;
    }
    // Keyboards and screen readers send a click without a position.
    if (event.detail === 0) {
        if (room.draft) {
            screen.choose(room.draft);
        } else {
            screen.movePlace(event);
        }
        return;
    }
    const box = event.currentTarget.getBoundingClientRect();
    const share = (value, size) => Math.round(Math.min(1, Math.max(0, value / size)) * SCALE);
    screen.choose(`${share(event.clientX - box.left, box.width)},${share(event.clientY - box.top, box.height)}`);
};

/** Where the mark is, in percent. */
screen.spot = (axis) => 100 * Number(screen.mark().split(',')[axis]) / SCALE;

/** The same in whole percent, for reading aloud. */
screen.percent = (axis) => Math.round(screen.spot(axis));

/** Take what was typed. */
screen.sendTyped = () => {
    const answer = String(room.typed ?? '').trim();
    room.empty = answer === '';
    if (answer) {
        screen.choose(answer);
    }
};

/** Tell the lecturer that somebody is lost. */
screen.signalConfusion = async() => {
    room.lost = true;
    room.lostfailure = null;
    try {
        const {wait} = await site.write('mod_classpoll_signal_confusion', {pollid, pass: room.pass});
        pauseConfusion(wait);
    } catch (error) {
        room.lost = false;
        if (!checkEntry(error)) {
            room.lostfailure = {message: error?.message ?? ''};
        }
    }
    draw();
};

screen.ngOnDestroy = () => {
    left = true;
    clearTimeout(timer);
    clearTimeout(losttimer);
};

beat();
