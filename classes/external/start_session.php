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
 * Asks an instant question.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class start_session extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'pollid' => new external_value(PARAM_INT, 'Room'),
            'preset' => new external_value(PARAM_ALPHANUM, 'abcd, abcde, truefalse, yesno, scale5, numeric, wordcloud or text'),
            'prompt' => new external_value(PARAM_RAW, 'Question text, plain text', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Start a session. A session that is still running is ended first.
     *
     * @param int $pollid Room.
     * @param string $preset Kind of question.
     * @param string $prompt Question text.
     * @return array See {@see get_results}.
     */
    public static function execute(int $pollid, string $preset, string $prompt = ''): array {
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['pollid' => $pollid, 'preset' => $preset, 'prompt' => $prompt]
        );
        $room = room::from_id($params['pollid']);
        self::validate_context($room->context);
        require_capability('mod/classpoll:control', $room->context);
        return results::for_room($room, (new session_manager($room))->start($params['preset'], $params['prompt']));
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
