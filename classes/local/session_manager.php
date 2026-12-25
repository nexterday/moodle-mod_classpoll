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

use mod_classpoll\event\session_ended;
use mod_classpoll\event\session_started;
use mod_classpoll\task\update_grades;

/**
 * Runs the questions of a room: ask, pause, reveal, ask again, end.
 *
 * A room has at most one session that is not closed. Every change takes a lock on the room, so two lecturers or a double
 * click cannot start two sessions or count participation twice.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class session_manager {
    /** @var string Students can vote. */
    public const OPEN = 'open';

    /** @var string Voting is paused. */
    public const FROZEN = 'frozen';

    /** @var string The session is over. */
    public const CLOSED = 'closed';

    /** @var string[] What {@see self::act()} can do. */
    public const ACTIONS = ['freeze', 'resume', 'reveal', 'solve', 'hide', 'discuss', 'reopen', 'repoll', 'finish'];

    /** @var int[] Times for a discussion to choose from, in seconds. */
    public const DISCUSSIONS = [30, MINSECS, 2 * MINSECS, 3 * MINSECS, 5 * MINSECS];

    /** @var int Time for a discussion in new rooms, in seconds. */
    public const DEFAULTDISCUSSION = 2 * MINSECS;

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
     * The session that is running in a room.
     *
     * @param int $pollid Room.
     * @return \stdClass|null Record of classpoll_sessions, null if none is running.
     */
    public static function find_active(int $pollid): ?\stdClass {
        global $DB;
        $sessions = $DB->get_records_select(
            'classpoll_sessions',
            'pollid = ? AND status <> ?',
            [$pollid, self::CLOSED],
            'id DESC',
            '*',
            0,
            1
        );
        return $sessions ? reset($sessions) : null;
    }

    /**
     * Ask an instant question. A question that is still running is ended first.
     *
     * @param string $preset One of {@see presets::NAMES}.
     * @param string $prompt Question text, may be empty when the question is on a slide.
     * @return \stdClass The new session.
     */
    public function start(string $preset, string $prompt = ''): \stdClass {
        $question = presets::question($preset, $prompt);
        features::require_kind($question->qtype);
        return $this->locked(
            fn(): \stdClass => $this->open($question->insert($this->room->id())),
            fn() => $this->stop_voting()
        );
    }

    /**
     * Ask a question of the deck. A question that is still running is ended first.
     *
     * @param int $questionid Question.
     * @return \stdClass The new session.
     * @throws \moodle_exception If the deck does not contain the question or the site does not allow its kind.
     */
    public function ask(int $questionid): \stdClass {
        return $this->locked(
            fn(): \stdClass => $this->open($questionid),
            function () use ($questionid): void {
                features::require_kind((new deck($this->room))->get($questionid)->qtype);
                $this->stop_voting();
            }
        );
    }

    /**
     * Change the running session.
     *
     * @param int $sessionid Session the lecturer sees. A session that is no longer running is refused.
     * @param string $action One of {@see self::ACTIONS}.
     * @return \stdClass The changed session.
     * @throws \moodle_exception If the session is over.
     */
    public function act(int $sessionid, string $action): \stdClass {
        if (!in_array($action, self::ACTIONS, true)) {
            throw new \invalid_parameter_exception('Unknown action: ' . $action);
        }
        return $this->locked(function () use ($sessionid, $action): \stdClass {
            global $DB;
            $session = self::find_active($this->room->id());
            if (!$session || (int) $session->id !== $sessionid) {
                throw new \moodle_exception('error:sessionover', 'mod_classpoll');
            }
            if ($action === 'finish') {
                $this->close($session);
                return $session;
            }
            // Every open projector tab asks for the next round when the time is up. Only the first one gets it.
            if ($action === 'reopen' && !$session->timediscussion) {
                return $session;
            }
            foreach ($this->changes($session, $action) as $field => $value) {
                $session->$field = $value;
            }
            $DB->update_record('classpoll_sessions', $session);
            return $session;
        }, function () use ($sessionid, $action): void {
            if ($action === 'finish') {
                $this->stop_voting(fn(\stdClass $session): bool => (int) $session->id === $sessionid);
            }
        });
    }

    /**
     * End the running session if it was forgotten.
     *
     * @param int $before Time. Sessions that started later are left alone.
     */
    public function end_abandoned(int $before): void {
        $old = fn(?\stdClass $session): bool => $session && $session->timestarted <= $before;
        if (!$old(self::find_active($this->room->id()))) {
            return;
        }
        $this->room->exclusive(
            function () use ($old): void {
                $session = self::find_active($this->room->id());
                if ($old($session)) {
                    $this->close($session);
                }
            },
            fn() => (new live_state())->publish($this->room->id()),
            fn() => $this->stop_voting($old)
        );
    }

    /**
     * Refuse further answers to the running session, because it is about to be counted.
     *
     * This has to be saved before the counting starts and not together with its result. Otherwise an answer that arrives in
     * between is confirmed to the student but never counted. See also {@see ballot::submit()}.
     *
     * @param callable|null $which Takes the running session and tells whether it is meant, null for any session.
     */
    private function stop_voting(?callable $which = null): void {
        global $DB;
        $session = self::find_active($this->room->id());
        if ($session && (!$which || $which($session))) {
            // Without the time of the pause there is no grace period.
            $DB->update_record('classpoll_sessions', ['id' => $session->id, 'status' => self::FROZEN, 'timefrozen' => 0]);
        }
    }

    /**
     * Start a session.
     *
     * @param int $questionid Question.
     * @return \stdClass The new session.
     */
    private function open(int $questionid): \stdClass {
        global $DB;
        $running = self::find_active($this->room->id());
        if ($running) {
            $this->close($running);
        }
        $anonymous = (int) $this->room->poll->anonymous;
        $id = $DB->insert_record('classpoll_sessions', (object) [
            'pollid' => $this->room->id(),
            'questionid' => $questionid,
            'status' => self::OPEN,
            'anonymous' => $anonymous,
            'salt' => $anonymous ? bin2hex(random_bytes(32)) : null,
            'timestarted' => $this->clock->time(),
        ]);
        session_started::from_session($this->room, $id)->trigger();
        return $DB->get_record('classpoll_sessions', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Fields an action sets.
     *
     * @param \stdClass $session Session.
     * @param string $action Action other than finish.
     * @return array Field => value.
     * @throws \invalid_parameter_exception If the room has no time for discussions.
     */
    private function changes(\stdClass $session, string $action): array {
        $now = $this->clock->time();
        $seconds = (int) $this->room->poll->discussion;
        if ($action === 'discuss' && !$seconds) {
            throw new \invalid_parameter_exception('This room has no time for discussions');
        }
        return match ($action) {
            'freeze' => ['status' => self::FROZEN, 'timefrozen' => $now, 'timediscussion' => 0],
            'resume' => ['status' => self::OPEN, 'timefrozen' => 0, 'timediscussion' => 0],
            // A pause that began earlier keeps its time, or late answers would be accepted once more.
            'discuss' => [
                'status' => self::FROZEN,
                'timefrozen' => $session->status === self::FROZEN ? $session->timefrozen : $now,
                'timediscussion' => $now + $seconds,
            ],
            'reveal' => ['revealed' => 1],
            'solve' => ['revealed' => 1, 'solved' => 1],
            'hide' => ['revealed' => 0, 'solved' => 0],
            'reopen', 'repoll' => [
                'status' => self::OPEN,
                'timefrozen' => 0,
                'timediscussion' => 0,
                'revealed' => 0,
                'solved' => 0,
                'round' => $session->round + 1,
            ],
        };
    }

    /**
     * Mark the answers that count. From now on they cannot change, and answers without the mark are not part of the result.
     *
     * An answer that was on its way when voting stopped may be written at any moment while the session is being closed. The mark
     * decides for the result, the participation and the message to the student alike. See also {@see ballot::submit()}.
     *
     * The rows are found first and then changed by their ID. Changing them by session would lock the index as well, and the
     * database could then end this transaction because of a late answer that is being deleted.
     *
     * @param int $sessionid Session that takes no more answers.
     */
    private function fix_answers(int $sessionid): void {
        global $DB;
        $ids = $DB->get_fieldset('classpoll_responses', 'id', ['sessionid' => $sessionid]);
        sort($ids, SORT_NUMERIC);
        foreach (array_chunk($ids, 500) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk);
            $DB->set_field_select('classpoll_responses', 'counted', 1, "id $insql", $params);
        }
    }

    /**
     * End a session: keep the final counts, credit participation and forget who is behind anonymous answers.
     *
     * @param \stdClass $session Session, updated in place.
     */
    private function close(\stdClass $session): void {
        global $DB;
        $question = question::find((int) $session->questionid);
        $this->fix_answers((int) $session->id);
        $tallies = tally::count((int) $session->id, $question, true);
        $scored = $tallies && participation::is_scored($session, $question);
        participation::record($this->room, $session, $scored);
        $session->status = self::CLOSED;
        $session->timeended = $this->clock->time();
        $session->tallies = json_encode($tallies, JSON_FORCE_OBJECT);
        $session->counted = $tallies ? 1 : 0;
        $session->scored = $scored ? 1 : 0;
        $session->salt = null;
        $session->timediscussion = 0;
        $DB->update_record('classpoll_sessions', $session);
        session_ended::from_session($this->room, (int) $session->id)->trigger();
        if ($tallies) {
            update_grades::queue($this->room->id(), (int) $session->id);
        }
    }

    /**
     * Run a change alone, then tell the students.
     *
     * @param callable $change Makes the change and returns the session.
     * @param callable $prepare Checks the request and stops the voting if the change ends a session.
     * @return \stdClass The session.
     */
    private function locked(callable $change, callable $prepare): \stdClass {
        return $this->room->exclusive($change, fn() => (new live_state())->publish($this->room->id()), $prepare);
    }
}
