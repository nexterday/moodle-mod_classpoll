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
 * Students pick one of several choices.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class choice extends base {
    #[\Override]
    public function clean_answer(string $answer): string {
        if (!in_array($answer, array_column($this->question->choices, 'key'), true)) {
            throw new \invalid_parameter_exception('Unknown choice');
        }
        return $answer;
    }

    #[\Override]
    public function describe(string $answer): string {
        return array_column($this->question->choices, 'label', 'key')[$answer] ?? $answer;
    }

    #[\Override]
    public function is_correct(string $answer): ?bool {
        return $this->question->correct ? in_array($answer, $this->question->correct, true) : null;
    }

    #[\Override]
    public function solution(): string {
        return implode(', ', array_map(fn(string $key): string => $this->describe($key), $this->question->correct));
    }

    #[\Override]
    public function display(array $now, ?array $before, bool $solved): array {
        $bars = [];
        foreach ($this->question->choices as $choice) {
            $key = $choice['key'];
            $bars[] = $choice + [
                'count' => $now[$key] ?? 0,
                'percent' => self::percent($now[$key] ?? 0, array_sum($now)),
                'previous' => $before === null ? -1 : self::percent($before[$key] ?? 0, array_sum($before)),
                'correct' => $solved && $this->is_correct($key),
            ];
        }
        return ['bars' => $bars];
    }
}
