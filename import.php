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
 * Copies questions of the question bank into the deck of a poll room.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_classpoll\local\bank;
use mod_classpoll\local\deck;
use mod_classpoll\local\room;

require(__DIR__ . '/../../config.php');

$room = room::from_cmid(required_param('id', PARAM_INT));
$categoryid = optional_param('category', 0, PARAM_INT);
$page = max(0, optional_param('page', 0, PARAM_INT));
require_login($room->cm->get_course(), true, $room->cm);
require_capability('mod/classpoll:control', $room->context);

$deckurl = new moodle_url('/mod/classpoll/deck.php', ['id' => $room->cm->id]);
$url = new moodle_url('/mod/classpoll/import.php', ['id' => $room->cm->id]);
$PAGE->set_url($url);
$PAGE->set_title(get_string('import', 'mod_classpoll') . moodle_page::TITLE_SEPARATOR . $room->name());
$PAGE->set_heading(format_string($room->cm->get_course()->fullname));
$PAGE->set_secondary_active_tab('mod_classpoll_deck');

$bank = new bank($room);
$categories = $bank->categories();
if (!isset($categories[$categoryid])) {
    $categoryid = (int) array_key_first($categories);
}
$listurl = new moodle_url($url, ['category' => $categoryid]);

if ($categoryid && data_submitted()) {
    require_sesskey();
    $questions = $bank->copy($categoryid, optional_param_array('questions', [], PARAM_INT));
    if (!$questions) {
        $error = get_string('import:nochoice', 'mod_classpoll');
        redirect(new moodle_url($listurl, ['page' => $page]), $error, null, \core\output\notification::NOTIFY_ERROR);
    }
    (new deck($room))->add($questions);
    $message = get_string('import:done', 'mod_classpoll', count($questions));
    redirect($deckurl, $message, null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('import', 'mod_classpoll'), 2);
if ($categories) {
    echo html_writer::tag('p', get_string('import:desc', 'mod_classpoll'));
    $select = new single_select($url, 'category', $categories, $categoryid, null);
    $select->set_label(get_string('import:category', 'mod_classpoll'));
    echo $OUTPUT->render($select);
    $rows = [];
    foreach ($bank->questions($categoryid, $page) as $id => $row) {
        $rows[] = [
            'id' => $id,
            'name' => format_string($row['name'], true, ['context' => $room->context]),
            'prompt' => $row['question']->prompt ?? '',
            'problem' => $row['problem'],
        ];
    }
    echo $OUTPUT->render_from_template('mod_classpoll/import', [
        'action' => (new moodle_url($listurl, ['page' => $page]))->out(false),
        'sesskey' => sesskey(),
        'deckurl' => $deckurl->out(false),
        'questions' => $rows,
    ]);
    $category = $DB->get_record('question_categories', ['id' => $categoryid], 'id, contextid', MUST_EXIST);
    echo $OUTPUT->paging_bar($bank->count($category), $page, bank::PERPAGE, $listurl);
} else {
    echo $OUTPUT->notification(get_string('import:nothing', 'mod_classpoll'), 'info', false);
    echo $OUTPUT->single_button($deckurl, get_string('back'), 'get');
}
echo $OUTPUT->footer();
