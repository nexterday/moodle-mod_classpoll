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
 * Prepared questions of a poll room.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_classpoll\local\deck;
use mod_classpoll\local\room;
use mod_classpoll\output\deck_page;

require(__DIR__ . '/../../config.php');

$room = room::from_cmid(required_param('id', PARAM_INT));
$action = optional_param('action', '', PARAM_ALPHA);
$questionid = optional_param('questionid', 0, PARAM_INT);
require_login($room->cm->get_course(), true, $room->cm);
require_capability('mod/classpoll:control', $room->context);

$url = new moodle_url('/mod/classpoll/deck.php', ['id' => $room->cm->id]);
$PAGE->set_url($url);
$PAGE->set_title(get_string('deck', 'mod_classpoll') . moodle_page::TITLE_SEPARATOR . $room->name());
$PAGE->set_heading(format_string($room->cm->get_course()->fullname));
$PAGE->set_secondary_active_tab('mod_classpoll_deck');

$deck = new deck($room);
if ($action !== '' && data_submitted()) {
    require_sesskey();
    match ($action) {
        'up', 'down' => $deck->move($questionid, $action === 'up'),
        'remove' => $deck->remove($questionid),
        default => throw new invalid_parameter_exception('Unknown action'),
    };
    redirect($url);
}

echo $OUTPUT->header();
if ($action === 'remove') {
    $question = $deck->get($questionid);
    echo $OUTPUT->heading(get_string('deck', 'mod_classpoll'), 2);
    echo $OUTPUT->confirm(
        html_writer::tag('strong', s($question->prompt)) . html_writer::empty_tag('br')
            . get_string('deleteconfirm', 'mod_classpoll'),
        new moodle_url($url, ['action' => 'remove', 'questionid' => $question->id]),
        $url
    );
} else {
    echo $OUTPUT->render_from_template('mod_classpoll/deck', (new deck_page($room))->export_for_template($OUTPUT));
}
echo $OUTPUT->footer();
