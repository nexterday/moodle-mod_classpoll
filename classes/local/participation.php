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

namespace mod_classpoll\local;

/**
 * How many questions each student answered.
 *
 * A question counts once, no matter how many rounds it had, and only if somebody answered it.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class participation {
    /**
     * Credit everybody whose answer to a session counts. Call once, while the session is being closed.
     *
     * @param room $room Room.
     * @param \stdClass $session Session, still with its salt.
     * @param bool $scored Whether the session counts towards correctness.
     */
    public static function record(room $room, \stdClass $session, bool $scored): void {
        global $DB;
        $now = \core\di::get(\core\clock::class)->time();
        $known = $DB->get_records_menu('classpoll_participation', ['pollid' => $room->id()], '', 'userid, id');
        $correct = $scored ? array_flip(self::correct_voters($session)) : [];
        $new = [];
        $update = [0 => [], 1 => []];
        foreach (self::voters($room, $session) as $userid) {
            $right = isset($correct[$userid]) ? 1 : 0;
            if (isset($known[$userid])) {
                $update[$right][] = $known[$userid];
            } else {
                $new[] = [
                    'pollid' => $room->id(),
                    'userid' => $userid,
                    'attended' => 1,
                    'scored' => (int) $scored,
                    'correct' => $right,
                    'timemodified' => $now,
                ];
            }
        }
        foreach (array_filter($update) as $right => $ids) {
            [$insql, $params] = $DB->get_in_or_equal($ids);
            $DB->execute(
                "UPDATE {classpoll_participation}
                    SET attended = attended + 1, scored = scored + ?, correct = correct + ?, timemodified = ?
                  WHERE id $insql",
                [(int) $scored, $right, $now, ...$params]
            );
        }
        $DB->insert_records('classpoll_participation', $new);
    }

    /**
     * Whether a session counts towards correctness.
     *
     * Anonymous sessions never do: a grade that moves after a question would tell what the student answered.
     *
     * @param \stdClass $session Session.
     * @param question $question Its question.
     * @return bool
     */
    public static function is_scored(\stdClass $session, question $question): bool {
        return !$session->anonymous && $question->type()->solution() !== '';
    }

    /**
     * Update the completion of everybody who took part.
     *
     * @param room $room Room.
     */
    public static function update_completion(room $room): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/completionlib.php');
        $needed = (int) $room->poll->completionanswers;
        $completion = new \completion_info($room->cm->get_course());
        if (!$needed || (int) $completion->is_enabled($room->cm) !== COMPLETION_TRACKING_AUTOMATIC) {
            return;
        }
        $userids = $DB->get_fieldset_select(
            'classpoll_participation',
            'userid',
            'pollid = ? AND attended >= ?',
            [$room->id(), $needed]
        );
        foreach ($userids as $userid) {
            $completion->update_state($room->cm, COMPLETION_COMPLETE, (int) $userid);
        }
    }

    /**
     * Number of questions a student answered.
     *
     * @param int $pollid Room.
     * @param int $userid Student.
     * @return int
     */
    public static function attended(int $pollid, int $userid): int {
        global $DB;
        return (int) $DB->get_field('classpoll_participation', 'attended', ['pollid' => $pollid, 'userid' => $userid]);
    }

    /**
     * Participation of one student.
     *
     * @param int $pollid Room.
     * @param int $userid Student.
     * @return array Keys: attended, total, percent.
     */
    public static function summary(int $pollid, int $userid): array {
        global $DB;
        $total = $DB->count_records('classpoll_sessions', ['pollid' => $pollid, 'counted' => 1]);
        $attended = self::attended($pollid, $userid);
        return [
            'attended' => $attended,
            'total' => $total,
            'percent' => $total ? (int) round(100 * $attended / $total) : 0,
        ];
    }

    /**
     * Users whose answers to a session count. Visitors are not among them.
     *
     * @param room $room Room.
     * @param \stdClass $session Session.
     * @return int[] User IDs in ascending order, which says nothing about the order of the answers.
     */
    private static function voters(room $room, \stdClass $session): array {
        global $DB;
        if (!$session->anonymous) {
            $sql = 'SELECT DISTINCT userid
                      FROM {classpoll_responses}
                     WHERE sessionid = ? AND counted = 1 AND userid > 0
                  ORDER BY userid';
            return array_map('intval', $DB->get_fieldset_sql($sql, [$session->id]));
        }
        $sql = 'SELECT DISTINCT voterkey FROM {classpoll_responses} WHERE sessionid = ? AND counted = 1';
        $keys = $DB->get_fieldset_sql($sql, [$session->id]);
        $keys = array_flip($keys);
        $users = get_enrolled_users($room->context, 'mod/classpoll:vote', 0, 'u.id', 'u.id');
        return array_values(array_filter(
            array_map('intval', array_keys($users)),
            fn(int $userid): bool => isset($keys[voter::key($session, $userid)])
        ));
    }

    /**
     * Users whose last answer to a session is correct.
     *
     * @param \stdClass $session Session that is not anonymous.
     * @return int[] User IDs.
     */
    private static function correct_voters(\stdClass $session): array {
        global $DB;
        $type = question::find((int) $session->questionid)->type();
        $rows = $DB->get_records_select(
            'classpoll_responses',
            'sessionid = ? AND counted = 1 AND userid > 0',
            [$session->id],
            'round, id',
            'id, userid, answer'
        );
        // Later rounds overwrite earlier ones, so the last answer remains.
        $answers = array_column($rows, 'answer', 'userid');
        return array_keys(array_filter($answers, fn(string $answer): bool => $type->is_correct($answer) === true));
    }
}
