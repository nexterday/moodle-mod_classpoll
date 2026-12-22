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

use core\plugininfo\dataformat;

/**
 * Tables of a room as files for other programs.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class export {
    /** @var string One row per student. */
    public const STUDENTS = 'students';

    /** @var string One row per question and round. */
    public const QUESTIONS = 'questions';

    /** @var string[] What can be exported. */
    public const TABLES = [self::STUDENTS, self::QUESTIONS];

    /**
     * Constructor.
     *
     * @param room $room Room.
     * @param string $table One of {@see self::TABLES}.
     */
    public function __construct(
        /** @var room Room. */
        private readonly room $room,
        /** @var string One of {@see self::TABLES}. */
        private readonly string $table
    ) {
        if (!in_array($table, self::TABLES, true)) {
            throw new \invalid_parameter_exception('Unknown table: ' . $table);
        }
    }

    /**
     * Formats the site offers.
     *
     * @return string[] Name of the plugin => name for people.
     */
    public static function formats(): array {
        return array_map(
            fn(string $format): string => get_string('dataformat', 'dataformat_' . $format),
            dataformat::get_enabled_plugins()
        );
    }

    /**
     * Send the file to the browser.
     *
     * @param string $format One of {@see self::formats()}.
     */
    public function download(string $format): void {
        $columns = $this->columns();
        if ($format === 'json') {
            // Programs read these names. Moodle would drop all letters that are not Latin, and translations would change them.
            $columns = array_combine(array_keys($columns), array_keys($columns));
        }
        \core\dataformat::download_data(
            self::filename($this->room, $this->table),
            $format,
            $columns,
            $this->rows(),
            fn(array $row, bool $html): array => self::clean($row, $html, $format)
        );
    }

    /**
     * Name of a file about a room, without extension.
     *
     * @param room $room Room.
     * @param string $what What is in the file.
     * @return string
     */
    public static function filename(room $room, string $what): string {
        $course = format_string($room->cm->get_course()->shortname, true, ['escape' => false]);
        $date = userdate(\core\di::get(\core\clock::class)->time(), '%Y-%m-%d', 99, false);
        return clean_filename(implode('_', [$course, $room->plain_name(), $what, $date]));
    }

    /**
     * Columns of the table.
     *
     * @return string[] Name for programs => name for people.
     */
    public function columns(): array {
        $names = $this->table === self::STUDENTS
            ? ['answered', 'questions', 'participationpercent', 'scored', 'correct', 'correctpercent']
            : ['asked', 'question', 'kind', 'anonymous', 'round', 'answers', 'correct', 'correctpercent', 'solution', 'results'];
        $columns = [];
        if ($this->table === self::STUDENTS) {
            $columns['name'] = get_string('fullname');
            foreach ((new roster($this->room))->identity() as $field => $name) {
                $columns[$field] = $name;
            }
        }
        foreach ($names as $name) {
            $columns[$name] = get_string('column:' . $name, 'mod_classpoll');
        }
        return $columns;
    }

    /**
     * Rows of the table, with plain text and numbers.
     *
     * @return iterable Arrays with one value per column.
     */
    public function rows(): iterable {
        return $this->table === self::STUDENTS ? $this->students() : $this->questions();
    }

    /**
     * Make the values of a row safe for a format.
     *
     * Spreadsheet programs run text that starts like a formula, and students type words. Moodle takes care of this only in newer
     * releases. Text that already starts with an apostrophe is left alone there.
     *
     * @param array $row Values.
     * @param bool $html Whether the format takes HTML.
     * @param string $format Format.
     * @return array
     */
    public static function clean(array $row, bool $html, string $format): array {
        return array_map(function (mixed $value) use ($html, $format): mixed {
            if (!is_string($value) || (!$html && $format === 'json')) {
                return $value;
            }
            if ($html) {
                return s($value);
            }
            return preg_match('/^\s*[=+\-@]/u', $value) ? "'" . $value : $value;
        }, $row);
    }

    /**
     * One row per student.
     *
     * @return \Generator
     */
    private function students(): \Generator {
        foreach ((new roster($this->room))->students() as $student) {
            yield [
                $student['name'],
                ...$student['identity'],
                $student['attended'],
                $student['total'],
                $student['percent'],
                $student['scored'],
                $student['correct'],
                $student['correctpercent'] ?? '',
            ];
        }
    }

    /**
     * One row per question and round, oldest first.
     *
     * @return \Generator
     */
    private function questions(): \Generator {
        foreach (array_reverse((new analytics($this->room))->questions()) as $result) {
            foreach ($result->rounds() as $round) {
                yield [
                    userdate((int) $result->session->timestarted, '%Y-%m-%d %H:%M', 99, false, false),
                    $result->question->prompt,
                    get_string('qtype:' . $result->question->qtype, 'mod_classpoll'),
                    get_string($result->session->anonymous ? 'yes' : 'no'),
                    $round['round'],
                    $round['answers'],
                    $round['correct'] ?? '',
                    $round['percent'] ?? '',
                    $result->question->type()->solution(),
                    $result->describe($round['round']),
                ];
            }
        }
    }
}
