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
 * Adds a question to the deck of a poll room or changes one.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_classpoll\form\question_form;
use mod_classpoll\local\deck;
use mod_classpoll\local\features;
use mod_classpoll\local\question;
use mod_classpoll\local\room;

require(__DIR__ . '/../../config.php');

$room = room::from_cmid(required_param('id', PARAM_INT));
$questionid = optional_param('questionid', 0, PARAM_INT);
require_login($room->cm->get_course(), true, $room->cm);
require_capability('mod/classpoll:control', $room->context);

$deck = new deck($room);
$question = $questionid ? $deck->get($questionid) : null;
$qtype = $question->qtype ?? required_param('qtype', PARAM_ALPHA);
if (!in_array($qtype, question::TYPES, true)) {
    throw new invalid_parameter_exception('Unknown kind of question');
}
if (!$question) {
    features::require_kind($qtype);
}

$deckurl = new moodle_url('/mod/classpoll/deck.php', ['id' => $room->cm->id]);
$url = new moodle_url('/mod/classpoll/edit.php', ['id' => $room->cm->id]);
$url->params($question ? ['questionid' => $question->id] : ['qtype' => $qtype]);
$title = get_string($question ? 'editquestion' : 'addquestion', 'mod_classpoll');
$PAGE->set_url($url);
$PAGE->set_title($title . moodle_page::TITLE_SEPARATOR . $room->name());
$PAGE->set_heading(format_string($room->cm->get_course()->fullname));
$PAGE->set_secondary_active_tab('mod_classpoll_deck');

$form = new question_form($url->out(false), [
    'qtype' => $qtype,
    'question' => $question,
    'context' => $room->context,
]);
if ($form->is_cancelled()) {
    redirect($deckurl);
}
$entered = $form->get_question();
if ($entered) {
    $id = $question ? $deck->replace($question->id, $entered) : $deck->add([$entered])[0];
    if ($qtype === 'picture') {
        redirect(new moodle_url('/mod/classpoll/areas.php', ['id' => $room->cm->id, 'questionid' => $id]));
    }
    redirect($deckurl);
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title . ': ' . get_string('qtype:' . $qtype, 'mod_classpoll'), 2);
$form->display();
echo $OUTPUT->footer();
