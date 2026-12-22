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
use mod_classpoll\local\qr;
use mod_classpoll\local\room;
use mod_classpoll\local\rotating_code;

/**
 * PIN and QR code for the projector, for rooms where they change.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_entry extends external_api {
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
     * Current PIN and QR code.
     *
     * @param int $pollid Room.
     * @return array
     */
    public static function execute(int $pollid): array {
        ['pollid' => $pollid] = self::validate_parameters(self::execute_parameters(), ['pollid' => $pollid]);
        $room = room::from_id($pollid);
        self::validate_context($room->context);
        require_capability('mod/classpoll:control', $room->context);
        return [
            'pin' => $room->pin(),
            'qr' => qr::svg($room->join_url()->out(false), get_string('qrlabel', 'mod_classpoll')),
            'seconds' => rotating_code::seconds_left(),
        ];
    }

    /**
     * Return value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'pin' => new external_value(PARAM_TEXT, 'PIN as shown on the projector'),
            'qr' => new external_value(PARAM_RAW, 'QR code as SVG'),
            'seconds' => new external_value(PARAM_INT, 'Seconds until both change'),
        ]);
    }
}
