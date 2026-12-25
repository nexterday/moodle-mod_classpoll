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
     * An answer that is being saved while the question ends is refused and not kept, because it was not counted.
     */
    public function test_answer_during_the_end_is_refused(): void {
        global $DB;
        $this->create_room();
        $id = (int) $this->manager->start('abcd')->id;
        $this->vote(1, 'A');
        foreach ([0 => null, 1 => 'A'] as $student => $before) {
            // The time is read between the check of the session and the write.
            \core\di::set(\core\clock::class, new class ($DB, $id) implements \core\clock {
                /**
                 * Constructor.
                 *
                 * @param \moodle_database $db Database.
                 * @param int $id Session.
                 */
                public function __construct(
                    /** @var \moodle_database Database. */
                    private readonly \moodle_database $db,
                    /** @var int Session. */
                    private readonly int $id
                ) {
                }

                #[\Override]
                public function now(): \DateTimeImmutable {
                    return new \DateTimeImmutable('@' . $this->time());
                }

                #[\Override]
                public function time(): int {
                    $this->db->set_field('classpoll_sessions', 'status', session_manager::CLOSED, ['id' => $this->id]);
                    return 1;
                }
            });
            try {
                (new ballot($this->room))->submit($id, 1, 'B', (int) $this->students[$student]->id);
                $this->fail('The answer was confirmed.');
            } catch (\moodle_exception $e) {
                $this->assertSame('error:votingclosed', $e->errorcode);
            }
            $answer = $DB->get_field('classpoll_responses', 'answer', ['userid' => $this->students[$student]->id]);
            $this->assertSame($before, $answer === false ? null : $answer);
            $DB->set_field('classpoll_sessions', 'status', session_manager::OPEN, ['id' => $id]);
        }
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
