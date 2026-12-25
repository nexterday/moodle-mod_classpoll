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
 * Backup steps of the class poll activity.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_classpoll\local\picture;
use mod_classpoll\local\session_manager;

/**
 * Writes a poll room to classpoll.xml.
 *
 * A question that is running is left out: its answers may still change, and the key of an anonymous one must not leave the
 * database.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_classpoll_activity_structure_step extends backup_activity_structure_step {
    /**
     * Structure of the file.
     *
     * @return backup_nested_element
     */
    protected function define_structure() {
        $userinfo = $this->get_setting_value('userinfo');

        $poll = new backup_nested_element('classpoll', ['id'], [
            'name', 'intro', 'introformat', 'joincode', 'anonymous', 'confusion', 'discussion', 'rotating',
            'conference', 'recap', 'grade', 'grade_correctness', 'cleanup', 'cleanupdelay', 'completionanswers', 'timehidden',
            'timecreated', 'timemodified',
        ]);
        $questions = new backup_nested_element('questions');
        $question = new backup_nested_element('question', ['id'], [
            'qtype', 'prompt', 'choices', 'correct', 'picturetext', 'sortorder', 'timecreated',
        ]);
        $sessions = new backup_nested_element('sessions');
        $session = new backup_nested_element('session', ['id'], [
            'questionid', 'status', 'round', 'revealed', 'solved', 'anonymous', 'counted', 'scored', 'tallies', 'timestarted',
            'timefrozen', 'timeended', 'timepurged',
        ]);
        $responses = new backup_nested_element('responses');
        $response = new backup_nested_element('response', ['id'], [
            'round', 'voterkey', 'userid', 'answer', 'counted', 'timemodified',
        ]);
        $participations = new backup_nested_element('participations');
        $participation = new backup_nested_element('participation', ['id'], [
            'userid', 'attended', 'scored', 'correct', 'timemodified',
        ]);

        $poll->add_child($questions);
        $questions->add_child($question);
        $poll->add_child($sessions);
        $sessions->add_child($session);
        $session->add_child($responses);
        $responses->add_child($response);
        $poll->add_child($participations);
        $participations->add_child($participation);

        $poll->set_source_table('classpoll', ['id' => backup::VAR_ACTIVITYID]);
        // Questions outside the deck are only needed for their results.
        $question->set_source_sql(
            'SELECT * FROM {classpoll_questions} WHERE pollid = ?' . ($userinfo ? '' : ' AND sortorder > 0') . ' ORDER BY id',
            [backup::VAR_PARENTID]
        );
        if ($userinfo) {
            $session->set_source_sql(
                'SELECT * FROM {classpoll_sessions} WHERE pollid = ? AND status = ? ORDER BY id',
                [backup::VAR_PARENTID, backup_helper::is_sqlparam(session_manager::CLOSED)]
            );
            // The key of a named answer is made of the user ID, which changes when the backup is restored.
            $response->set_source_sql(
                "SELECT id, round, CASE WHEN userid > 0 THEN '' ELSE voterkey END AS voterkey, userid, answer, counted, timemodified
                   FROM {classpoll_responses}
                  WHERE sessionid = ?
               ORDER BY id",
                [backup::VAR_PARENTID]
            );
            $participation->set_source_table('classpoll_participation', ['pollid' => backup::VAR_PARENTID], 'id');
        }

        $response->annotate_ids('user', 'userid');
        $participation->annotate_ids('user', 'userid');
        $poll->annotate_files('mod_classpoll', 'intro', null);
        $question->annotate_files('mod_classpoll', picture::FILEAREA, 'id');

        return $this->prepare_activity_structure($poll);
    }
}
