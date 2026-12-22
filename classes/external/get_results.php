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
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_classpoll\local\results;
use mod_classpoll\local\room;

/**
 * Live results for the projector.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_results extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'pollid' => new external_value(PARAM_INT, 'Room'),
        ]);
    }

    /**
     * Results of the running session.
     *
     * @param int $pollid Room.
     * @return array
     */
    public static function execute(int $pollid): array {
        ['pollid' => $pollid] = self::validate_parameters(self::execute_parameters(), ['pollid' => $pollid]);
        $room = room::from_id($pollid);
        self::validate_context($room->context);
        require_capability('mod/classpoll:control', $room->context);
        return results::current($room);
    }

    /**
     * Return value, shared with the services that change a session.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'status' => new external_value(PARAM_ALPHA, 'waiting, open, frozen or closed'),
            'sessionid' => new external_value(PARAM_INT, 'Session, 0 if there is none'),
            'questionid' => new external_value(PARAM_INT, 'Question of the session, 0 if there is none'),
            'qtype' => new external_value(PARAM_ALPHA, 'choice, numeric, picture, wordcloud, text or empty'),
            'round' => new external_value(PARAM_INT, 'Round of the session'),
            'revealed' => new external_value(PARAM_BOOL, 'Whether the projector shows the results'),
            'solvable' => new external_value(PARAM_BOOL, 'Whether the question has a correct answer'),
            'solution' => new external_value(PARAM_RAW, 'Correct answer, plain text, empty until it is shown'),
            'prompt' => new external_value(PARAM_RAW, 'Question text, plain text'),
            'total' => new external_value(PARAM_INT, 'Number of answers in this round'),
            'bars' => new external_multiple_structure(new external_single_structure([
                'key' => new external_value(PARAM_ALPHANUMEXT, 'Key of the choice'),
                'label' => new external_value(PARAM_RAW, 'Label, plain text'),
                'count' => new external_value(PARAM_INT, 'Number of answers'),
                'percent' => new external_value(PARAM_INT, 'Share of the answers'),
                'previous' => new external_value(PARAM_INT, 'Share in the round before, -1 in the first round'),
                'correct' => new external_value(PARAM_BOOL, 'Whether to mark the choice as correct'),
            ]), 'Choices, or groups of numbers'),
            'words' => new external_multiple_structure(new external_single_structure([
                'text' => new external_value(PARAM_RAW, 'Word, plain text'),
                'count' => new external_value(PARAM_INT, 'Number of answers'),
                'size' => new external_value(PARAM_INT, 'Size from 1 to 5'),
            ]), 'Words of a word cloud'),
            'texts' => new external_multiple_structure(new external_value(PARAM_RAW, 'Answer, plain text'), 'Open answers'),
            'picture' => new external_value(PARAM_URL, 'Address of the picture, empty without a picture'),
            'picturetext' => new external_value(PARAM_RAW, 'Description of the picture, plain text'),
            'spots' => new external_multiple_structure(new external_single_structure([
                'x' => new external_value(PARAM_INT, 'Distance from the left in thousandths'),
                'y' => new external_value(PARAM_INT, 'Distance from the top in thousandths'),
                'count' => new external_value(PARAM_INT, 'Number of answers'),
            ]), 'Marked places in the picture'),
            'areas' => new external_multiple_structure(new external_single_structure([
                'x' => new external_value(PARAM_INT, 'Distance from the left in thousandths'),
                'y' => new external_value(PARAM_INT, 'Distance from the top in thousandths'),
                'w' => new external_value(PARAM_INT, 'Width in thousandths'),
                'h' => new external_value(PARAM_INT, 'Height in thousandths'),
            ]), 'Correct areas, empty until they are shown'),
            'note' => new external_value(PARAM_RAW, 'Statistics, plain text'),
            'discussing' => new external_value(PARAM_BOOL, 'Whether the class is discussing before the next round'),
            'seconds' => new external_value(PARAM_INT, 'Seconds left to discuss'),
            'lost' => new external_value(PARAM_INT, 'Students who said in the last minutes that they are lost'),
            'recap' => new external_value(PARAM_BOOL, 'Whether these are enough to call for a recap'),
        ]);
    }
}
