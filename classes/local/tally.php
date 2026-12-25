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
 * Counts answers.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class tally {
    /** @var int Seconds a live count is reused, so several open projector tabs cost one query. */
    private const MAXAGE = 1;

    /**
     * Counts of a session: live while it runs, the stored result afterwards.
     *
     * @param \stdClass $session Record of classpoll_sessions.
     * @param question $question Question of the session.
     * @return array Round => answer => number of students.
     */
    public static function for_session(\stdClass $session, question $question): array {
        if ($session->status === session_manager::CLOSED) {
            return json_decode((string) $session->tallies, true) ?: [];
        }
        $now = \core\di::get(\core\clock::class)->time();
        $cache = \cache::make('mod_classpoll', 'tallies');
        $entry = $cache->get($session->id);
        if (!$entry || $entry['time'] <= $now - self::MAXAGE) {
            $entry = ['time' => $now, 'counts' => self::count((int) $session->id, $question)];
            $cache->set($session->id, $entry);
        }
        return $entry['counts'];
    }

    /**
     * Count the stored answers of a session.
     *
     * This happens here and not in the database, because databases disagree on whether capital letters and accents matter.
     *
     * @param int $sessionid Session.
     * @param question $question Question of the session.
     * @param bool $final Whether to count only the answers that belong to the result, once the session is being closed.
     * @return array Round => answer => number of students. What counts as the same answer depends on the kind of question.
     */
    public static function count(int $sessionid, question $question, bool $final = false): array {
        global $DB;
        $which = ['sessionid' => $sessionid] + ($final ? ['counted' => 1] : []);
        $rows = $DB->get_recordset('classpoll_responses', $which, 'round, answer', 'id, round, answer');
        $counts = [];
        foreach ($rows as $row) {
            $round = (int) $row->round;
            $counts[$round][$row->answer] = ($counts[$round][$row->answer] ?? 0) + 1;
        }
        $rows->close();
        $type = $question->type();
        $language = self::language($sessionid);
        return array_map(fn(array $round): array => $type->merge_counts($round, $language), $counts);
    }

    /**
     * Language of the course. The language of the current user must not matter, or counts would depend on who looks at them.
     *
     * @param int $sessionid Session.
     * @return string
     */
    private static function language(int $sessionid): string {
        global $CFG, $DB;
        $language = $DB->get_field_sql(
            'SELECT c.lang
               FROM {classpoll_sessions} s
               JOIN {classpoll} p ON p.id = s.pollid
               JOIN {course} c ON c.id = p.course
              WHERE s.id = ?',
            [$sessionid]
        );
        return $language ?: $CFG->lang;
    }
}
