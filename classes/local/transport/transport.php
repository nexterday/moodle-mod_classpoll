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

namespace mod_classpoll\local\transport;

/**
 * Carries the state of a room from the lecturer to the students.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface transport {
    /**
     * Make a state available to the students of a room.
     *
     * @param int $pollid Room.
     * @param array $state State as built by {@see \mod_classpoll\local\live_state}.
     */
    public function publish(int $pollid, array $state): void;

    /**
     * The state published last.
     *
     * @param int $pollid Room.
     * @return array|null Null if nothing is known.
     */
    public function fetch(int $pollid): ?array;

    /**
     * Drop what is known about a room.
     *
     * @param int $pollid Room.
     */
    public function forget(int $pollid): void;
}
