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

use mod_classpoll\room_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../room_testcase.php');

#[CoversClass(join_code::class)]
#[CoversClass(room::class)]
#[CoversClass(ticket::class)]
#[CoversClass(qr::class)]
/**
 * Tests for PINs, tickets and QR codes.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_classpoll\local\join_code
 * @covers     \mod_classpoll\local\room
 * @covers     \mod_classpoll\local\ticket
 * @covers     \mod_classpoll\local\qr
 */
final class join_test extends room_testcase {
    /**
     * A PIN leads to its room however it is typed.
     */
    public function test_pin_finds_the_room(): void {
        $this->create_room();
        $code = $this->room->poll->joincode;
        $this->assertMatchesRegularExpression('/^[2-9A-HJKMNP-Z]{4}$/', $code);
        $typed = join_code::normalise(' ' . strtolower(substr($code, 0, 2)) . '-' . substr($code, 2) . ' ');
        $this->assertSame($this->room->id(), room::from_code($typed)->id());
        $this->assertNull(room::from_code('0000'));
        $this->assertNull(room::from_code(''));
    }

    /**
     * The projector shows the short address of the site, if there is one.
     */
    public function test_typed_url(): void {
        $this->create_room();
        $this->assertStringEndsWith('/mod/classpoll/join.php', $this->room->typed_url());
        $this->assertStringStartsNotWith('http', $this->room->typed_url());
        set_config('shorturl', 'https://moodle.example.edu/poll', 'mod_classpoll');
        $this->assertSame('moodle.example.edu/poll', $this->room->typed_url());
    }

    /**
     * A ticket is good for one user, one room and a limited time.
     */
    public function test_ticket(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen();
        $ticket = ticket::issue(5, 7);
        $this->assertTrue(ticket::is_valid($ticket, 5, 7));
        $this->assertFalse(ticket::is_valid($ticket, 6, 7));
        $this->assertFalse(ticket::is_valid($ticket, 5, 8));
        $this->assertFalse(ticket::is_valid('', 5, 7));
        $this->assertFalse(ticket::is_valid('9' . $ticket, 5, 7));
        $clock->bump(ticket::LIFETIME + 1);
        $this->assertFalse(ticket::is_valid($ticket, 5, 7));
    }

    /**
     * QR codes are drawn as SVG and the label is escaped.
     */
    public function test_qr(): void {
        $svg = qr::svg('https://moodle.example.edu/mod/classpoll/join.php?code=ABCD', 'Scan "me"');
        $this->assertNotFalse(simplexml_load_string($svg));
        $this->assertStringContainsString('Scan &quot;me&quot;', $svg);
        $this->assertGreaterThan(100, substr_count($svg, 'h1v1h-1z'));
    }
}
