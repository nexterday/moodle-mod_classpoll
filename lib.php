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
 * Callbacks of the class poll activity.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_classpoll\local\branding;
use mod_classpoll\local\course_notice;
use mod_classpoll\local\gradebook;
use mod_classpoll\local\join_code;
use mod_classpoll\local\live_state;
use mod_classpoll\local\picture;
use mod_classpoll\local\reset;

/**
 * Features the activity supports.
 *
 * @param string $feature FEATURE_xx constant.
 * @return mixed True if supported, a value for features that need one, null if unknown.
 */
function classpoll_supports($feature) {
    return match ($feature) {
        FEATURE_MOD_INTRO, FEATURE_SHOW_DESCRIPTION, FEATURE_BACKUP_MOODLE2, FEATURE_GRADE_HAS_GRADE,
        FEATURE_COMPLETION_TRACKS_VIEWS, FEATURE_COMPLETION_HAS_RULES => true,
        FEATURE_GROUPS, FEATURE_GROUPINGS => false,
        FEATURE_MOD_PURPOSE => MOD_PURPOSE_COMMUNICATION,
        default => null,
    };
}

/**
 * Add a room.
 *
 * @param stdClass $data Data of the settings form.
 * @param mod_classpoll_mod_form|null $mform The form.
 * @return int ID of the new room.
 */
function classpoll_add_instance(stdClass $data, ?mod_classpoll_mod_form $mform = null): int {
    global $DB;
    $data->joincode = join_code::generate();
    $data->timecreated = $data->timemodified = \core\di::get(\core\clock::class)->time();
    $data->id = $DB->insert_record('classpoll', $data);
    classpoll_grade_item_update($DB->get_record('classpoll', ['id' => $data->id], '*', MUST_EXIST));
    return $data->id;
}

/**
 * Save the settings of a room.
 *
 * @param stdClass $data Data of the settings form.
 * @param mod_classpoll_mod_form|null $mform The form.
 * @return bool True on success.
 */
function classpoll_update_instance(stdClass $data, ?mod_classpoll_mod_form $mform = null): bool {
    global $DB;
    $data->id = $data->instance;
    $data->timemodified = \core\di::get(\core\clock::class)->time();
    unset($data->joincode);
    $DB->update_record('classpoll', $data);
    // The form does not hold every column, and grades need all of them.
    $poll = $DB->get_record('classpoll', ['id' => $data->id], '*', MUST_EXIST);
    if (isset($data->cmidnumber)) {
        $poll->cmidnumber = $data->cmidnumber;
    }
    classpoll_update_grades($poll);
    return true;
}

/**
 * Delete a room with everything in it.
 *
 * @param int $id ID of the room.
 * @return bool True on success, false if there is no such room.
 */
function classpoll_delete_instance(int $id): bool {
    global $DB;
    $poll = $DB->get_record('classpoll', ['id' => $id]);
    if (!$poll) {
        return false;
    }
    $DB->delete_records_subquery(
        'classpoll_responses',
        'sessionid',
        'id',
        'SELECT id FROM {classpoll_sessions} WHERE pollid = ?',
        [$id]
    );
    foreach (['classpoll_sessions', 'classpoll_questions', 'classpoll_participation', 'classpoll_confusion'] as $table) {
        $DB->delete_records($table, ['pollid' => $id]);
    }
    (new gradebook($poll))->delete_items();
    $DB->delete_records('classpoll', ['id' => $id]);
    (new live_state())->forget($id);
    return true;
}

/**
 * Add the pages for lecturers to the navigation of a room.
 *
 * @param settings_navigation $settings Settings navigation.
 * @param navigation_node $node Node of the room.
 */
function classpoll_extend_settings_navigation(settings_navigation $settings, navigation_node $node): void {
    $page = $settings->get_page();
    if (has_capability('mod/classpoll:control', $page->context)) {
        foreach (['deck', 'analytics'] as $name) {
            $url = new moodle_url("/mod/classpoll/$name.php", ['id' => $page->cm->id]);
            $text = get_string($name, 'mod_classpoll');
            $node->add($text, $url, navigation_node::TYPE_SETTING, null, 'mod_classpoll_' . $name);
        }
    }
}

/**
 * Course module information that is kept in the course cache.
 *
 * @param stdClass $coursemodule Record of course_modules.
 * @return cached_cm_info|false False if the room does not exist.
 */
function classpoll_get_coursemodule_info($coursemodule) {
    global $DB;
    $fields = 'id, name, intro, introformat, completionanswers';
    $poll = $DB->get_record('classpoll', ['id' => $coursemodule->instance], $fields);
    if (!$poll) {
        return false;
    }
    $info = new cached_cm_info();
    $info->name = $poll->name;
    if ($coursemodule->showdescription) {
        $info->content = format_module_intro('classpoll', $poll, $coursemodule->id, false);
    }
    if ($coursemodule->completion == COMPLETION_TRACKING_AUTOMATIC) {
        $info->customdata['customcompletionrules']['completionanswers'] = (int) $poll->completionanswers;
    }
    return $info;
}

/**
 * Show on the course page whether a question is running. This changes all the time, so it stays out of the course cache.
 *
 * @param cm_info $cm Course module.
 */
function classpoll_cm_info_view(cm_info $cm): void {
    if ($cm->uservisible) {
        $cm->set_after_link(course_notice::badge($cm));
    }
}

/**
 * Create or update the grade items of a room.
 *
 * @param stdClass $poll Record of the classpoll table.
 * @param mixed $grades The word reset to delete all grades. Grades themselves are sent by {@see classpoll_update_grades()}.
 * @return int GRADE_UPDATE_OK or GRADE_UPDATE_FAILED.
 */
function classpoll_grade_item_update($poll, $grades = null): int {
    return (new gradebook($poll))->update_items($grades === 'reset') ? GRADE_UPDATE_OK : GRADE_UPDATE_FAILED;
}

/**
 * Send grades of a room to the gradebook.
 *
 * @param stdClass $poll Record of the classpoll table.
 * @param int $userid Student, 0 for all.
 * @param bool $nullifnone Not used, students without a grade always get an empty one.
 */
function classpoll_update_grades($poll, $userid = 0, $nullifnone = true): void {
    (new gradebook($poll))->update_grades((int) $userid);
}

/**
 * Delete the grades of all rooms of a course.
 *
 * @param int $courseid Course.
 * @param string $type Not used.
 */
function classpoll_reset_gradebook($courseid, $type = ''): void {
    reset::grades((int) $courseid);
}

/**
 * Options in the form that resets a course.
 *
 * @param MoodleQuickForm $mform Form.
 */
function classpoll_reset_course_form_definition(&$mform): void {
    $mform->addElement('header', 'classpollheader', get_string('modulenameplural', 'mod_classpoll'));
    $mform->addElement('advcheckbox', 'reset_classpoll', get_string('reset:answers', 'mod_classpoll'));
    $mform->addHelpButton('reset_classpoll', 'reset:answers', 'mod_classpoll');
}

/**
 * Defaults of the form that resets a course.
 *
 * @param stdClass $course Course.
 * @return array
 */
function classpoll_reset_course_form_defaults($course): array {
    return ['reset_classpoll' => 1];
}

/**
 * Reset the rooms of a course.
 *
 * @param stdClass $data Data of the reset form.
 * @return array[] What was done, each with component, item and error.
 */
function classpoll_reset_userdata($data): array {
    if (empty($data->reset_classpoll)) {
        return [];
    }
    reset::answers((int) $data->courseid);
    if (empty($data->reset_gradebook_grades)) {
        reset::grades((int) $data->courseid);
    }
    return [[
        'component' => get_string('modulenameplural', 'mod_classpoll'),
        'item' => get_string('reset:answers', 'mod_classpoll'),
        'error' => false,
    ]];
}

/**
 * Send a file: the logo, which is public like the pages that show it, or the picture of a question, whose address is signed.
 *
 * @param stdClass|null $course Course.
 * @param stdClass|null $cm Course module.
 * @param context $context Context.
 * @param string $filearea File area.
 * @param array $args Revision and file name of the logo, or what {@see picture::from_url()} takes.
 * @param bool $forcedownload Whether to download the file.
 * @param array $options Options for sending the file.
 * @return bool False if there is no such file.
 */
function classpoll_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []): bool {
    if ($context->contextlevel == CONTEXT_MODULE && $filearea === picture::FILEAREA) {
        $file = picture::from_url($context, $args);
        if (!$file) {
            return false;
        }
        send_stored_file($file, 6 * HOURSECS, 0, $forcedownload, ['cacheability' => 'public'] + $options);
    }
    $isours = $context->contextlevel == CONTEXT_SYSTEM && $filearea === branding::FILEAREA && count($args) === 2;
    $file = $isours ? branding::logo_file($args[1]) : null;
    if (!$file) {
        return false;
    }
    send_stored_file($file, YEARSECS, 0, $forcedownload, ['cacheability' => 'public'] + $options);
}
