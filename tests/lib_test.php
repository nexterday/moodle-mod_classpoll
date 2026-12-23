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

namespace mod_classpoll;

use mod_classpoll\event\course_module_viewed;
use mod_classpoll\local\confusion;
use PHPUnit\Framework\Attributes\CoversFunction;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/room_testcase.php');

#[CoversFunction('classpoll_add_instance')]
#[CoversFunction('classpoll_update_instance')]
#[CoversFunction('classpoll_delete_instance')]
#[CoversFunction('classpoll_supports')]
/**
 * Tests for the callbacks.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::classpoll_add_instance
 * @covers     ::classpoll_update_instance
 * @covers     ::classpoll_delete_instance
 * @covers     ::classpoll_supports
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
        $this->assertTrue(classpoll_update_instance($data));
        $poll = $DB->get_record('classpoll', ['id' => $this->room->id()]);
        $this->assertSame(['New', $code, '1'], [$poll->name, $poll->joincode, (string) $poll->anonymous]);
    }

    /**
     * Deleting a room removes its data and nothing else.
     */
    public function test_delete(): void {
        global $DB;
        $tables = [
            'classpoll', 'classpoll_questions', 'classpoll_sessions', 'classpoll_responses', 'classpoll_participation',
            'classpoll_confusion',
        ];
        for ($i = 0; $i < 2; $i++) {
            $this->create_room();
            $id = (int) $this->manager->start('abcd')->id;
            $this->vote(0, 'A');
            $this->manager->act($id, 'finish');
            (new confusion($this->room))->signal((int) $this->students[0]->id);
        }
        $this->assertTrue(classpoll_delete_instance($this->room->id()));
        foreach ($tables as $table) {
            $this->assertSame(1, $DB->count_records($table), $table);
        }
        $this->assertFalse(classpoll_delete_instance($this->room->id()));
    }

    /**
     * Supported features.
     */
    public function test_supports(): void {
        $this->assertTrue(classpoll_supports(FEATURE_COMPLETION_TRACKS_VIEWS));
        $this->assertSame(MOD_PURPOSE_COMMUNICATION, classpoll_supports(FEATURE_MOD_PURPOSE));
        $this->assertNull(classpoll_supports('unknown'));
    }

    /**
     * Administrators see the risks of the capabilities when they assign them.
     */
    public function test_capability_risks(): void {
        $risks = [
            'addinstance' => RISK_XSS,
            'view' => 0,
            'vote' => RISK_SPAM,
            'control' => RISK_SPAM | RISK_PERSONAL,
        ];
        foreach ($risks as $name => $risk) {
            $this->assertSame($risk, (int) get_capability_info("mod/classpoll:$name")->riskbitmask, $name);
        }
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
