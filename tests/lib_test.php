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

namespace mod_livepoll;

use mod_livepoll\event\course_module_viewed;
use PHPUnit\Framework\Attributes\CoversFunction;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/room_testcase.php');

#[CoversFunction('livepoll_add_instance')]
#[CoversFunction('livepoll_update_instance')]
#[CoversFunction('livepoll_delete_instance')]
#[CoversFunction('livepoll_supports')]
/**
 * Tests for the callbacks.
 *
 * @package    mod_livepoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::livepoll_add_instance
 * @covers     ::livepoll_update_instance
 * @covers     ::livepoll_delete_instance
 * @covers     ::livepoll_supports
 */
final class lib_test extends room_testcase {
    /**
     * Saving the settings keeps the PIN, which may be printed on slides.
     */
    public function test_update_keeps_the_pin(): void {
        global $DB;
        $this->create_room();
        $code = $this->room->poll->joincode;
        $data = (object) ['instance' => $this->room->id(), 'name' => 'New', 'anonymous' => 1, 'joincode' => 'XXXX'];
        $this->assertTrue(livepoll_update_instance($data));
        $poll = $DB->get_record('livepoll', ['id' => $this->room->id()]);
        $this->assertSame(['New', $code, '1'], [$poll->name, $poll->joincode, (string) $poll->anonymous]);
    }

    /**
     * Deleting a room removes its data and nothing else.
     */
    public function test_delete(): void {
        global $DB;
        $tables = ['livepoll', 'livepoll_questions', 'livepoll_sessions', 'livepoll_responses', 'livepoll_participation'];
        for ($i = 0; $i < 2; $i++) {
            $this->create_room();
            $id = (int) $this->manager->start('abcd')->id;
            $this->vote(0, 'A');
            $this->manager->act($id, 'finish');
        }
        $this->assertTrue(livepoll_delete_instance($this->room->id()));
        foreach ($tables as $table) {
            $this->assertSame(1, $DB->count_records($table), $table);
        }
        $this->assertFalse(livepoll_delete_instance($this->room->id()));
    }

    /**
     * Supported features.
     */
    public function test_supports(): void {
        $this->assertTrue(livepoll_supports(FEATURE_COMPLETION_TRACKS_VIEWS));
        $this->assertSame(MOD_PURPOSE_COMMUNICATION, livepoll_supports(FEATURE_MOD_PURPOSE));
        $this->assertNull(livepoll_supports('unknown'));
    }

    /**
     * Opening a room is logged.
     */
    public function test_view_is_logged(): void {
        $this->create_room();
        $sink = $this->redirectEvents();
        $this->room->mark_viewed();
        $events = $sink->get_events();
        $this->assertInstanceOf(course_module_viewed::class, reset($events));
    }
}
