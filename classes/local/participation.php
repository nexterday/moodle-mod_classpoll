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
     * Credit everybody who answered a session. Call once, while the session is being closed.
     *
     * @param room $room Room.
     * @param \stdClass $session Session, still with its salt.
     */
    public static function record(room $room, \stdClass $session): void {
        global $DB;
        $now = \core\di::get(\core\clock::class)->time();
        $known = $DB->get_records_menu('classpoll_participation', ['pollid' => $room->id()], '', 'userid, id');
        $new = [];
        $update = [];
        foreach (self::voters($room, $session) as $userid) {
            if (isset($known[$userid])) {
                $update[] = $known[$userid];
            } else {
                $new[] = ['pollid' => $room->id(), 'userid' => $userid, 'attended' => 1, 'timemodified' => $now];
            }
        }
        if ($update) {
            [$insql, $params] = $DB->get_in_or_equal($update);
            $DB->execute(
                "UPDATE {classpoll_participation} SET attended = attended + 1, timemodified = ? WHERE id $insql",
                [$now, ...$params]
            );
        }
        $DB->insert_records('classpoll_participation', $new);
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
        $attended = (int) $DB->get_field('classpoll_participation', 'attended', ['pollid' => $pollid, 'userid' => $userid]);
        return [
            'attended' => $attended,
            'total' => $total,
            'percent' => $total ? (int) round(100 * $attended / $total) : 0,
        ];
    }

    /**
     * Users who answered a session.
     *
     * @param room $room Room.
     * @param \stdClass $session Session.
     * @return int[] User IDs in ascending order, which says nothing about the order of the answers.
     */
    private static function voters(room $room, \stdClass $session): array {
        global $DB;
        if (!$session->anonymous) {
            $sql = 'SELECT DISTINCT userid FROM {classpoll_responses} WHERE sessionid = ? ORDER BY userid';
            return array_map('intval', $DB->get_fieldset_sql($sql, [$session->id]));
        }
        $keys = $DB->get_fieldset_sql('SELECT DISTINCT voterkey FROM {classpoll_responses} WHERE sessionid = ?', [$session->id]);
        $keys = array_flip($keys);
        $users = get_enrolled_users($room->context, 'mod/classpoll:vote', 0, 'u.id', 'u.id');
        return array_values(array_filter(
            array_map('intval', array_keys($users)),
            fn(int $userid): bool => isset($keys[voter::key($session, $userid)])
        ));
    }
}
