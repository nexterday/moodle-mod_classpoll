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
use mod_classpoll\local\results;
use mod_classpoll\local\room;
use mod_classpoll\local\session_manager;

/**
 * Asks a question of the deck.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class ask_question extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'pollid' => new external_value(PARAM_INT, 'Room'),
            'questionid' => new external_value(PARAM_INT, 'Question of the deck'),
        ]);
    }

    /**
     * Start a session. A session that is still running is ended first.
     *
     * @param int $pollid Room.
     * @param int $questionid Question.
     * @return array See {@see get_results}.
     */
    public static function execute(int $pollid, int $questionid): array {
        $params = self::validate_parameters(self::execute_parameters(), ['pollid' => $pollid, 'questionid' => $questionid]);
        $room = room::from_id($params['pollid']);
        self::validate_context($room->context);
        require_capability('mod/classpoll:control', $room->context);
        return results::for_room($room, (new session_manager($room))->ask($params['questionid']));
    }

    /**
     * Return value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return get_results::execute_returns();
    }
}
