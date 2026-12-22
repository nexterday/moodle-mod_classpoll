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
 * Download participation or results of a room as a table.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_classpoll\event\results_exported;
use mod_classpoll\local\export;
use mod_classpoll\local\room;

require(__DIR__ . '/../../config.php');

$room = room::from_cmid(required_param('id', PARAM_INT));
$table = required_param('table', PARAM_ALPHA);
$format = required_param('format', PARAM_ALPHANUMEXT);
require_login($room->cm->get_course(), true, $room->cm);
require_capability('mod/classpoll:control', $room->context);

$export = new export($room, $table);
if (!isset(export::formats()[$format])) {
    throw new invalid_parameter_exception('Unknown format');
}
results_exported::create([
    'context' => $room->context,
    'objectid' => $room->id(),
    'other' => ['content' => $table, 'format' => $format],
])->trigger();
$export->download($format);
