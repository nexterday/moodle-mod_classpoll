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
 * Prepares the rooms of a course for the next group of students.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class reset {
    /**
     * Delete answers, participation and everything that was asked. Settings, PINs and question decks stay.
     *
     * @param int $courseid Course.
     */
    public static function answers(int $courseid): void {
        global $DB;
        foreach ($DB->get_fieldset_select('classpoll', 'id', 'course = ?', [$courseid]) as $pollid) {
            $room = room::from_id((int) $pollid);
            $room->exclusive(
                fn() => self::empty_room($room),
                fn() => (new live_state())->publish($room->id())
            );
        }
    }

    /**
     * Delete the grades of all rooms.
     *
     * @param int $courseid Course.
     */
    public static function grades(int $courseid): void {
        global $DB;
        foreach ($DB->get_records('classpoll', ['course' => $courseid]) as $poll) {
            (new gradebook($poll))->update_items(true);
        }
    }

    /**
     * Delete what belongs to past lectures of a room.
     *
     * @param room $room Room.
     */
    private static function empty_room(room $room): void {
        global $DB;
        $pollid = $room->id();
        $sessions = 'SELECT id FROM {classpoll_sessions} WHERE pollid = ?';
        $DB->delete_records_subquery('classpoll_responses', 'sessionid', 'id', $sessions, [$pollid]);
        $DB->delete_records('classpoll_sessions', ['pollid' => $pollid]);
        $DB->delete_records('classpoll_participation', ['pollid' => $pollid]);
        $DB->delete_records('classpoll_confusion', ['pollid' => $pollid]);
        // Instant questions and old versions of edited ones were only kept for their results.
        $old = ['pollid' => $pollid, 'sortorder' => 0];
        foreach ($DB->get_fieldset('classpoll_questions', 'id', $old + ['qtype' => 'picture']) as $questionid) {
            picture::delete($room->context, (int) $questionid);
        }
        $DB->delete_records('classpoll_questions', $old);
        $DB->set_field('classpoll', 'timehidden', 0, ['id' => $pollid]);
    }
}
