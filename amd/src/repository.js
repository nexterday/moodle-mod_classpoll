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
 * Calls the web services of the activity.
 *
 * @module     mod_classpoll/repository
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';

/** Milliseconds before a heartbeat is given up. */
const TIMEOUT = 10000;

/** Errors that only a new login or a new PIN can fix. The page asks for them after a reload. */
const ENTRY_ERRORS = ['servicerequireslogin', 'invalidsesskey', 'requireloginerror', 'error:notadmitted'];

/**
 * Call a service.
 *
 * @param {String} name Name without the plugin prefix.
 * @param {Object} args Arguments.
 * @param {Boolean} login Whether to send the login session along.
 * @returns {Promise<Object>}
 */
const call = async(name, args, login = true) => {
    try {
        return await Promise.resolve(Ajax.call([{methodname: `mod_classpoll_${name}`, args}], true, login)[0]);
    } catch (error) {
        if (error?.errorcode === 'error:notadmitted') {
            window.location.reload();
        }
        throw error;
    }
};

/**
 * Call a service in the background, without keeping the login session alive.
 *
 * @param {String} name Name without the plugin prefix.
 * @param {Object} args Arguments.
 * @param {Boolean} login Whether to send the login session along.
 * @returns {Promise<Object>}
 */
const poll = async(name, args, login = true) => {
    try {
        return await Promise.resolve(Ajax.call([{methodname: `mod_classpoll_${name}`, args}], true, login, true, TIMEOUT)[0]);
    } catch (error) {
        if (ENTRY_ERRORS.includes(error?.errorcode)) {
            window.location.reload();
        }
        throw error;
    }
};

/**
 * What a student can do.
 *
 * @param {Number} pollid Room.
 * @returns {Object}
 */
export const student = (pollid) => ({
    getState: (ticket) => poll('get_state', {pollid, ticket}),
    vote: (ticket, sessionid, round, answer) => call('submit_vote', {pollid, sessionid, round, answer}),
    signalConfusion: () => call('signal_confusion', {pollid}),
});

/**
 * What somebody who is not enrolled can do. These requests carry a ticket instead of the login.
 *
 * @param {Number} pollid Room.
 * @returns {Object}
 */
export const visitor = (pollid) => ({
    getState: (ticket) => poll('visitor_state', {pollid, ticket}, false),
    vote: (ticket, sessionid, round, answer) => call('visitor_vote', {pollid, ticket, sessionid, round, answer}, false),
    signalConfusion: (ticket) => call('visitor_confusion', {pollid, ticket}, false),
});

export const getResults = (pollid) => poll('get_results', {pollid});
export const getEntry = (pollid) => poll('get_entry', {pollid});
export const startSession = (pollid, preset, prompt) => call('start_session', {pollid, preset, prompt});
export const askQuestion = (pollid, questionid) => call('ask_question', {pollid, questionid});
export const controlSession = (pollid, sessionid, action) => call('control_session', {pollid, sessionid, action});
