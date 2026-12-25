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

declare(strict_types=1);

namespace mod_classpoll\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\helper;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_classpoll\local\question;

/**
 * Privacy API of the class poll activity.
 *
 * Answers of anonymous sessions carry no user ID, so they cannot be found, exported or deleted for one person.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('classpoll_responses', [
            'userid' => 'privacy:metadata:classpoll_responses:userid',
            'voterkey' => 'privacy:metadata:classpoll_responses:voterkey',
            'answer' => 'privacy:metadata:classpoll_responses:answer',
            'counted' => 'privacy:metadata:classpoll_responses:counted',
            'timemodified' => 'privacy:metadata:classpoll_responses:timemodified',
        ], 'privacy:metadata:classpoll_responses');
        $collection->add_database_table('classpoll_participation', [
            'userid' => 'privacy:metadata:classpoll_participation:userid',
            'attended' => 'privacy:metadata:classpoll_participation:attended',
            'scored' => 'privacy:metadata:classpoll_participation:scored',
            'correct' => 'privacy:metadata:classpoll_participation:correct',
            'timemodified' => 'privacy:metadata:classpoll_participation:timemodified',
        ], 'privacy:metadata:classpoll_participation');
        $collection->add_database_table('classpoll_confusion', [
            'userid' => 'privacy:metadata:classpoll_confusion:userid',
            'voterkey' => 'privacy:metadata:classpoll_confusion:voterkey',
            'timecreated' => 'privacy:metadata:classpoll_confusion:timecreated',
        ], 'privacy:metadata:classpoll_confusion');
        $collection->add_subsystem_link('core_grades', [], 'privacy:metadata:core_grades');
        return $collection;
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        $from = "SELECT ctx.id
                   FROM {context} ctx
                   JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :level
                   JOIN {modules} m ON m.id = cm.module AND m.name = 'classpoll'";
        $params = ['level' => CONTEXT_MODULE, 'userid' => $userid];
        $list->add_from_sql(
            "$from JOIN {classpoll_participation} p ON p.pollid = cm.instance WHERE p.userid = :userid",
            $params
        );
        $list->add_from_sql("$from JOIN {classpoll_confusion} c ON c.pollid = cm.instance WHERE c.userid = :userid", $params);
        $list->add_from_sql(
            "$from JOIN {classpoll_sessions} s ON s.pollid = cm.instance
                   JOIN {classpoll_responses} r ON r.sessionid = s.id
                  WHERE r.userid = :userid",
            $params
        );
        return $list;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist) {
        $pollid = self::poll_of($userlist->get_context());
        if (!$pollid) {
            return;
        }
        $userlist->add_from_sql('userid', 'SELECT userid FROM {classpoll_participation} WHERE pollid = ?', [$pollid]);
        $lost = 'SELECT userid FROM {classpoll_confusion} WHERE pollid = ? AND userid > 0';
        $userlist->add_from_sql('userid', $lost, [$pollid]);
        $userlist->add_from_sql(
            'userid',
            'SELECT r.userid
               FROM {classpoll_responses} r
               JOIN {classpoll_sessions} s ON s.id = r.sessionid
              WHERE s.pollid = ? AND r.userid > 0',
            [$pollid]
        );
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $user = $contextlist->get_user();
        foreach ($contextlist->get_contexts() as $context) {
            $pollid = self::poll_of($context);
            if (!$pollid) {
                continue;
            }
            $data = helper::get_context_data($context, $user);
            $counts = $DB->get_record('classpoll_participation', ['pollid' => $pollid, 'userid' => $user->id]);
            foreach (['attended', 'scored', 'correct'] as $field) {
                $data->$field = (int) ($counts->$field ?? 0);
            }
            $rows = $DB->get_records_sql(
                'SELECT r.id, s.questionid, r.round, r.answer, r.counted, r.timemodified
                   FROM {classpoll_responses} r
                   JOIN {classpoll_sessions} s ON s.id = r.sessionid
                  WHERE s.pollid = ? AND r.userid = ?
               ORDER BY r.id',
                [$pollid, $user->id]
            );
            $questions = array_map(
                question::from_record(...),
                $DB->get_records_list('classpoll_questions', 'id', array_unique(array_column($rows, 'questionid')))
            );
            $data->answers = array_map(fn(\stdClass $row): array => [
                'question' => $questions[$row->questionid]->prompt,
                'round' => (int) $row->round,
                'answer' => $questions[$row->questionid]->type()->describe($row->answer),
                'counted' => transform::yesno($row->counted),
                'time' => transform::datetime($row->timemodified),
            ], array_values($rows));
            $lost = $DB->get_field('classpoll_confusion', 'timecreated', ['pollid' => $pollid, 'userid' => $user->id]);
            if ($lost) {
                $data->lost = transform::datetime($lost);
            }
            writer::with_context($context)->export_data([], $data);
            helper::export_context_files($context, $user);
        }
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        $pollid = self::poll_of($context);
        if ($pollid) {
            $DB->delete_records_subquery(
                'classpoll_responses',
                'sessionid',
                'id',
                'SELECT id FROM {classpoll_sessions} WHERE pollid = ?',
                [$pollid]
            );
            $DB->delete_records('classpoll_participation', ['pollid' => $pollid]);
            $DB->delete_records('classpoll_confusion', ['pollid' => $pollid]);
        }
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        foreach ($contextlist->get_contexts() as $context) {
            self::delete_users($context, [(int) $contextlist->get_user()->id]);
        }
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist) {
        self::delete_users($userlist->get_context(), $userlist->get_userids());
    }

    /**
     * Delete everything stored about some users in a room.
     *
     * @param \context $context Context of the room.
     * @param int[] $userids Users.
     */
    private static function delete_users(\context $context, array $userids): void {
        global $DB;
        $pollid = self::poll_of($context);
        if (!$pollid || !$userids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['pollid'] = $pollid;
        $DB->delete_records_select(
            'classpoll_responses',
            "userid $insql AND sessionid IN (SELECT id FROM {classpoll_sessions} WHERE pollid = :pollid)",
            $params
        );
        $DB->delete_records_select('classpoll_participation', "userid $insql AND pollid = :pollid", $params);
        $DB->delete_records_select('classpoll_confusion', "userid $insql AND pollid = :pollid", $params);
    }

    /**
     * Room of a context.
     *
     * @param \context $context Context.
     * @return int ID of the room, 0 if the context is not a poll room.
     */
    private static function poll_of(\context $context): int {
        if (!$context instanceof \context_module) {
            return 0;
        }
        $cm = get_coursemodule_from_id('classpoll', $context->instanceid);
        return $cm ? (int) $cm->instance : 0;
    }
}
