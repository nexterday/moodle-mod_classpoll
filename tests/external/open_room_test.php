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

namespace mod_classpoll\external;

use PHPUnit\Framework\Attributes\CoversClass;
use core_external\external_api;
use mod_classpoll\local\admission;
use mod_classpoll\local\join_code;
use mod_classpoll\room_testcase;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../room_testcase.php');

#[CoversClass(open_room::class)]
#[CoversClass(get_state::class)]
#[CoversClass(submit_vote::class)]
#[CoversClass(signal_confusion::class)]
#[CoversClass(admission::class)]
/**
 * Tests for the services of the Moodle App.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_classpoll\external\open_room
 * @covers     \mod_classpoll\external\get_state
 * @covers     \mod_classpoll\external\submit_vote
 * @covers     \mod_classpoll\external\signal_confusion
 * @covers     \mod_classpoll\local\admission
 */
final class open_room_test extends room_testcase {
    /**
     * Open the room as the app does, without anything a browser session would remember.
     *
     * @param string $code PIN.
     * @param string $pass Pass.
     * @return array
     */
    private function open(string $code = '', string $pass = ''): array {
        global $SESSION;
        unset($SESSION->mod_classpoll_admitted);
        $answer = open_room::execute($this->room->id(), $code, $pass);
        unset($SESSION->mod_classpoll_admitted);
        return external_api::clean_returnvalue(open_room::execute_returns(), $answer);
    }

    /**
     * A student finds the own answer and participation.
     */
    public function test_open(): void {
        $this->create_room();
        $first = (int) $this->manager->start('abcd')->id;
        $this->vote(0, 'A');
        $this->manager->act($first, 'finish');
        $id = (int) $this->manager->start('yesno')->id;
        $this->vote(0, 'no');
        $this->setUser($this->students[0]);
        $sink = $this->redirectEvents();
        $answer = $this->open();
        $this->assertCount(1, $sink->get_events());
        $this->assertTrue($answer['admitted']);
        $this->assertSame(['', ''], [$answer['problem'], $answer['pass']]);
        $this->assertSame([$id, 1, 'no'], [$answer['sessionid'], $answer['round'], $answer['answer']]);
        $this->assertSame([1, 1, 100], [$answer['attended'], $answer['total'], $answer['percent']]);
        $this->assertTrue($answer['confusion']);
        $this->assertTrue($answer['recap']);
        $this->assertSame(0, $answer['wait']);
    }

    /**
     * Where the PIN changes, the app gets a pass for it. It opens all services for one user, one room and one lecture.
     */
    public function test_changing_pin(): void {
        $clock = $this->mock_clock_with_frozen(1800000000);
        $this->create_room(['rotating' => 1]);
        $session = $this->manager->start('abcd');
        $pollid = $this->room->id();
        $this->setUser($this->students[0]);
        $sink = $this->redirectEvents();
        $answer = $this->open();
        $this->assertFalse($answer['admitted']);
        $this->assertSame(get_string('rotating_note', 'mod_classpoll'), $answer['problem']);
        $this->assertSame(0, $answer['sessionid']);
        $this->assertSame(get_string('error:oldcode', 'mod_classpoll'), $this->open($this->room->poll->joincode)['problem']);
        // The changing part alone is not enough.
        $this->assertFalse($this->open('OOOO' . substr($this->room->pin(), -2))['admitted']);
        $this->assertCount(0, $sink->get_events());

        $pass = $this->open(strtolower($this->room->pin()))['pass'];
        $this->assertNotEmpty($pass);
        $this->assertFalse(admission::is_admitted($this->room));
        $this->assertSame($pass, $this->open('', $pass)['pass']);
        $this->assertSame('open', get_state::execute($pollid, '', $pass)['status']);
        $this->assertSame('B', submit_vote::execute($pollid, (int) $session->id, 1, 'B', $pass)['answer']);
        $this->assertGreaterThan(0, signal_confusion::execute($pollid, $pass)['wait']);

        $this->setUser($this->students[1]);
        $this->assertFalse($this->open('', $pass)['admitted']);
        $this->setUser($this->students[0]);
        $clock->bump(admission::LIFETIME + 1);
        $this->assertFalse($this->open('', $pass)['admitted']);
        $this->expectExceptionMessage(get_string('error:notadmitted', 'mod_classpoll'));
        submit_vote::execute($pollid, (int) $session->id, 1, 'C', $pass);
    }

    /**
     * The ticket of the heartbeat is no pass, or it would go around the PIN for longer than it should.
     */
    public function test_ticket_is_no_pass(): void {
        $this->create_room(['rotating' => 1]);
        $this->setUser($this->students[0]);
        $pass = $this->open(join_code::normalise($this->room->pin()))['pass'];
        $ticket = get_state::execute($this->room->id(), '', $pass)['ticket'];
        $this->assertNotEmpty($ticket);
        $this->assertFalse(admission::is_admitted($this->room, $ticket));
        $this->assertTrue(admission::is_admitted($this->room, $pass));
    }

    /**
     * Wrong PINs from the app count like those from the browser.
     */
    public function test_guessing(): void {
        $this->create_room(['rotating' => 1]);
        $this->setUser($this->students[0]);
        for ($i = 0; $i < admission::MAXFAILURES; $i++) {
            $this->open($this->room->poll->joincode . 'OO');
        }
        $this->assertSame(get_string('error:toomanytries', 'mod_classpoll'), $this->open($this->room->pin())['problem']);
    }

    /**
     * Lecturers do not take part.
     */
    public function test_needs_capability(): void {
        $this->create_room();
        $this->expectException(\required_capability_exception::class);
        open_room::execute($this->room->id());
    }

    /**
     * The app may call everything its screens need.
     */
    public function test_services(): void {
        global $DB;
        $names = ['open_room', 'get_state', 'submit_vote', 'signal_confusion'];
        foreach ($names as $name) {
            $function = $DB->get_record('external_functions', ['name' => "mod_classpoll_$name"], '*', MUST_EXIST);
            $this->assertStringContainsString(MOODLE_OFFICIAL_MOBILE_SERVICE, $function->services);
        }
    }
}
