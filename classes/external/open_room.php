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

declare(strict_types=1);

namespace mod_classpoll\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use mod_classpoll\local\admission;
use mod_classpoll\local\ballot;
use mod_classpoll\local\confusion;
use mod_classpoll\local\join_code;
use mod_classpoll\local\participation;
use mod_classpoll\local\recap;
use mod_classpoll\local\room;
use mod_classpoll\local\session_manager;

/**
 * What a student finds when opening a room in the Moodle App: own answer, participation and whether a PIN is needed.
 *
 * The app has no browser session, so a changing PIN is exchanged for a pass that the app sends along.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class open_room extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'pollid' => new external_value(PARAM_INT, 'Room'),
            'code' => new external_value(PARAM_TEXT, 'PIN as typed, only needed where it changes', VALUE_DEFAULT, ''),
            'pass' => new external_value(PARAM_ALPHANUMEXT, 'Pass from an earlier visit', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Open a room.
     *
     * @param int $pollid Room.
     * @param string $code PIN.
     * @param string $pass Pass.
     * @return array
     */
    public static function execute(int $pollid, string $code = '', string $pass = ''): array {
        global $USER;
        ['pollid' => $pollid, 'code' => $code, 'pass' => $pass] = self::validate_parameters(
            self::execute_parameters(),
            ['pollid' => $pollid, 'code' => $code, 'pass' => $pass]
        );
        $room = room::from_id($pollid);
        self::validate_context($room->context);
        require_capability('mod/classpoll:vote', $room->context);
        $userid = (int) $USER->id;
        $problem = '';
        if (!admission::is_admitted($room, $pass)) {
            $pass = '';
            $code = join_code::normalise($code);
            $problem = $code === '' ? 'rotating_note' : admission::admit($room, $code);
            if ($problem === '') {
                $pass = admission::issue_pass($room);
            }
        }
        $opened = [
            'admitted' => $problem === '',
            'problem' => $problem === '' ? '' : get_string($problem, 'mod_classpoll'),
            'pass' => $pass,
        ];
        if ($problem !== '') {
            return $opened + [
                'sessionid' => 0, 'round' => 0, 'answer' => '', 'confusion' => false, 'wait' => 0, 'recap' => false,
                'attended' => 0, 'total' => 0, 'percent' => 0,
            ];
        }
        $room->mark_viewed();
        $session = session_manager::find_active($pollid);
        $confusion = new confusion($room);
        return $opened + [
            'sessionid' => (int) ($session->id ?? 0),
            'round' => (int) ($session->round ?? 0),
            'answer' => $session ? ballot::current_answer($session, $userid) : '',
            'confusion' => $confusion->is_enabled(),
            'wait' => $confusion->is_enabled() ? $confusion->wait($userid) : 0,
            'recap' => (new recap($room))->is_available(),
        ] + participation::summary($pollid, $userid);
    }

    /**
     * Return value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'admitted' => new external_value(PARAM_BOOL, 'Whether the room is open. If not, a PIN is needed'),
            'problem' => new external_value(PARAM_TEXT, 'Why a PIN is needed, empty if it is not'),
            'pass' => new external_value(PARAM_ALPHANUMEXT, 'Pass for the other services, empty if none is needed'),
            'sessionid' => new external_value(PARAM_INT, 'Running session, 0 if there is none'),
            'round' => new external_value(PARAM_INT, 'Round of the session'),
            'answer' => new external_value(PARAM_RAW, 'Answer given in this round, plain text'),
            'confusion' => new external_value(PARAM_BOOL, 'Whether students can say that they are lost'),
            'wait' => new external_value(PARAM_INT, 'Seconds until they can say so again'),
            'recap' => new external_value(PARAM_BOOL, 'Whether students can look up questions that have ended'),
            'attended' => new external_value(PARAM_INT, 'Questions the student answered'),
            'total' => new external_value(PARAM_INT, 'Questions that count'),
            'percent' => new external_value(PARAM_INT, 'Share of answered questions'),
        ]);
    }
}
