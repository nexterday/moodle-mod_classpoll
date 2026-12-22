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
 * Course page of a poll room: the projector console for lecturers, the answer screen for students.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_classpoll\local\admission;
use mod_classpoll\local\join_code;
use mod_classpoll\local\room;
use mod_classpoll\output\console;
use mod_classpoll\output\responder;

require(__DIR__ . '/../../config.php');

$room = room::from_cmid(required_param('id', PARAM_INT));
require_login($room->cm->get_course(), true, $room->cm);
require_capability('mod/classpoll:view', $room->context);

$PAGE->set_url('/mod/classpoll/view.php', ['id' => $room->cm->id]);
$PAGE->set_title($room->name());
$PAGE->set_heading(format_string($room->cm->get_course()->fullname));
$room->mark_viewed();

echo $OUTPUT->header();
if (has_capability('mod/classpoll:control', $room->context)) {
    echo $OUTPUT->render_from_template('mod_classpoll/console', (new console($room))->export_for_template($OUTPUT));
} else if (has_capability('mod/classpoll:vote', $room->context) && !admission::is_admitted($room)) {
    echo $OUTPUT->render_from_template('mod_classpoll/join', [
        'action' => (new moodle_url('/mod/classpoll/join.php'))->out(false),
        'maxlength' => join_code::MAXTYPED,
        'standalone' => false,
    ]);
} else if (has_capability('mod/classpoll:vote', $room->context)) {
    $responder = new responder($room, (int) $USER->id);
    echo $OUTPUT->render_from_template('mod_classpoll/responder', $responder->export_for_template($OUTPUT));
} else {
    echo $OUTPUT->notification(get_string('cannotvote', 'mod_classpoll'), 'info');
}
echo $OUTPUT->footer();
