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
    /** @var int Most single answers on the projector. */
    public const MAXTEXTS = 100;

    /**
     * Results of the running session of a room.
     *
     * @param room $room Room.
     * @return array See {@see self::for_room()}.
     */
    public static function current(room $room): array {
        return self::for_room($room, session_manager::find_active($room->id()));
    }

    /**
     * Results of a session together with what is known about the room.
     *
     * @param room $room Room.
     * @param \stdClass|null $session Session of the room, null if no question was asked.
     * @return array See {@see self::for_session()} and {@see confusion::summary()}.
     */
    public static function for_room(room $room, ?\stdClass $session): array {
        return self::for_session($session) + (new confusion($room))->summary();
    }

    /**
     * Results of a session.
     *
     * @param \stdClass|null $session Record of classpoll_sessions, null if no question was asked.
     * @return array Keys:
     *     - status, sessionid, questionid, qtype, round, revealed, prompt and total, the number of answers in this round,
     *     - discussing and seconds: whether the class is discussing, and how long it still may,
     *     - solvable: whether the question has a correct answer,
     *     - solution: the correct answer, empty until it may be shown,
     *     - bars: each with key, label, count, percent, previous (percentage of the round before, -1 in the first round) and
     *       correct,
     *     - words: each with text, count and size from 1 to 5,
     *     - texts: single answers,
     *     - picture and picturetext: address and description of the picture,
     *     - spots: marked places in the picture, each with x and y in thousandths and count,
     *     - areas: correct areas of the picture, each with x, y, w and h, empty until they may be shown,
     *     - note: a line of statistics.
     */
    public static function for_session(?\stdClass $session): array {
        $nothing = [
            'bars' => [], 'words' => [], 'texts' => [], 'picture' => '', 'picturetext' => '', 'spots' => [], 'areas' => [],
            'note' => '',
        ];
        if (!$session) {
            return [
                'status' => 'waiting', 'sessionid' => 0, 'questionid' => 0, 'qtype' => '', 'round' => 0, 'revealed' => false,
                'solvable' => false, 'solution' => '', 'prompt' => '', 'total' => 0, 'discussing' => false, 'seconds' => 0,
            ] + $nothing;
        }
        $question = question::find((int) $session->questionid);
        $type = $question->type();
        $round = (int) $session->round;
        $counts = tally::for_session($session, $question);
        $now = $counts[$round] ?? [];
        // The end of a question uncovers everything, there is nothing left to spoil.
        $solved = $session->solved || $session->status === session_manager::CLOSED;
        $results = [
            'status' => $session->status,
            'sessionid' => (int) $session->id,
            'questionid' => $question->id,
            'qtype' => $question->qtype,
            'round' => $round,
            'revealed' => (bool) $session->revealed,
            'solvable' => $type->solution() !== '',
            'solution' => $solved ? $type->solution() : '',
            'prompt' => $question->prompt,
            'total' => array_sum($now),
            'discussing' => (bool) $session->timediscussion,
            'seconds' => max(0, $session->timediscussion - \core\di::get(\core\clock::class)->time()),
        ] + picture::describe($question, (int) $session->pollid);
        if ($type->shows_texts()) {
            $results += self::texts($session);
        }
        $before = $round > 1 ? $counts[$round - 1] ?? [] : null;
        return $results + $type->display($now, $before, $solved) + $nothing;
    }

    /**
     * Single answers of the current round.
     *
     * They are sorted by voter key, so their order does not tell who was fast. Offensive ones are left out.
     *
     * @param \stdClass $session Session.
     * @return array Keys: texts, and note, which says how many are left out.
     */
    private static function texts(\stdClass $session): array {
        global $DB;
        $which = ['sessionid' => $session->id, 'round' => $session->round];
        if ($session->status === session_manager::CLOSED) {
            $which['counted'] = 1;
        }
        $all = $DB->get_records_menu(
            'classpoll_responses',
            $which,
            'voterkey',
            'id, answer',
            0,
            self::MAXTEXTS
        );
        $filter = new word_filter();
        $texts = array_filter($all, fn(string $text): bool => !$filter->blocks($text));
        $hidden = count($all) - count($texts);
        return [
            'texts' => array_values($texts),
            'note' => $hidden ? get_string('hiddenanswers', 'mod_classpoll', $hidden) : '',
        ];
    }
}
