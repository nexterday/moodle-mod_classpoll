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
 * Figures about all questions of a room that have ended.
 *
 * They come from the final counts, so they stay the same after the clean-up has deleted the answers.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class analytics {
    /** @var question_result[]|null Results, newest first. */
    private ?array $results = null;

    /**
     * Constructor.
     *
     * @param room $room Room.
     */
    public function __construct(
        /** @var room Room. */
        private readonly room $room
    ) {
    }

    /**
     * Questions that have ended and were answered by somebody.
     *
     * @return question_result[] Newest first.
     */
    public function questions(): array {
        global $DB;
        if ($this->results === null) {
            $sessions = $DB->get_records(
                'classpoll_sessions',
                ['pollid' => $this->room->id(), 'status' => session_manager::CLOSED, 'counted' => 1],
                'timestarted DESC, id DESC'
            );
            $questions = $DB->get_records('classpoll_questions', ['pollid' => $this->room->id()]);
            $this->results = array_values(array_map(
                fn(\stdClass $session): question_result =>
                    new question_result($session, question::from_record($questions[$session->questionid])),
                $sessions
            ));
        }
        return $this->results;
    }

    /**
     * The same questions, those with the fewest correct answers first and those without a correct answer last.
     *
     * @return question_result[]
     */
    public function hardest(): array {
        $results = $this->questions();
        $order = fn(question_result $result): int => $result->percent() ?? 101;
        usort($results, fn(question_result $a, question_result $b): int => $order($a) <=> $order($b));
        return $results;
    }

    /**
     * Average gain between the first and the last round.
     *
     * @return array Keys: points, the average in percentage points, and questions, the number of questions it is based on.
     */
    public function gain(): array {
        $gains = array_map(fn(question_result $result): ?int => $result->gain(), $this->questions());
        $gains = array_filter($gains, fn(?int $gain): bool => $gain !== null);
        return [
            'points' => $gains ? (int) round(array_sum($gains) / count($gains)) : 0,
            'questions' => count($gains),
        ];
    }
}
