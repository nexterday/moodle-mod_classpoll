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
use mod_classpoll\local\room;

/**
 * Saves the answer of the current user.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class submit_vote extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'pollid' => new external_value(PARAM_INT, 'Room'),
            'sessionid' => new external_value(PARAM_INT, 'Session on the screen of the student'),
            'round' => new external_value(PARAM_INT, 'Round on the screen of the student'),
            'answer' => new external_value(PARAM_RAW, 'Key of the choice or typed text, checked against the question'),
            'pass' => new external_value(PARAM_ALPHANUMEXT, 'Pass of the Moodle App, see open_room', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Save or change an answer.
     *
     * @param int $pollid Room.
     * @param int $sessionid Session.
     * @param int $round Round.
     * @param string $answer Key of the choice or typed text.
     * @param string $pass Pass, only from the Moodle App.
     * @return array
     */
    public static function execute(int $pollid, int $sessionid, int $round, string $answer, string $pass = ''): array {
        global $USER;
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['pollid' => $pollid, 'sessionid' => $sessionid, 'round' => $round, 'answer' => $answer, 'pass' => $pass]
        );
        $room = room::from_id($params['pollid']);
        self::validate_context($room->context);
        require_capability('mod/classpoll:vote', $room->context);
        admission::require($room, $params['pass']);
        $ballot = new ballot($room);
        return ['answer' => $ballot->submit($params['sessionid'], $params['round'], $params['answer'], (int) $USER->id)];
    }

    /**
     * Return value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'answer' => new external_value(PARAM_RAW, 'The saved answer, plain text'),
        ]);
    }
}
