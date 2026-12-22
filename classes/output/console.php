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
use mod_classpoll\local\deck;
use mod_classpoll\local\features;
use mod_classpoll\local\presets;
use mod_classpoll\local\qr;
use mod_classpoll\local\question;
use mod_classpoll\local\results;
use mod_classpoll\local\room;
use mod_classpoll\local\rotating_code;

/**
 * The projector console of a lecturer.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class console implements renderable, templatable {
    /**
     * Constructor.
     *
     * @param room $room Room.
     */
    public function __construct(
        /** @var room Room. */
        private readonly room $room
    ) {
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $deck = new deck($this->room);
        $asked = $deck->asked();
        $questions = [];
        foreach ($deck->playable() as $question) {
            $questions[] = [
                'id' => $question->id,
                'prompt' => $question->prompt,
                'kind' => get_string('qtype:' . $question->qtype, 'mod_classpoll'),
                'label' => get_string('askthis', 'mod_classpoll', $question->prompt),
                'asked' => in_array($question->id, $asked, true),
            ];
        }
        $discussion = (int) $this->room->poll->discussion;
        return [
            'pollid' => $this->room->id(),
            'name' => $this->room->name(),
            'pin' => $this->room->pin(),
            'rotating' => features::in_use($this->room->poll, 'rotating') ? rotating_code::seconds_left() : 0,
            'confusion' => features::in_use($this->room->poll, 'confusion'),
            'discussion' => $discussion ? format_time($discussion) : '',
            'typedurl' => $this->room->typed_url(),
            'qr' => qr::svg($this->room->join_url()->out(false), get_string('qrlabel', 'mod_classpoll')),
            'anonymous' => (bool) $this->room->poll->anonymous,
            'maxprompt' => question::MAXPROMPT,
            'deck' => $questions,
            'hasdeck' => (bool) $questions,
            'decksize' => count($questions),
            'next' => $deck->next(),
            'deckurl' => (new \moodle_url('/mod/classpoll/deck.php', ['id' => $this->room->cm->id]))->out(false),
            'analyticsurl' => (new \moodle_url('/mod/classpoll/analytics.php', ['id' => $this->room->cm->id]))->out(false),
            'style' => branding::style(),
            'look' => branding::look(),
            'theme' => branding::theme(),
            'logo' => branding::logo_url(),
            'results' => json_encode(results::current($this->room)),
            'presets' => array_map(
                fn(string $name): array => ['name' => $name, 'label' => get_string('preset:' . $name, 'mod_classpoll')],
                presets::allowed()
            ),
        ];
    }
}
