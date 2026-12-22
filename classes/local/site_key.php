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
 * Signs texts with a random key that never leaves the site.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class site_key {
    /**
     * Signature of a text.
     *
     * @param string $text Text. Start it with what it is for, so a signature cannot be used for something else.
     * @return string 64 hexadecimal digits.
     */
    public static function sign(string $text): string {
        $secret = get_config('mod_classpoll', 'ticketsecret');
        if (!$secret) {
            $secret = bin2hex(random_bytes(32));
            set_config('ticketsecret', $secret, 'mod_classpoll');
        }
        return hash_hmac('sha256', $text, $secret);
    }
}
