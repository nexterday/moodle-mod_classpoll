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
use mod_classpoll\local\confusion;
use mod_classpoll\local\room;
use mod_classpoll\local\visitor;

/**
 * Somebody who is not enrolled is lost. Runs without login, the ticket is the only proof.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class visitor_confusion extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'pollid' => new external_value(PARAM_INT, 'Room'),
            'ticket' => new external_value(PARAM_ALPHANUMEXT, 'Ticket'),
        ]);
    }

    /**
     * Send the signal.
     *
     * @param int $pollid Room.
     * @param string $ticket Ticket.
     * @return array
     */
    public static function execute(int $pollid, string $ticket): array {
        ['pollid' => $pollid, 'ticket' => $ticket] = self::validate_parameters(
            self::execute_parameters(),
            ['pollid' => $pollid, 'ticket' => $ticket]
        );
        $visitor = visitor::from_ticket($ticket, $pollid);
        $room = room::from_id($pollid);
        visitor::require_welcome($room);
        return ['wait' => (new confusion($room))->signal(0, $visitor)];
    }

    /**
     * Return value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return signal_confusion::execute_returns();
    }
}
