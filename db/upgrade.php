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

/**
 * Upgrade steps of the class poll activity.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the database.
 *
 * @param int $oldversion Version the site upgrades from.
 * @return bool
 */
function xmldb_classpoll_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026122201) {
        $fields = [
            'classpoll' => [
                new xmldb_field('recap', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '2', 'anonymous'),
            ],
            'classpoll_questions' => [
                new xmldb_field('correct', XMLDB_TYPE_TEXT, null, null, null, null, null, 'choices'),
                new xmldb_field('sortorder', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'correct'),
            ],
            'classpoll_sessions' => [
                new xmldb_field('solved', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'revealed'),
            ],
        ];
        foreach ($fields as $tablename => $newfields) {
            $table = new xmldb_table($tablename);
            foreach ($newfields as $field) {
                if (!$dbman->field_exists($table, $field)) {
                    $dbman->add_field($table, $field);
                }
            }
        }
        upgrade_mod_savepoint(true, 2026122201, 'classpoll');
    }

    if ($oldversion < 2026122202) {
        $number = fn(string $name, string $length, string $default, string $previous): xmldb_field =>
            new xmldb_field($name, XMLDB_TYPE_INTEGER, $length, null, XMLDB_NOTNULL, null, $default, $previous);
        $fields = [
            'classpoll' => [
                $number('grade', '10', '0', 'recap'),
                $number('grade_correctness', '10', '0', 'grade'),
                $number('cleanup', '1', '0', 'grade_correctness'),
                $number('cleanupdelay', '10', '2592000', 'cleanup'),
                $number('completionanswers', '10', '0', 'cleanupdelay'),
                $number('timehidden', '10', '0', 'completionanswers'),
            ],
            'classpoll_sessions' => [
                $number('scored', '1', '0', 'counted'),
                $number('timepurged', '10', '0', 'timeended'),
            ],
            'classpoll_participation' => [
                $number('scored', '10', '0', 'attended'),
                $number('correct', '10', '0', 'scored'),
            ],
        ];
        foreach ($fields as $tablename => $newfields) {
            $table = new xmldb_table($tablename);
            foreach ($newfields as $field) {
                if (!$dbman->field_exists($table, $field)) {
                    $dbman->add_field($table, $field);
                }
            }
        }
        upgrade_mod_savepoint(true, 2026122202, 'classpoll');
    }

    return true;
}
