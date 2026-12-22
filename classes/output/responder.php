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
use mod_classpoll\local\ballot;
use mod_classpoll\local\branding;
use mod_classpoll\local\confusion;
use mod_classpoll\local\live_state;
use mod_classpoll\local\participation;
use mod_classpoll\local\recap;
use mod_classpoll\local\room;
use mod_classpoll\local\session_manager;
use mod_classpoll\local\ticket;
use mod_classpoll\local\visitor;

/**
 * The answer screen of a student.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class responder implements renderable, templatable {
    /**
     * Constructor.
     *
     * @param room $room Room.
     * @param int $userid Student, 0 for visitors.
     * @param bool $standalone Whether the page has no other heading.
     * @param visitor|null $visitor Visitor.
     */
    public function __construct(
        /** @var room Room. */
        private readonly room $room,
        /** @var int Student, 0 for visitors. */
        private readonly int $userid,
        /** @var bool Whether the page has no other heading. */
        private readonly bool $standalone = false,
        /** @var visitor|null Visitor. */
        private readonly ?visitor $visitor = null
    ) {
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $session = session_manager::find_active($this->room->id());
        $confusion = new confusion($this->room);
        $recapurl = new \moodle_url('/mod/classpoll/recap.php', ['id' => $this->room->cm->id]);
        return [
            'pollid' => $this->room->id(),
            'name' => $this->room->name(),
            'style' => branding::style(),
            'standalone' => $this->standalone,
            'ticket' => $this->visitor?->ticket($this->room->id()) ?? ticket::issue($this->room->id(), $this->userid),
            'visitor' => (bool) $this->visitor,
            'confusion' => $confusion->is_enabled(),
            'wait' => $confusion->is_enabled() ? $confusion->wait($this->userid, $this->visitor) : 0,
            'state' => json_encode((new live_state())->get($this->room->id())),
            'answer' => $session ? ballot::current_answer($session, $this->userid, $this->visitor) : '',
            'courseurl' => $this->visitor ? '' : course_get_url($this->room->cm->course)->out(false),
            'recapurl' => !$this->visitor && (new recap($this->room))->is_available() ? $recapurl->out(false) : '',
        ] + participation::summary($this->room->id(), $this->userid);
    }
}
