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
 * Participation and results of a room.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_classpoll\event\analytics_viewed;
use mod_classpoll\local\room;
use mod_classpoll\local\roster;
use mod_classpoll\output\analytics_page;

require(__DIR__ . '/../../config.php');

$room = room::from_cmid(required_param('id', PARAM_INT));
$tab = optional_param('tab', analytics_page::STUDENTS, PARAM_ALPHA);
$threshold = min(100, max(1, optional_param('threshold', roster::THRESHOLD, PARAM_INT)));
$all = optional_param('all', false, PARAM_BOOL);
$hardest = optional_param('hardest', false, PARAM_BOOL);
$page = max(0, optional_param('page', 0, PARAM_INT));
require_login($room->cm->get_course(), true, $room->cm);
require_capability('mod/classpoll:control', $room->context);

$output = new analytics_page($room, $tab, $threshold, (bool) $all, (bool) $hardest, $page);
$PAGE->set_url($output->url(['page' => $page]));
$PAGE->set_title(get_string('analytics', 'mod_classpoll') . moodle_page::TITLE_SEPARATOR . $room->name());
$PAGE->set_heading(format_string($room->cm->get_course()->fullname));
$PAGE->set_secondary_active_tab('mod_classpoll_analytics');
analytics_viewed::create(['context' => $room->context, 'objectid' => $room->id()])->trigger();

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_classpoll/analytics', $output->export_for_template($OUTPUT));
echo $OUTPUT->footer();
