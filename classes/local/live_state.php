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

use mod_classpoll\local\transport\cache_transport;
use mod_classpoll\local\transport\transport;

/**
 * What the students of a room see right now.
 *
 * The database is the source of truth. The published copy is rebuilt when it is missing or older than
 * {@see self::MAXAGE}, so a cache purge in the middle of a lecture costs one rebuild and nothing else.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class live_state {
    /** @var int Seconds after which a published state is rebuilt from the database. */
    private const MAXAGE = 30;

    /** @var int Most attempts to publish a state that keeps changing. */
    private const ATTEMPTS = 3;

    /** @var \core\clock Clock. */
    private readonly \core\clock $clock;

    /**
     * Constructor.
     *
     * @param transport $transport Where states are published.
     */
    public function __construct(
        /** @var transport Where states are published. */
        private readonly transport $transport = new cache_transport()
    ) {
        $this->clock = \core\di::get(\core\clock::class);
    }

    /**
     * Current state of a room.
     *
     * @param int $pollid Room.
     * @return array Keys: status (waiting, open or frozen), sessionid, round, anonymous, qtype, prompt, choices,
     *     maxlength, the longest answer that can be typed or 0 if students choose, discussing, and picture and picturetext,
     *     the address and the description of the picture.
     */
    public function get(int $pollid): array {
        $entry = $this->transport->fetch($pollid);
        if ($entry === null || $entry['time'] < $this->clock->time() - self::MAXAGE) {
            return $this->refresh($pollid);
        }
        return $entry['state'];
    }

    /**
     * Rebuild the state from the database and publish it. Call after every change of a session.
     *
     * @param int $pollid Room.
     * @return array The state.
     */
    public function publish(int $pollid): array {
        $state = $this->build($pollid);
        $this->transport->publish($pollid, ['time' => $this->clock->time(), 'state' => $state]);
        return $state;
    }

    /**
     * Rebuild a state that is missing or old. Unlike a change of the session this runs without a lock.
     *
     * The lecturer may change the session between reading and publishing. The old state would then replace the new one for
     * {@see self::MAXAGE} seconds, so the database is read again afterwards.
     *
     * @param int $pollid Room.
     * @return array The state.
     */
    private function refresh(int $pollid): array {
        $state = $this->publish($pollid);
        for ($i = 1; $i < self::ATTEMPTS; $i++) {
            $now = $this->build($pollid);
            if ($now === $state) {
                break;
            }
            $state = $this->publish($pollid);
        }
        return $state;
    }

    /**
     * Drop the published state of a deleted room.
     *
     * @param int $pollid Room.
     */
    public function forget(int $pollid): void {
        $this->transport->forget($pollid);
    }

    /**
     * Read the state from the database.
     *
     * @param int $pollid Room.
     * @return array
     */
    private function build(int $pollid): array {
        $session = session_manager::find_active($pollid);
        if (!$session) {
            return [
                'status' => 'waiting', 'sessionid' => 0, 'round' => 0, 'anonymous' => false, 'qtype' => '', 'prompt' => '',
                'choices' => [], 'maxlength' => 0, 'discussing' => false, 'picture' => '', 'picturetext' => '',
            ];
        }
        $question = question::find((int) $session->questionid);
        return [
            'status' => $session->status,
            'sessionid' => (int) $session->id,
            'round' => (int) $session->round,
            'anonymous' => (bool) $session->anonymous,
            'qtype' => $question->qtype,
            'prompt' => $question->prompt,
            'choices' => $question->choices,
            'maxlength' => $question->type()->max_length(),
            'discussing' => (bool) $session->timediscussion,
        ] + picture::describe($question, $pollid);
    }
}
