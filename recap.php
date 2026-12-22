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
 * Questions, own answers and correct answers for a student after class.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_classpoll\local\recap;
use mod_classpoll\local\room;
use mod_classpoll\output\recap_page;

require(__DIR__ . '/../../config.php');

$room = room::from_cmid(required_param('id', PARAM_INT));
$page = max(0, optional_param('page', 0, PARAM_INT));
require_login($room->cm->get_course(), true, $room->cm);

$roomurl = new moodle_url('/mod/classpoll/view.php', ['id' => $room->cm->id]);
$recap = new recap($room);
if (!has_capability('mod/classpoll:vote', $room->context)) {
    redirect($roomurl);
}
if (!$recap->is_available()) {
    redirect($roomurl, get_string('recap:off', 'mod_classpoll'), null, \core\output\notification::NOTIFY_INFO);
}

$url = new moodle_url('/mod/classpoll/recap.php', ['id' => $room->cm->id]);
$PAGE->set_url($url);
$PAGE->set_title(get_string('recap', 'mod_classpoll') . moodle_page::TITLE_SEPARATOR . $room->name());
$PAGE->set_heading(format_string($room->cm->get_course()->fullname));

echo $OUTPUT->header();
$output = new recap_page($room, (int) $USER->id, $page);
echo $OUTPUT->render_from_template('mod_classpoll/recap', $output->export_for_template($OUTPUT));
echo $OUTPUT->paging_bar($recap->count(), $page, recap::PERPAGE, $url);
echo $OUTPUT->footer();
