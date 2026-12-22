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

use mod_classpoll\local\join_code;
use mod_classpoll\local\live_state;

/**
 * Features the activity supports.
 *
 * @param string $feature FEATURE_xx constant.
 * @return mixed True if supported, a value for features that need one, null if unknown.
 */
function classpoll_supports($feature) {
    return match ($feature) {
        FEATURE_MOD_INTRO, FEATURE_SHOW_DESCRIPTION, FEATURE_COMPLETION_TRACKS_VIEWS => true,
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
    return $DB->insert_record('classpoll', $data);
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
    return $DB->update_record('classpoll', $data);
}

/**
 * Delete a room with everything in it.
 *
 * @param int $id ID of the room.
 * @return bool True on success, false if there is no such room.
 */
function classpoll_delete_instance(int $id): bool {
    global $DB;
    if (!$DB->record_exists('classpoll', ['id' => $id])) {
        return false;
    }
    $DB->delete_records_subquery(
        'classpoll_responses',
        'sessionid',
        'id',
        'SELECT id FROM {classpoll_sessions} WHERE pollid = ?',
        [$id]
    );
    foreach (['classpoll_sessions', 'classpoll_questions', 'classpoll_participation'] as $table) {
        $DB->delete_records($table, ['pollid' => $id]);
    }
    $DB->delete_records('classpoll', ['id' => $id]);
    (new live_state())->forget($id);
    return true;
}

/**
 * Add the question deck to the navigation of a room.
 *
 * @param settings_navigation $settings Settings navigation.
 * @param navigation_node $node Node of the room.
 */
function classpoll_extend_settings_navigation(settings_navigation $settings, navigation_node $node): void {
    $page = $settings->get_page();
    if (has_capability('mod/classpoll:control', $page->context)) {
        $url = new moodle_url('/mod/classpoll/deck.php', ['id' => $page->cm->id]);
        $text = get_string('deck', 'mod_classpoll');
        $node->add($text, $url, navigation_node::TYPE_SETTING, null, 'mod_classpoll_deck');
    }
}
