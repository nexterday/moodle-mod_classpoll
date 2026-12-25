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
 * Restore steps of the class poll activity.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_classpoll\local\join_code;
use mod_classpoll\local\picture;

/**
 * Reads a poll room from classpoll.xml.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_classpoll_activity_structure_step extends restore_activity_structure_step {
    /**
     * Parts of the file.
     *
     * @return restore_path_element[]
     */
    protected function define_structure() {
        $paths = [
            new restore_path_element('classpoll', '/activity/classpoll'),
            new restore_path_element('classpoll_question', '/activity/classpoll/questions/question'),
        ];
        if ($this->get_setting_value('userinfo')) {
            $session = '/activity/classpoll/sessions/session';
            $paths[] = new restore_path_element('classpoll_session', $session);
            $paths[] = new restore_path_element('classpoll_response', $session . '/responses/response');
            $paths[] = new restore_path_element('classpoll_participation', '/activity/classpoll/participations/participation');
        }
        return $this->prepare_activity_structure($paths);
    }

    /**
     * The room. It keeps its PIN if no other room has it, because the PIN may be printed on slides.
     *
     * @param array $data Data.
     */
    protected function process_classpoll($data) {
        global $DB;
        $data = (object) $data;
        $data->course = $this->get_courseid();
        if ($data->joincode === '' || $DB->record_exists('classpoll', ['joincode' => $data->joincode])) {
            $data->joincode = join_code::generate();
        }
        if (!$this->get_setting_value('userinfo')) {
            $data->timehidden = 0;
        }
        $this->apply_activity_instance($DB->insert_record('classpoll', $data));
    }

    /**
     * A question.
     *
     * @param array $data Data.
     */
    protected function process_classpoll_question($data) {
        global $DB;
        $data = (object) $data;
        $data->pollid = $this->get_new_parentid('classpoll');
        $this->set_mapping('classpoll_question', $data->id, $DB->insert_record('classpoll_questions', $data), true);
    }

    /**
     * A session.
     *
     * @param array $data Data.
     */
    protected function process_classpoll_session($data) {
        global $DB;
        $data = (object) $data;
        $data->pollid = $this->get_new_parentid('classpoll');
        $data->questionid = $this->get_mappingid('classpoll_question', $data->questionid);
        $this->set_mapping('classpoll_session', $data->id, $DB->insert_record('classpoll_sessions', $data));
    }

    /**
     * An answer.
     *
     * @param array $data Data.
     */
    protected function process_classpoll_response($data) {
        global $DB;
        $data = (object) $data;
        $data->sessionid = $this->get_new_parentid('classpoll_session');
        // Backups made before 1.0.3 do not say it. They contain only questions that have ended, so all answers count.
        $data->counted = ($data->counted ?? 1) ? 1 : 0;
        if ($data->userid) {
            $data->userid = $this->get_mappingid('user', $data->userid);
            if (!$data->userid) {
                return;
            }
            $data->voterkey = 'u' . $data->userid;
        }
        $DB->insert_record('classpoll_responses', $data);
    }

    /**
     * Participation of a student.
     *
     * @param array $data Data.
     */
    protected function process_classpoll_participation($data) {
        global $DB;
        $data = (object) $data;
        $data->pollid = $this->get_new_parentid('classpoll');
        $data->userid = $this->get_mappingid('user', $data->userid);
        if ($data->userid) {
            $DB->insert_record('classpoll_participation', $data);
        }
    }

    /**
     * Files of the description and pictures of questions.
     */
    protected function after_execute() {
        $this->add_related_files('mod_classpoll', 'intro', null);
        $this->add_related_files('mod_classpoll', picture::FILEAREA, 'classpoll_question');
    }
}
