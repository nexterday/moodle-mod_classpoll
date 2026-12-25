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
use PHPUnit\Framework\Attributes\DataProvider;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../room_testcase.php');

#[CoversClass(ballot::class)]
#[CoversClass(voter::class)]
/**
 * Tests for taking answers.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_classpoll\local\ballot
 * @covers     \mod_classpoll\local\voter
 */
final class ballot_test extends room_testcase {
    /**
     * A changed answer replaces the first one.
     */
    public function test_one_answer_per_student(): void {
        global $DB;
        $this->create_room();
        $session = $this->manager->start('abcd');
        $this->vote(0, 'A');
        $this->vote(0, 'D');
        $this->assertSame('D', ballot::current_answer($session, (int) $this->students[0]->id));
        $this->assertSame('', ballot::current_answer($session, (int) $this->students[1]->id));
        $this->assertSame(1, $DB->count_records('classpoll_responses'));
    }

    /**
     * Answers that were on their way when voting was paused still count, later ones do not.
     */
    public function test_grace_after_a_pause(): void {
        $clock = $this->mock_clock_with_frozen();
        $this->create_room();
        $id = (int) $this->manager->start('abcd')->id;
        $this->manager->act($id, 'freeze');
        $clock->bump(ballot::GRACE);
        $this->vote(0, 'A');
        $clock->bump(1);
        $this->expectExceptionMessage(get_string('error:votingclosed', 'mod_classpoll'));
        $this->vote(1, 'A');
    }

    /**
     * An answer to the first round is not taken for the second.
     */
    public function test_old_round_is_refused(): void {
        $this->create_room();
        $id = (int) $this->manager->start('abcd')->id;
        $this->manager->act($id, 'repoll');
        $this->expectExceptionMessage(get_string('error:votingclosed', 'mod_classpoll'));
        (new ballot($this->room))->submit($id, 1, 'A', (int) $this->students[0]->id);
    }

    /**
     * An ended question takes no answers.
     */
    public function test_closed_session_is_refused(): void {
        $this->create_room();
        $id = (int) $this->manager->start('abcd')->id;
        $this->manager->act($id, 'finish');
        $this->expectExceptionMessage(get_string('error:votingclosed', 'mod_classpoll'));
        (new ballot($this->room))->submit($id, 1, 'A', (int) $this->students[0]->id);
    }

    /**
     * What a student reads about an answer that is being saved while the question ends is what the result says.
     *
     * @param string|null $before Answer the student gave earlier, null for none.
     * @param string $answer Answer that is on its way.
     * @param int $moment Which look at the clock ends the question: 2 before the answer is written, 3 after it.
     * @param string|null $counted Answer in the result, null for none.
     * @param bool $saved Whether the student is told that the answer was saved.
     * @dataProvider end_provider
     */
    #[DataProvider('end_provider')]
    public function test_answer_during_the_end(?string $before, string $answer, int $moment, ?string $counted, bool $saved): void {
        global $DB;
        $this->create_room();
        $id = (int) $this->manager->start('abcd')->id;
        $this->vote(1, 'D');
        if ($before !== null) {
            $this->vote(0, $before);
        }
        // During the seconds after a pause the clock is read three times: at the check, before the write and after it.
        $DB->update_record('classpoll_sessions', ['id' => $id, 'status' => session_manager::FROZEN, 'timefrozen' => 1000]);
        $manager = $this->manager;
        \core\di::set(\core\clock::class, new class ($moment, fn() => $manager->act($id, 'finish')) implements \core\clock {
            /** @var int How often the time was read. */
            private int $reads = 0;

            /**
             * Constructor.
             *
             * @param int $moment Which reading runs the action.
             * @param \Closure $action Action.
             */
            public function __construct(
                /** @var int Which reading runs the action. */
                private readonly int $moment,
                /** @var \Closure Action. */
                private readonly \Closure $action
            ) {
            }

            #[\Override]
            public function now(): \DateTimeImmutable {
                return new \DateTimeImmutable('@' . $this->time());
            }

            #[\Override]
            public function time(): int {
                if (++$this->reads === $this->moment) {
                    ($this->action)();
                }
                return $this->reads < $this->moment ? 1000 : 1001 + ballot::GRACE;
            }
        });
        $student = (int) $this->students[0]->id;
        try {
            (new ballot($this->room))->submit($id, 1, $answer, $student);
            $told = true;
        } catch (\moodle_exception $e) {
            $this->assertSame('error:votingclosed', $e->errorcode);
            $told = false;
        }
        $this->assertSame($saved, $told);

        $session = $DB->get_record('classpoll_sessions', ['id' => $id]);
        $this->assertSame(session_manager::CLOSED, $session->status);
        $expected = array_count_values(array_filter([$counted, 'D']));
        $this->assertEquals([1 => $expected], json_decode($session->tallies, true));
        $this->assertSame((string) $counted, ballot::current_answer($session, $student));
        $this->assertSame($counted === null ? 0 : 1, participation::attended($this->room->id(), $student));
        $this->assertSame(0, $DB->count_records('classpoll_responses', ['counted' => 0]));
    }

    /**
     * New and changed answers on both sides of the count.
     *
     * @return array[]
     */
    public static function end_provider(): array {
        return [
            'new, written before the count' => [null, 'B', 3, 'B', true],
            'new, written after the count' => [null, 'B', 2, null, false],
            'changed before the count' => ['A', 'B', 3, 'B', true],
            'changed after the count' => ['A', 'B', 2, 'A', false],
            'sent again after the count' => ['A', 'A', 2, 'A', true],
        ];
    }

    /**
     * An answer that comes too late after a pause is taken back, and the question can go on.
     */
    public function test_late_answer_is_taken_back(): void {
        global $DB;
        $this->create_room();
        $id = (int) $this->manager->start('abcd')->id;
        $this->vote(1, 'A');
        $DB->update_record('classpoll_sessions', ['id' => $id, 'status' => session_manager::FROZEN, 'timefrozen' => 1000]);
        foreach ([0 => '', 1 => 'A'] as $student => $before) {
            $clock = $this->createStub(\core\clock::class);
            $clock->method('time')->willReturnOnConsecutiveCalls(1000, 1000, 1001 + ballot::GRACE);
            \core\di::set(\core\clock::class, $clock);
            try {
                $this->vote($student, 'B');
                $this->fail('The answer was confirmed.');
            } catch (\moodle_exception $e) {
                $this->assertSame('error:votingclosed', $e->errorcode);
            }
            $session = session_manager::find_active($this->room->id());
            $this->assertSame($before, ballot::current_answer($session, (int) $this->students[$student]->id));
        }
        \core\di::set(\core\clock::class, new \core\system_clock());
        $this->manager->act($id, 'resume');
        $this->vote(1, 'C');
        $this->assertSame('C', ballot::current_answer($session, (int) $this->students[1]->id));
    }

    /**
     * Only choices of the question are accepted.
     */
    public function test_unknown_choice_is_refused(): void {
        $this->create_room();
        $this->manager->start('abcd');
        $this->expectException(\invalid_parameter_exception::class);
        $this->vote(0, 'E');
    }

    /**
     * A session can only be answered through its own room.
     */
    public function test_session_of_another_room_is_refused(): void {
        $this->create_room();
        $id = (int) $this->manager->start('abcd')->id;
        $this->create_room();
        $this->expectException(\dml_missing_record_exception::class);
        (new ballot($this->room))->submit($id, 1, 'A', (int) $this->students[0]->id);
    }
}
