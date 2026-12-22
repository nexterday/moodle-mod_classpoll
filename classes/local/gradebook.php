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

/**
 * Brings participation and correctness of a room into the gradebook.
 *
 * Grades are always worked out from the counts in classpoll_participation. These stay when answers are deleted, so grades can be
 * sent again at any time.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class gradebook {
    /** @var int Item number of the participation grade. */
    public const PARTICIPATION = 0;

    /** @var int Item number of the correctness grade. */
    public const CORRECTNESS = 1;

    /**
     * Constructor.
     *
     * @param \stdClass $poll Record of the classpoll table.
     */
    public function __construct(
        /** @var \stdClass Record of the classpoll table. */
        private readonly \stdClass $poll
    ) {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
    }

    /**
     * Create or update both grade items without touching grades.
     *
     * @param bool $reset Whether to delete all grades.
     * @return bool False if the gradebook refused.
     */
    public function update_items(bool $reset = false): bool {
        $done = true;
        foreach ([self::PARTICIPATION, self::CORRECTNESS] as $item) {
            $done = $this->send($item, null, $reset) && $done;
        }
        return $done;
    }

    /**
     * Send the grades.
     *
     * @param int $userid Student, 0 for all.
     * @return bool False if the gradebook refused, so grades may be missing there.
     */
    public function update_grades(int $userid = 0): bool {
        if ($this->points(self::PARTICIPATION) === 0 && $this->points(self::CORRECTNESS) === 0) {
            return $this->update_items();
        }
        $counts = $this->counts($userid);
        $done = true;
        foreach ([self::PARTICIPATION, self::CORRECTNESS] as $item) {
            $grades = [];
            foreach ($counts as $student => $count) {
                $grades[$student] = (object) ['userid' => $student, 'rawgrade' => $this->grade($item, $count)];
            }
            $done = $this->send($item, $grades) && $done;
        }
        return $done;
    }

    /**
     * Remove both grade items.
     */
    public function delete_items(): void {
        foreach ([self::PARTICIPATION, self::CORRECTNESS] as $item) {
            grade_update('mod/classpoll', $this->poll->course, 'mod', 'classpoll', $this->poll->id, $item, null, ['deleted' => 1]);
        }
    }

    /**
     * Most points of a grade item.
     *
     * @param int $item Item number.
     * @return int 0 if there is no such grade in this room.
     */
    private function points(int $item): int {
        return (int) ($item === self::PARTICIPATION ? $this->poll->grade : $this->poll->grade_correctness);
    }

    /**
     * Grade of a student.
     *
     * @param int $item Item number.
     * @param array $count Keys: attended, total, scored and correct.
     * @return float|null Null if there is nothing to grade yet.
     */
    private function grade(int $item, array $count): ?float {
        [$part, $whole] = $item === self::PARTICIPATION
            ? [$count['attended'], $count['total']]
            : [$count['correct'], $count['scored']];
        return $whole ? $this->points($item) * min(1, $part / $whole) : null;
    }

    /**
     * Counts of the students of the room, and of everybody who took part and has left since.
     *
     * @param int $userid Student, 0 for all.
     * @return array[] User ID => keys attended, total, scored and correct.
     */
    private function counts(int $userid): array {
        global $DB;
        $total = $DB->count_records('classpoll_sessions', ['pollid' => $this->poll->id, 'counted' => 1]);
        $filter = ['pollid' => $this->poll->id] + ($userid ? ['userid' => $userid] : []);
        $rows = $DB->get_records('classpoll_participation', $filter, '', 'userid, attended, scored, correct');
        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row->userid] = [
                'attended' => (int) $row->attended,
                'total' => $total,
                'scored' => (int) $row->scored,
                'correct' => (int) $row->correct,
            ];
        }
        $context = room::from_id((int) $this->poll->id)->context;
        $students = $userid
            ? (is_enrolled($context, $userid, 'mod/classpoll:vote') ? [$userid] : [])
            : array_keys(get_enrolled_users($context, 'mod/classpoll:vote', 0, 'u.id', 'u.id'));
        // Whoever never answered has a participation of zero, not an empty grade.
        return $counts + array_fill_keys($students, ['attended' => 0, 'total' => $total, 'scored' => 0, 'correct' => 0]);
    }

    /**
     * Update a grade item.
     *
     * @param int $item Item number.
     * @param \stdClass[]|null $grades Grades by user ID, null to leave them alone.
     * @param bool $reset Whether to delete all grades.
     * @return bool False if the gradebook refused. A locked item is fine, somebody wanted its grades to stay as they are.
     */
    private function send(int $item, ?array $grades, bool $reset = false): bool {
        $points = $this->points($item);
        $name = $item === self::PARTICIPATION ? 'gradeitem:participation' : 'gradeitem:correctness';
        $details = [
            'itemname' => get_string($name, 'mod_classpoll', $this->poll->name),
            'gradetype' => $points ? GRADE_TYPE_VALUE : GRADE_TYPE_NONE,
        ];
        if ($points) {
            $details += ['grademin' => 0, 'grademax' => $points];
        }
        if ($item === self::PARTICIPATION && isset($this->poll->cmidnumber)) {
            $details['idnumber'] = $this->poll->cmidnumber;
        }
        if ($reset) {
            $details['reset'] = true;
        }
        $result = grade_update(
            'mod/classpoll',
            $this->poll->course,
            'mod',
            'classpoll',
            $this->poll->id,
            $item,
            $grades ?: null,
            $details
        );
        return in_array($result, [GRADE_UPDATE_OK, GRADE_UPDATE_ITEM_LOCKED], true);
    }
}
