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
 * Takes the answers of students.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class ballot {
    /** @var int Seconds an answer may arrive after voting was paused, for slow lecture hall networks. */
    public const GRACE = 2;

    /** @var \core\clock Clock. */
    private readonly \core\clock $clock;

    /**
     * Constructor.
     *
     * @param room $room Room.
     */
    public function __construct(
        /** @var room Room. */
        private readonly room $room
    ) {
        $this->clock = \core\di::get(\core\clock::class);
    }

    /**
     * Save or change an answer.
     *
     * @param int $sessionid Session the student sees.
     * @param int $round Round the student sees.
     * @param string $answer Key of a choice, or what the student typed.
     * @param int $userid Student, 0 for visitors.
     * @param visitor|null $visitor Visitor.
     * @return string The answer as it was saved.
     * @throws \moodle_exception If voting is over or paused.
     */
    public function submit(int $sessionid, int $round, string $answer, int $userid, ?visitor $visitor = null): string {
        global $DB;
        $session = $DB->get_record('classpoll_sessions', ['id' => $sessionid, 'pollid' => $this->room->id()], '*', MUST_EXIST);
        if (!$this->accepts($session, $round)) {
            throw new \moodle_exception('error:votingclosed', 'mod_classpoll');
        }
        $answer = question::find((int) $session->questionid)->type()->clean_answer($answer);
        $this->save($session, $answer, $userid, voter::key($session, $userid, $visitor));
        return $answer;
    }

    /**
     * The answer a student gave in the current round of a running session.
     *
     * @param \stdClass $session Record of classpoll_sessions.
     * @param int $userid Student, 0 for visitors.
     * @param visitor|null $visitor Visitor.
     * @return string Stored answer, empty if there is none.
     */
    public static function current_answer(\stdClass $session, int $userid, ?visitor $visitor = null): string {
        global $DB;
        return (string) $DB->get_field('classpoll_responses', 'answer', [
            'sessionid' => $session->id,
            'round' => $session->round,
            'voterkey' => voter::key($session, $userid, $visitor),
        ]);
    }

    /**
     * Whether a session takes answers for a round.
     *
     * @param \stdClass $session Session.
     * @param int $round Round.
     * @return bool
     */
    private function accepts(\stdClass $session, int $round): bool {
        if ((int) $session->round !== $round) {
            return false;
        }
        return match ($session->status) {
            session_manager::OPEN => true,
            session_manager::FROZEN => $this->clock->time() - $session->timefrozen <= self::GRACE,
            default => false,
        };
    }

    /**
     * Write an answer.
     *
     * @param \stdClass $session Session.
     * @param string $answer Answer that has been checked.
     * @param int $userid Student, 0 for visitors.
     * @param string $voterkey Key of the voter.
     * @throws \moodle_exception If voting ended while the answer was being saved.
     */
    private function save(\stdClass $session, string $answer, int $userid, string $voterkey): void {
        global $DB;
        $key = ['sessionid' => $session->id, 'round' => $session->round, 'voterkey' => $voterkey];
        $values = ['answer' => $answer, 'timemodified' => $session->anonymous ? 0 : $this->clock->time()];
        $old = $DB->get_record('classpoll_responses', $key, 'id, answer, timemodified');
        $id = (int) ($old->id ?? 0);
        if (!$old) {
            try {
                $id = $DB->insert_record('classpoll_responses', $key + $values + ['userid' => $session->anonymous ? 0 : $userid]);
            } catch (\dml_write_exception $e) {
                // A second tap may have been saved in the meantime. The unique index keeps one answer per person.
                $old = $DB->get_record('classpoll_responses', $key, 'id, answer, timemodified');
                if (!$old) {
                    throw $e;
                }
                $id = (int) $old->id;
            }
        }
        if ($old) {
            $this->change($id, $values);
        }
        if ($this->is_in_time($id, (int) $session->round)) {
            return;
        }
        // Too late. The answer is taken back, unless the end of the question has already counted it.
        if ($old) {
            $this->change($id, ['answer' => $old->answer, 'timemodified' => $old->timemodified]);
        } else {
            $DB->delete_records('classpoll_responses', ['id' => $id, 'counted' => 0]);
        }
        $final = $DB->get_record('classpoll_responses', ['id' => $id], 'answer, counted');
        if (!$final || !$final->counted || $final->answer !== $answer) {
            throw new \moodle_exception('error:votingclosed', 'mod_classpoll');
        }
    }

    /**
     * Change an answer, unless it has already been counted. See {@see session_manager::fix_answers()}.
     *
     * The check and the change have to be one statement. Otherwise the answer could be counted in between.
     *
     * @param int $id Record of classpoll_responses.
     * @param array $values Keys: answer and timemodified.
     */
    private function change(int $id, array $values): void {
        global $DB;
        $DB->execute(
            'UPDATE {classpoll_responses} SET answer = ?, timemodified = ? WHERE id = ? AND counted = 0',
            [$values['answer'], $values['timemodified'], $id]
        );
    }

    /**
     * Whether voting was still possible after an answer had been saved. Only then it is certain to be counted.
     *
     * @param int $id Record of classpoll_responses. Joining the table that was just written keeps the query away from read
     *     replicas, which may be behind.
     * @param int $round Round.
     * @return bool
     */
    private function is_in_time(int $id, int $round): bool {
        global $DB;
        $session = $DB->get_record_sql(
            'SELECT s.id, s.status, s.round, s.timefrozen
               FROM {classpoll_responses} r
               JOIN {classpoll_sessions} s ON s.id = r.sessionid
              WHERE r.id = ?',
            [$id]
        );
        return $session && $this->accepts($session, $round);
    }
}
