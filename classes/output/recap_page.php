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

namespace mod_classpoll\output;

use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use mod_classpoll\local\branding;
use mod_classpoll\local\recap;
use mod_classpoll\local\room;

/**
 * The page where students look up questions after class.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class recap_page implements renderable, templatable {
    /**
     * Constructor.
     *
     * @param room $room Room.
     * @param int $userid Student.
     * @param int $page Page, starting at 0.
     */
    public function __construct(
        /** @var room Room. */
        private readonly room $room,
        /** @var int Student. */
        private readonly int $userid,
        /** @var int Page, starting at 0. */
        private readonly int $page = 0
    ) {
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $format = get_string('strftimedatetimeshort', 'langconfig');
        $entries = array_map(fn(array $entry): array => [
            'time' => userdate($entry['time'], $format),
            'answer' => self::sentence('youranswer', $entry['answer']),
            'solution' => self::sentence('solution', $entry['solution']),
            'right' => $entry['correct'] === true,
            'wrong' => $entry['correct'] === false,
        ] + $entry, (new recap($this->room))->entries($this->userid, $this->page));
        return [
            'entries' => $entries,
            'style' => branding::style(),
            'hasentries' => (bool) $entries,
            'roomurl' => (new \moodle_url('/mod/classpoll/view.php', ['id' => $this->room->cm->id]))->out(false),
        ];
    }

    /**
     * Put a text typed by somebody into a sentence. This is not done in the template, where it could act as a template itself.
     *
     * @param string $name Name of the string.
     * @param string $text Text.
     * @return string Empty if there is no text.
     */
    private static function sentence(string $name, string $text): string {
        return $text === '' ? '' : get_string($name, 'mod_classpoll', $text);
    }
}
