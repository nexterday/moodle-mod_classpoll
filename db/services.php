<?php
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
 * Web services of the class poll activity.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'mod_classpoll_get_state' => [
        'classname' => 'mod_classpoll\external\get_state',
        'description' => 'Heartbeat of the student screen: what the room shows now.',
        'type' => 'read',
        'ajax' => true,
        'readonlysession' => true,
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    'mod_classpoll_submit_vote' => [
        'classname' => 'mod_classpoll\external\submit_vote',
        'description' => 'Save or change the answer of the current user.',
        'type' => 'write',
        'capabilities' => 'mod/classpoll:vote',
        'ajax' => true,
        'readonlysession' => true,
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    'mod_classpoll_get_results' => [
        'classname' => 'mod_classpoll\external\get_results',
        'description' => 'Live results for the projector.',
        'type' => 'read',
        'capabilities' => 'mod/classpoll:control',
        'ajax' => true,
        'readonlysession' => true,
    ],
    'mod_classpoll_start_session' => [
        'classname' => 'mod_classpoll\external\start_session',
        'description' => 'Ask an instant question.',
        'type' => 'write',
        'capabilities' => 'mod/classpoll:control',
        'ajax' => true,
    ],
    'mod_classpoll_ask_question' => [
        'classname' => 'mod_classpoll\external\ask_question',
        'description' => 'Ask a prepared question.',
        'type' => 'write',
        'capabilities' => 'mod/classpoll:control',
        'ajax' => true,
    ],
    'mod_classpoll_control_session' => [
        'classname' => 'mod_classpoll\external\control_session',
        'description' => 'Pause, resume, show, solve, hide, discuss, ask again or end the current question.',
        'type' => 'write',
        'capabilities' => 'mod/classpoll:control',
        'ajax' => true,
    ],
    'mod_classpoll_get_entry' => [
        'classname' => 'mod_classpoll\external\get_entry',
        'description' => 'Current PIN and QR code of a room where they change.',
        'type' => 'read',
        'capabilities' => 'mod/classpoll:control',
        'ajax' => true,
        'readonlysession' => true,
    ],
    'mod_classpoll_signal_confusion' => [
        'classname' => 'mod_classpoll\external\signal_confusion',
        'description' => 'The current user is lost.',
        'type' => 'write',
        'capabilities' => 'mod/classpoll:vote',
        'ajax' => true,
        'readonlysession' => true,
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    'mod_classpoll_open_room' => [
        'classname' => 'mod_classpoll\external\open_room',
        'description' => 'Open a room in the Moodle App: own answer, participation and whether a PIN is needed.',
        'type' => 'write',
        'capabilities' => 'mod/classpoll:vote',
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    // Open rooms. These run without login and without cookies, a signed ticket from the answer page is the only proof.
    'mod_classpoll_visitor_state' => [
        'classname' => 'mod_classpoll\external\visitor_state',
        'description' => 'Heartbeat of the answer screen for people who are not enrolled.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => false,
        'readonlysession' => true,
    ],
    'mod_classpoll_visitor_vote' => [
        'classname' => 'mod_classpoll\external\visitor_vote',
        'description' => 'Save or change the answer of somebody who is not enrolled.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => false,
        'readonlysession' => true,
    ],
    'mod_classpoll_visitor_confusion' => [
        'classname' => 'mod_classpoll\external\visitor_confusion',
        'description' => 'Somebody who is not enrolled is lost.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => false,
        'readonlysession' => true,
    ],
];
