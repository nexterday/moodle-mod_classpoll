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

#[CoversClass(admission::class)]
#[CoversClass(rotating_code::class)]
#[CoversClass(join_code::class)]
#[CoversClass(room::class)]
#[CoversClass(site_key::class)]
/**
 * Tests for rooms where the PIN changes.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_classpoll\local\admission
 * @covers     \mod_classpoll\local\rotating_code
 * @covers     \mod_classpoll\local\join_code
 * @covers     \mod_classpoll\local\room
 * @covers     \mod_classpoll\local\site_key
 */
final class admission_test extends room_testcase {
    /**
     * Create a room with a changing PIN and become a student.
     *
     * @return \core\clock Clock that stands at the start of a period.
     */
    private function prepare(): \core\clock {
        $clock = $this->mock_clock_with_frozen(1800000000);
        $this->create_room(['rotating' => 1]);
        $this->setUser($this->students[0]);
        return $clock;
    }

    /**
     * PIN on the projector, as students send it.
     *
     * @return string
     */
    private function pin(): string {
        return join_code::normalise($this->room->pin());
    }

    /**
     * A wrong PIN for the room.
     *
     * @return string
     */
    private function wrong_pin(): string {
        // The letter O is not part of any PIN.
        return $this->room->poll->joincode . 'OO';
    }

    /**
     * The PIN changes, and an old one still leads to the room.
     */
    public function test_pin_changes(): void {
        $clock = $this->prepare();
        $this->assertSame(rotating_code::PERIOD, rotating_code::seconds_left());
        $pin = $this->room->pin();
        $this->assertMatchesRegularExpression('/^[2-9A-Z]{4} [2-9A-Z]{2}$/', $pin);
        $this->assertStringContainsString('code=' . $this->pin(), $this->room->join_url()->out(false));
        $this->assertLessThanOrEqual(join_code::MAXTYPED, strlen($pin));
        $clock->bump(rotating_code::PERIOD - 1);
        $this->assertSame($pin, $this->room->pin());
        $this->assertSame(1, rotating_code::seconds_left());
        $code = join_code::normalise($pin);
        $this->assertSame($this->room->id(), room::from_code($code)->id());
        $this->assertSame($this->room->poll->joincode, join_code::base($code));
        $pins = [];
        for ($i = 0; $i < 10; $i++) {
            $clock->bump(rotating_code::PERIOD);
            $pins[] = $this->room->pin();
        }
        $this->assertGreaterThan(5, count(array_unique($pins)));
    }

    /**
     * The current PIN opens the room for one lecture and one person.
     */
    public function test_admission(): void {
        $clock = $this->prepare();
        $this->assertFalse(admission::is_admitted($this->room));
        $this->assertSame('error:oldcode', admission::admit($this->room, $this->room->poll->joincode));
        $this->assertSame('', admission::admit($this->room, $this->pin()));
        $this->assertTrue(admission::is_admitted($this->room));
        // A reload with a PIN that is old by now does no harm.
        $clock->bump(HOURSECS);
        $this->assertSame('', admission::admit($this->room, $this->wrong_pin()));
        $clock->bump(admission::LIFETIME);
        $this->assertFalse(admission::is_admitted($this->room));

        $this->assertSame('', admission::admit($this->room, $this->pin()));
        $this->setUser($this->students[1]);
        $this->assertFalse(admission::is_admitted($this->room));
    }

    /**
     * A PIN lasts long enough to type it, but not much longer.
     */
    public function test_old_pin(): void {
        $clock = $this->prepare();
        $pin = $this->pin();
        $clock->bump(3 * rotating_code::PERIOD - 1);
        $this->assertTrue(rotating_code::is_valid($this->room->id(), join_code::suffix($pin), $clock->time()));
        $clock->bump(1);
        $this->assertSame('error:oldcode', admission::admit($this->room, $pin));
    }

    /**
     * The time of the scan counts, once and not for long.
     */
    public function test_login_after_the_scan(): void {
        $clock = $this->prepare();
        $pin = $this->pin();
        admission::arrive($pin);
        $clock->bump(5 * MINSECS);
        $this->assertSame('', admission::admit($this->room, $pin));
        $clock->bump(admission::LIFETIME + 1);
        $this->assertSame('error:oldcode', admission::admit($this->room, $pin));

        $pin = $this->pin();
        admission::arrive($pin);
        $clock->bump(11 * MINSECS);
        $this->assertSame('error:oldcode', admission::admit($this->room, $pin));
    }

    /**
     * Guessing is stopped after a few tries.
     */
    public function test_guessing(): void {
        $clock = $this->prepare();
        for ($i = 0; $i < admission::MAXFAILURES; $i++) {
            $this->assertSame('error:oldcode', admission::admit($this->room, $this->wrong_pin()));
        }
        $this->assertSame('error:toomanytries', admission::admit($this->room, $this->pin()));
        $clock->bump(admission::WAIT);
        $this->assertSame('', admission::admit($this->room, $this->pin()));
    }

    /**
     * Other rooms need no admission, even if somebody types a longer PIN.
     */
    public function test_fixed_pin(): void {
        $this->create_room();
        $this->assertSame($this->room->poll->joincode, $this->room->pin());
        $this->assertTrue(admission::is_admitted($this->room));
        $this->assertSame('', admission::admit($this->room, $this->wrong_pin()));
        admission::require($this->room);
    }
}
