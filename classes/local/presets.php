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
 * Instant questions a lecturer can ask without preparing anything.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class presets {
    /** @var string[] Names of the presets, in the order of the console. */
    public const NAMES = ['abcd', 'abcde', 'truefalse', 'yesno', 'scale5', 'numeric', 'wordcloud', 'text'];

    /**
     * Instant questions the site allows.
     *
     * @return string[]
     */
    public static function allowed(): array {
        // Presets with typed answers have the same names as the kinds of questions.
        return array_values(array_filter(self::NAMES, features::allows_kind(...)));
    }

    /**
     * Question of a preset.
     *
     * @param string $name One of {@see self::NAMES}.
     * @param string $prompt Question text, may be empty.
     * @return question
     * @throws \invalid_parameter_exception If there is no such preset.
     */
    public static function question(string $name, string $prompt): question {
        return match ($name) {
            'numeric', 'wordcloud', 'text' => new question($name, $prompt),
            default => new question('choice', $prompt, self::choices($name)),
        };
    }

    /**
     * Choices of a preset.
     *
     * @param string $name Name of a preset with choices.
     * @return array[] Choices, each with key and label.
     * @throws \invalid_parameter_exception If there is no such preset.
     */
    private static function choices(string $name): array {
        return match ($name) {
            'abcd' => self::same_labels(['A', 'B', 'C', 'D']),
            'abcde' => self::same_labels(['A', 'B', 'C', 'D', 'E']),
            'scale5' => self::same_labels(['1', '2', '3', '4', '5']),
            'truefalse' => [
                ['key' => 'true', 'label' => get_string('choice:true', 'mod_classpoll')],
                ['key' => 'false', 'label' => get_string('choice:false', 'mod_classpoll')],
            ],
            'yesno' => [
                ['key' => 'yes', 'label' => get_string('yes')],
                ['key' => 'no', 'label' => get_string('no')],
            ],
            default => throw new \invalid_parameter_exception('Unknown preset: ' . $name),
        };
    }

    /**
     * Choices whose label is their key.
     *
     * @param string[] $keys Keys.
     * @return array[] Choices.
     */
    private static function same_labels(array $keys): array {
        return array_map(fn(string $key): array => ['key' => $key, 'label' => $key], $keys);
    }
}
