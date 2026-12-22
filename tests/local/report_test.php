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

#[CoversClass(report::class)]
/**
 * Tests for the printable report.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_classpoll\local\report
 */
final class report_test extends room_testcase {
    /**
     * Many questions of all kinds fill several pages, whatever people typed.
     */
    public function test_report(): void {
        $this->create_room(['name' => 'Physics & more']);
        $deck = new deck($this->room);
        $long = str_repeat('A long label that needs several lines. ', 5);
        $deck->add([
            question::from_labels('<b>Which?</b> Ωmega', [$long, 'Two'], [1]),
            new question('numeric', 'How many?', [], ['value' => 8, 'tolerance' => 1]),
        ]);
        for ($i = 0; $i < 4; $i++) {
            foreach (array_keys($deck->questions()) as $n => $questionid) {
                $id = (int) $this->manager->ask($questionid)->id;
                $this->vote(0, $n ? '8' : 'A');
                $this->manager->act($id, 'repoll');
                $this->vote(0, $n ? '9.5' : 'B');
            }
            $this->manager->start('wordcloud');
            $this->vote(0, '<i>Zelle</i>');
            $id = (int) $this->manager->start('text')->id;
            $this->vote(0, 'Text');
            $this->manager->act($id, 'finish');
        }
        $pdf = (new report($this->room))->build();
        $this->assertGreaterThan(2, $pdf->getNumPages());
        $this->assertStringStartsWith('%PDF-', $pdf->Output('report.pdf', 'S'));
    }

    /**
     * A room without questions has a report as well.
     */
    public function test_empty_report(): void {
        $this->create_room();
        $this->assertSame(1, (new report($this->room))->build()->getNumPages());
    }
}
