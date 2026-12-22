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
 * Marks the correct areas in the picture of a question.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_classpoll\local\deck;
use mod_classpoll\local\picture;
use mod_classpoll\local\question_type;
use mod_classpoll\local\room;
use mod_classpoll\output\areas_page;

require(__DIR__ . '/../../config.php');

$room = room::from_cmid(required_param('id', PARAM_INT));
$questionid = required_param('questionid', PARAM_INT);
require_login($room->cm->get_course(), true, $room->cm);
require_capability('mod/classpoll:control', $room->context);

$deck = new deck($room);
$question = $deck->get($questionid);
if ($question->qtype !== 'picture') {
    throw new invalid_parameter_exception('This question has no picture');
}

$title = get_string('areas', 'mod_classpoll');
$PAGE->set_url(new moodle_url('/mod/classpoll/areas.php', ['id' => $room->cm->id, 'questionid' => $question->id]));
$PAGE->set_title($title . moodle_page::TITLE_SEPARATOR . $room->name());
$PAGE->set_heading(format_string($room->cm->get_course()->fullname));
$PAGE->set_secondary_active_tab('mod_classpoll_deck');

if (data_submitted()) {
    require_sesskey();
    $columns = [];
    foreach (['x', 'y', 'w', 'h'] as $name) {
        $columns[$name] = array_values(optional_param_array($name, [], PARAM_FLOAT));
    }
    $rows = array_map(
        fn(?float $x, ?float $y, ?float $w, ?float $h): array => ['x' => $x, 'y' => $y, 'w' => $w, 'h' => $h],
        ...array_values($columns)
    );
    $areas = question_type\picture::clean_areas($rows);
    if ($areas != $question->correct) {
        $deck->replace($question->id, $question->with_areas($areas, picture::file($room->context, $question->id)));
    }
    redirect(new moodle_url('/mod/classpoll/deck.php', ['id' => $room->cm->id]));
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_classpoll/areas', (new areas_page($room, $question))->export_for_template($OUTPUT));
echo $OUTPUT->footer();
