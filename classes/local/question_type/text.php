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

namespace mod_classpoll\local\question_type;

/**
 * Students write a sentence or two. The projector lists the answers without names.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class text extends base {
    #[\Override]
    public function max_length(): int {
        return 200;
    }

    #[\Override]
    public function clean_answer(string $answer): string {
        return self::clean_line($answer, $this->max_length());
    }

    /**
     * Keep only the number of answers.
     *
     * The final counts outlive the answers. Sentences may say who wrote them, so they must not be part of the counts.
     *
     * @param int[] $counts Stored answer => number of students.
     * @param string $language Not used.
     * @return int[] One entry with an empty key, or none.
     */
    #[\Override]
    public function merge_counts(array $counts, string $language = ''): array {
        return $counts ? ['' => array_sum($counts)] : [];
    }

    #[\Override]
    public function shows_texts(): bool {
        return true;
    }

    #[\Override]
    public function display(array $now, ?array $before, bool $solved): array {
        return [];
    }
}
