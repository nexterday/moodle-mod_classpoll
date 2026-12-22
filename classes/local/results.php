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
 * What the projector shows about a session.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class results {
    /**
     * Results of the running session of a room.
     *
     * @param int $pollid Room.
     * @return array See {@see self::for_session()}.
     */
    public static function current(int $pollid): array {
        return self::for_session(session_manager::find_active($pollid));
    }

    /**
     * Results of a session.
     *
     * @param \stdClass|null $session Record of classpoll_sessions, null if no question was asked.
     * @return array Keys: status, sessionid, round, revealed, prompt, total and bars. Each bar has key, label, count,
     *     percent and previous, the percentage of the round before or -1 in the first round.
     */
    public static function for_session(?\stdClass $session): array {
        global $DB;
        if (!$session) {
            return [
                'status' => 'waiting', 'sessionid' => 0, 'round' => 0, 'revealed' => false, 'prompt' => '', 'total' => 0,
                'bars' => [],
            ];
        }
        $question = $DB->get_record('classpoll_questions', ['id' => $session->questionid], '*', MUST_EXIST);
        $round = (int) $session->round;
        $counts = tally::for_session($session);
        $now = $counts[$round] ?? [];
        $before = $counts[$round - 1] ?? [];
        $bars = [];
        foreach (json_decode($question->choices, true) as $choice) {
            $bars[] = $choice + [
                'count' => $now[$choice['key']] ?? 0,
                'percent' => self::percent($now, $choice['key']),
                'previous' => $round > 1 ? self::percent($before, $choice['key']) : -1,
            ];
        }
        return [
            'status' => $session->status,
            'sessionid' => (int) $session->id,
            'round' => $round,
            'revealed' => (bool) $session->revealed,
            'prompt' => (string) $question->prompt,
            'total' => array_sum($now),
            'bars' => $bars,
        ];
    }

    /**
     * Share of a choice.
     *
     * @param int[] $counts Choice key => number of answers.
     * @param string $key Choice.
     * @return int Percentage, 0 if nobody answered.
     */
    private static function percent(array $counts, string $key): int {
        $total = array_sum($counts);
        return $total ? (int) round(100 * ($counts[$key] ?? 0) / $total) : 0;
    }
}
