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

use core_user\fields;

/**
 * Participation of the students of a room.
 *
 * Students whose enrolment has ended or is suspended are left out. Their grades stay in the gradebook.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class roster {
    /** @var int Participation in percent below which a student is on the list of low participation, unless chosen otherwise. */
    public const THRESHOLD = 60;

    /** @var int Students on one page. */
    public const PERPAGE = 50;

    /** @var int Number of questions that count towards participation. */
    public readonly int $total;

    /** @var bool Whether any question counts towards correctness. */
    public readonly bool $scored;

    /** @var int[]|null Groups the current user is limited to, null if there is no limit. */
    private readonly ?array $groups;

    /** @var fields Names, and what the current user may see to tell students apart. */
    private readonly fields $fields;

    /**
     * Constructor.
     *
     * @param room $room Room.
     */
    public function __construct(
        /** @var room Room. */
        private readonly room $room
    ) {
        global $DB;
        $this->total = $DB->count_records('classpoll_sessions', ['pollid' => $room->id(), 'counted' => 1]);
        $this->scored = $DB->record_exists('classpoll_sessions', ['pollid' => $room->id(), 'scored' => 1]);
        $this->groups = self::own_groups($room);
        $this->fields = fields::for_identity($room->context)->with_name();
    }

    /**
     * Whether the current user sees only the students of the own groups.
     *
     * @return bool
     */
    public function is_limited(): bool {
        return $this->groups !== null;
    }

    /**
     * Groups whose students the current user may see.
     *
     * Rooms have no group mode of their own, so the one of the course counts, as in its list of participants.
     *
     * @param room $room Room.
     * @return int[]|null Null for all students. An empty list means nobody.
     */
    private static function own_groups(room $room): ?array {
        global $USER;
        $course = $room->cm->get_course();
        $separate = (int) groups_get_course_groupmode($course) === SEPARATEGROUPS;
        if (!$separate || has_capability('moodle/site:accessallgroups', $room->context)) {
            return null;
        }
        return array_keys(groups_get_all_groups($course->id, $USER->id, $course->defaultgroupingid, 'g.*', false, true));
    }

    /**
     * Columns that tell students apart, such as the email address. Depends on the site and on the current user.
     *
     * @return string[] Field => name.
     */
    public function identity(): array {
        $names = [];
        foreach ($this->fields->get_required_fields([fields::PURPOSE_IDENTITY]) as $field) {
            $names[$field] = fields::get_display_name($field);
        }
        return $names;
    }

    /**
     * Number of students and their average participation.
     *
     * @return array Keys: students and percent.
     */
    public function summary(): array {
        global $DB;
        [$from, $params] = $this->from();
        $row = $DB->get_record_sql("SELECT COUNT(u.id) AS students, SUM(COALESCE(p.attended, 0)) AS attended $from", $params);
        $possible = (int) $row->students * $this->total;
        return [
            'students' => (int) $row->students,
            'percent' => $possible ? min(100, (int) round(100 * (int) $row->attended / $possible)) : 0,
        ];
    }

    /**
     * Number of students with low participation.
     *
     * @param int $threshold Percentage. Students exactly at it are not counted.
     * @return int
     */
    public function count_below(int $threshold): int {
        global $DB;
        [$from, $params] = $this->from($threshold);
        return $DB->count_records_sql("SELECT COUNT(u.id) $from", $params);
    }

    /**
     * Students, those with the lowest participation first.
     *
     * @param int|null $threshold Only students below this percentage, null for all.
     * @param int $page Page, starting at 0.
     * @param int $perpage Students on one page, 0 for no limit.
     * @return \Generator Yields arrays with userid, name, identity (values in the order of {@see self::identity()}), attended,
     *     total, percent, scored, correct and correctpercent, which is null without scored answers.
     */
    public function students(?int $threshold = null, int $page = 0, int $perpage = 0): \Generator {
        global $DB;
        // Every call names its joins differently, so columns and joins must come from the same one.
        $fieldsql = $this->fields->get_sql('u', true, '', '', false);
        [$from, $params] = $this->from($threshold, $fieldsql->joins);
        $params += $fieldsql->params;
        $sql = "SELECT u.id, {$fieldsql->selects}, COALESCE(p.attended, 0) AS clpattended, COALESCE(p.scored, 0) AS clpscored,
                       COALESCE(p.correct, 0) AS clpcorrect
                $from
              ORDER BY clpattended, u.lastname, u.firstname, u.id";
        $fullnames = has_capability('moodle/site:viewfullnames', $this->room->context);
        $identity = array_keys($this->identity());
        $rows = $DB->get_recordset_sql($sql, $params, $page * $perpage, $perpage);
        foreach ($rows as $row) {
            $attended = (int) $row->clpattended;
            $scored = (int) $row->clpscored;
            $correct = (int) $row->clpcorrect;
            yield [
                'userid' => (int) $row->id,
                'name' => fullname($row, $fullnames),
                'identity' => array_map(fn(string $field): string => (string) $row->$field, $identity),
                'attended' => $attended,
                'total' => $this->total,
                'percent' => $this->total ? min(100, (int) round(100 * $attended / $this->total)) : 0,
                'scored' => $scored,
                'correct' => $correct,
                'correctpercent' => $scored ? (int) round(100 * $correct / $scored) : null,
            ];
        }
        $rows->close();
    }

    /**
     * Whether a number of answered questions is below a percentage. The exact share decides, not the rounded one.
     *
     * @param int $attended Number of answered questions.
     * @param int $threshold Percentage.
     * @return bool
     */
    public function is_low(int $attended, int $threshold): bool {
        return $attended < $this->needed($threshold);
    }

    /**
     * Fewest answered questions that reach a percentage.
     *
     * @param int $threshold Percentage.
     * @return int
     */
    private function needed(int $threshold): int {
        return intdiv($threshold * $this->total + 99, 100);
    }

    /**
     * The part of the queries that finds students and their participation.
     *
     * @param int|null $threshold Only students below this percentage, null for all.
     * @param string $joins More joins, for custom profile fields.
     * @return array SQL that starts with FROM, and its parameters.
     */
    private function from(?int $threshold = null, string $joins = ''): array {
        [$enrolled, $params] = get_enrolled_sql($this->room->context, 'mod/classpoll:vote', $this->groups ?? 0, true);
        $params['clppollid'] = $this->room->id();
        // Moodle takes an empty list of groups for no limit.
        $where = $this->groups === [] ? 'WHERE 1 = 0' : 'WHERE 1 = 1';
        if ($threshold !== null) {
            $where .= ' AND COALESCE(p.attended, 0) < :clpneeded';
            $params['clpneeded'] = $this->needed($threshold);
        }
        $sql = "FROM ($enrolled) e
                JOIN {user} u ON u.id = e.id
           LEFT JOIN {classpoll_participation} p ON p.pollid = :clppollid AND p.userid = u.id
                $joins
                $where";
        return [$sql, $params];
    }
}
