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

use core_external\external_api;
use mod_classpoll\local\admission;
use mod_classpoll\local\ballot;
use mod_classpoll\local\join_code;
use mod_classpoll\local\participation;
use mod_classpoll\local\question;
use mod_classpoll\local\room;
use mod_classpoll\local\session_manager;
use mod_classpoll\local\tally;
use mod_classpoll\local\ticket;
use mod_classpoll\local\visitor;
use mod_classpoll\room_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../room_testcase.php');

#[CoversClass(visitor_state::class)]
#[CoversClass(visitor_vote::class)]
#[CoversClass(visitor_confusion::class)]
#[CoversClass(signal_confusion::class)]
#[CoversClass(get_entry::class)]
#[CoversClass(visitor::class)]
#[CoversClass(ticket::class)]
/**
 * Tests for people who are not enrolled, and for the services of the classroom tools.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_classpoll\external\visitor_state
 * @covers     \mod_classpoll\external\visitor_vote
 * @covers     \mod_classpoll\external\visitor_confusion
 * @covers     \mod_classpoll\external\signal_confusion
 * @covers     \mod_classpoll\external\get_entry
 * @covers     \mod_classpoll\local\visitor
 * @covers     \mod_classpoll\local\ticket
 */
final class visitor_test extends room_testcase {
    /**
     * Create an open room and log out.
     *
     * @param array $settings Settings of the room.
     */
    private function prepare(array $settings = []): void {
        $this->create_room($settings + ['conference' => 1]);
        set_config('allowconference', 1, 'mod_classpoll');
        $this->setUser(null);
    }

    /**
     * Visitors answer and are counted, but nothing connects them to an account.
     */
    public function test_visitor_takes_part(): void {
        global $DB;
        $this->prepare();
        $pollid = $this->room->id();
        $this->assertTrue(visitor::are_welcome($this->room));
        $this->assertFalse(visitor::is_member($this->room));
        $ticket = visitor::from_session($this->room)->ticket($pollid);
        $id = (int) $this->manager->start('abcd')->id;
        $this->vote(0, 'A');

        $state = external_api::clean_returnvalue(visitor_state::execute_returns(), visitor_state::execute($pollid, $ticket));
        $this->assertSame(['open', ''], [$state['status'], $state['ticket']]);
        visitor_vote::execute($pollid, $ticket, $id, 1, 'B');
        $vote = visitor_vote::execute($pollid, $ticket, $id, 1, 'C');
        $this->assertSame(['answer' => 'C'], external_api::clean_returnvalue(visitor_vote::execute_returns(), $vote));
        $wait = external_api::clean_returnvalue(
            visitor_confusion::execute_returns(),
            visitor_confusion::execute($pollid, $ticket)
        );
        $this->assertGreaterThan(0, $wait['wait']);

        $session = session_manager::find_active($pollid);
        $this->assertSame('C', ballot::current_answer($session, 0, visitor::from_session($this->room)));
        $this->assertSame([1 => ['A' => 1, 'C' => 1]], tally::count($id, question::find((int) $session->questionid)));
        $this->assertSame(1, $DB->count_records('classpoll_responses', ['userid' => 0]));
        $this->manager->act($id, 'finish');
        $this->assertSame(1, $DB->count_records('classpoll_participation'));
        $this->assertSame(1, participation::attended($pollid, (int) $this->students[0]->id));
    }

    /**
     * Visitors of an anonymous question get a key that is no longer theirs after the end.
     */
    public function test_anonymous_visitor(): void {
        global $DB;
        $this->prepare(['anonymous' => 1]);
        $visitor = visitor::from_session($this->room);
        $id = (int) $this->manager->start('abcd')->id;
        visitor_vote::execute($this->room->id(), $visitor->ticket($this->room->id()), $id, 1, 'B');
        $this->assertStringNotContainsString($visitor->key, $DB->get_field('classpoll_responses', 'voterkey', []));
        $this->manager->act($id, 'finish');
        $this->assertSame(0, $DB->count_records('classpoll_participation'));
    }

    /**
     * People with an account who are not enrolled are visitors too, students and lecturers are not.
     */
    public function test_members(): void {
        $this->prepare();
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertFalse(visitor::is_member($this->room));
        $this->setGuestUser();
        $this->assertFalse(visitor::is_member($this->room));
        $this->setUser($this->students[0]);
        $this->assertTrue(visitor::is_member($this->room));
        $this->setUser($this->teacher);
        $this->assertTrue(visitor::is_member($this->room));
        $this->setAdminUser();
        $this->assertTrue(visitor::is_member($this->room));
    }

    /**
     * Site, room and activity must all be open.
     */
    public function test_closed_rooms(): void {
        $this->prepare();
        $ticket = visitor::from_session($this->room)->ticket($this->room->id());
        $id = (int) $this->manager->start('abcd')->id;
        set_config('allowconference', 0, 'mod_classpoll');
        $this->assertFalse(visitor::are_welcome($this->room));
        set_config('allowconference', 1, 'mod_classpoll');
        $this->assertTrue(visitor::are_welcome($this->room));
        set_coursemodule_visible($this->room->cm->id, 0);
        $this->assertFalse(visitor::are_welcome(room::from_id($this->room->id())));
        $this->expectExceptionMessage(get_string('error:notadmitted', 'mod_classpoll'));
        visitor_vote::execute($this->room->id(), $ticket, $id, 1, 'A');
    }

    /**
     * Rooms are closed unless somebody opens them.
     */
    public function test_closed_by_default(): void {
        $this->create_room();
        set_config('allowconference', 1, 'mod_classpoll');
        $this->assertFalse(visitor::are_welcome($this->room));
    }

    /**
     * Only tickets that were made for a visitor of this room are accepted.
     */
    public function test_tickets(): void {
        $this->prepare();
        $pollid = $this->room->id();
        $visitor = visitor::from_session($this->room);
        $student = (int) $this->students[0]->id;
        $tickets = [
            '', 'x', '-', $visitor->key, $visitor->ticket($pollid + 1), ticket::issue($pollid, $student),
            $visitor->key . '-' . ticket::issue($pollid, $student),
            str_repeat('0', 32) . substr($visitor->ticket($pollid), 32),
        ];
        foreach ($tickets as $ticket) {
            try {
                visitor_state::execute($pollid, $ticket);
                $this->fail("Accepted: $ticket");
            } catch (\moodle_exception $e) {
                $this->assertSame('error:notadmitted', $e->errorcode);
            }
        }
    }

    /**
     * A ticket is renewed while the page stays open, as long as the room is.
     */
    public function test_renewal(): void {
        $clock = $this->mock_clock_with_frozen();
        $this->prepare();
        $pollid = $this->room->id();
        $ticket = visitor::from_session($this->room)->ticket($pollid);
        $clock->bump((int) (ticket::LIFETIME / 2) + 1);
        $renewed = visitor_state::execute($pollid, $ticket)['ticket'];
        $this->assertNotSame('', $renewed);
        $clock->bump((int) (ticket::LIFETIME / 2) + 1);
        $this->assertNotSame('', visitor_state::execute($pollid, $renewed)['ticket']);
        set_config('allowconference', 0, 'mod_classpoll');
        $this->expectExceptionMessage(get_string('error:notadmitted', 'mod_classpoll'));
        visitor_state::execute($pollid, $renewed);
    }

    /**
     * Students of a room with a changing PIN have to enter it before anything else.
     */
    public function test_changing_pin(): void {
        $this->create_room(['rotating' => 1]);
        $pollid = $this->room->id();
        $id = (int) $this->manager->start('abcd')->id;
        $entry = external_api::clean_returnvalue(get_entry::execute_returns(), get_entry::execute($pollid));
        $this->assertStringStartsWith($this->room->poll->joincode . ' ', $entry['pin']);
        $this->assertStringStartsWith('<svg', $entry['qr']);

        $this->setUser($this->students[0]);
        $calls = [
            fn() => get_state::execute($pollid),
            fn() => submit_vote::execute($pollid, $id, 1, 'A'),
            fn() => signal_confusion::execute($pollid),
        ];
        foreach ($calls as $call) {
            try {
                $call();
                $this->fail('Not admitted, but accepted');
            } catch (\moodle_exception $e) {
                $this->assertSame('error:notadmitted', $e->errorcode);
            }
        }
        $this->assertSame('', admission::admit($this->room, join_code::normalise($entry['pin'])));
        foreach ($calls as $call) {
            $this->assertNotEmpty($call());
        }
    }

    /**
     * Students cannot fetch the PIN.
     */
    public function test_entry_needs_capability(): void {
        $this->create_room(['rotating' => 1]);
        $this->setUser($this->students[0]);
        $this->expectException(\required_capability_exception::class);
        get_entry::execute($this->room->id());
    }

    /**
     * Lecturers are never lost.
     */
    public function test_confusion_needs_capability(): void {
        $this->create_room();
        $this->expectException(\required_capability_exception::class);
        signal_confusion::execute($this->room->id());
    }
}
