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
 * Lists the poll rooms of a course.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT);
$course = get_course($id);
require_course_login($course);

$context = context_course::instance($course->id);
$PAGE->set_url('/mod/classpoll/index.php', ['id' => $id]);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('modulenameplural', 'mod_classpoll'));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

\mod_classpoll\event\course_module_instance_list_viewed::create(['context' => $context])->trigger();

$table = new html_table();
$table->head = [get_string('sectionname', 'format_' . $course->format), get_string('name')];
foreach (get_all_instances_in_course('classpoll', $course) as $room) {
    $link = html_writer::link(
        new moodle_url('/mod/classpoll/view.php', ['id' => $room->coursemodule]),
        format_string($room->name),
        $room->visible ? [] : ['class' => 'dimmed']
    );
    $table->data[] = [get_section_name($course, $room->section), $link];
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('modulenameplural', 'mod_classpoll'));
echo $table->data ? html_writer::table($table) : $OUTPUT->notification(get_string('norooms', 'mod_classpoll'), 'info');
echo $OUTPUT->footer();
