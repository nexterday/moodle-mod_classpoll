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
use mod_classpoll\local\picture;
use mod_classpoll\local\question;
use mod_classpoll\local\question_type;
use mod_classpoll\local\room;

/**
 * The page where a lecturer marks the correct areas of a picture.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class areas_page implements renderable, templatable {
    /**
     * Constructor.
     *
     * @param room $room Room.
     * @param question $question Question with a picture.
     */
    public function __construct(
        /** @var room Room. */
        private readonly room $room,
        /** @var question Question with a picture. */
        private readonly question $question
    ) {
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $file = picture::file($this->room->context, $this->question->id);
        $overlay = question_type\picture::overlay(
            $file ? picture::url($file) : '',
            $this->question->picturetext,
            [],
            $this->question->correct
        );
        $params = ['id' => $this->room->cm->id, 'questionid' => $this->question->id];
        return [
            'prompt' => $this->question->prompt,
            'url' => $overlay['url'] ?? '',
            'text' => $overlay['text'] ?? '',
            'areas' => $overlay['areas'] ?? [],
            'max' => question_type\picture::MAXAREAS,
            'action' => (new \moodle_url('/mod/classpoll/areas.php', $params))->out(false),
            'sesskey' => sesskey(),
            'deckurl' => (new \moodle_url('/mod/classpoll/deck.php', ['id' => $this->room->cm->id]))->out(false),
        ];
    }
}
