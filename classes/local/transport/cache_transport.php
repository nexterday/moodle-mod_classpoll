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
 * Keeps room states in the Moodle cache, where student heartbeats pick them up.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class cache_transport implements transport {
    #[\Override]
    public function publish(int $pollid, array $state): void {
        $this->cache()->set($pollid, $state);
    }

    #[\Override]
    public function fetch(int $pollid): ?array {
        return $this->cache()->get($pollid) ?: null;
    }

    #[\Override]
    public function forget(int $pollid): void {
        $this->cache()->delete($pollid);
    }

    /**
     * The cache.
     *
     * @return \cache
     */
    private function cache(): \cache {
        return \cache::make('mod_classpoll', 'state');
    }
}
