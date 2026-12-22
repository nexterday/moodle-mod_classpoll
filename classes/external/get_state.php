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
use mod_classpoll\local\admission;
use mod_classpoll\local\live_state;
use mod_classpoll\local\room;
use mod_classpoll\local\ticket;

/**
 * Heartbeat of the answer screen.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_state extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'pollid' => new external_value(PARAM_INT, 'Room'),
            'ticket' => new external_value(PARAM_ALPHANUMEXT, 'Ticket from the page or the last answer', VALUE_DEFAULT, ''),
            'pass' => new external_value(PARAM_ALPHANUMEXT, 'Pass of the Moodle App, see open_room', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Current state of a room.
     *
     * With a valid ticket this runs no database query of its own as long as the state is published. Without one the full
     * access checks run and a new ticket is returned.
     *
     * @param int $pollid Room.
     * @param string $ticket Ticket.
     * @param string $pass Pass, only from the Moodle App.
     * @return array
     */
    public static function execute(int $pollid, string $ticket = '', string $pass = ''): array {
        global $USER;
        ['pollid' => $pollid, 'ticket' => $ticket, 'pass' => $pass] = self::validate_parameters(
            self::execute_parameters(),
            ['pollid' => $pollid, 'ticket' => $ticket, 'pass' => $pass]
        );
        $renewed = '';
        if (!ticket::is_valid($ticket, $pollid, (int) $USER->id)) {
            $room = room::from_id($pollid);
            self::validate_context($room->context);
            require_capability('mod/classpoll:vote', $room->context);
            admission::require($room, $pass);
            $renewed = ticket::issue($pollid, (int) $USER->id);
        }
        return (new live_state())->get($pollid) + ['ticket' => $renewed];
    }

    /**
     * Return value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'status' => new external_value(PARAM_ALPHA, 'waiting, open or frozen'),
            'sessionid' => new external_value(PARAM_INT, 'Running session, 0 while waiting'),
            'round' => new external_value(PARAM_INT, 'Round of the session'),
            'anonymous' => new external_value(PARAM_BOOL, 'Whether answers are anonymous'),
            'qtype' => new external_value(PARAM_ALPHA, 'choice, numeric, picture, wordcloud, text or empty'),
            'prompt' => new external_value(PARAM_RAW, 'Question text, plain text'),
            'choices' => new external_multiple_structure(new external_single_structure([
                'key' => new external_value(PARAM_ALPHANUMEXT, 'Key to submit'),
                'label' => new external_value(PARAM_RAW, 'Label, plain text'),
            ])),
            'maxlength' => new external_value(PARAM_INT, 'Longest answer that can be typed, 0 if students choose'),
            'picture' => new external_value(PARAM_URL, 'Address of the picture, valid for some hours. Empty without a picture'),
            'picturetext' => new external_value(PARAM_RAW, 'Description of the picture, plain text'),
            'discussing' => new external_value(PARAM_BOOL, 'Whether the class is discussing before the next round'),
            'ticket' => new external_value(PARAM_ALPHANUMEXT, 'New ticket, empty while the old one is valid'),
        ]);
    }
}
