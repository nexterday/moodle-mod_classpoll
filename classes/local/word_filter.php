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
 * Finds offensive words, so they do not appear on the projector.
 *
 * Whole words are compared, or the word "Scunthorpe" would be blocked. Words that are harmless in another common language and
 * terms of anatomy are not in the list. Administrators can add words.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class word_filter {
    /** @var string Words in several languages, simplified as in {@see self::simplify()}. A star stands for any ending. */
    private const WORDS = 'fuck* motherfuck* shit shits shitty bullshit bitch* cunt cunts wanker* asshole* arsehole* dickhead*
        bastard bastards slut sluts whore* faggot* nigger* nigga* twat twats
        scheisse* scheiss* arschloch* arschlocher fotze* wichser* hurensohn* hure huren nutte nutten missgeburt* schlampe* fick
        ficken ficker gefickt spast spasti spasten
        merde* putain* salope* connard* connasse* encule* enfoire* batard* pute putes ntm
        puta putas puto putos mierda* cabron* gilipollas pendejo* maricon* hijoputa*
        cazzo cazzi stronz* vaffanculo puttan* merda* minchia coglion*
        caralho* foda foder fodase buceta* viado* porra';

    /** @var string[] Signs that are used in place of letters. */
    private const DISGUISES = [
        '0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't', '@' => 'a', '$' => 's', '!' => 'i', '€' => 'e',
    ];

    /** @var string|null Pattern that finds a blocked word, null if the filter is off. */
    private readonly ?string $pattern;

    /**
     * Constructor.
     */
    public function __construct() {
        if (!features::is_allowed(features::FILTER)) {
            $this->pattern = null;
            return;
        }
        $added = preg_split('/[\n,;]+/', (string) get_config('mod_classpoll', 'blockedwords'));
        $patterns = [];
        foreach ([...preg_split('/\s+/', self::WORDS), ...$added] as $word) {
            $simple = self::simplify(rtrim(trim($word), '*'));
            if ($simple !== '') {
                $patterns[] = preg_quote($simple, '/') . (str_ends_with(trim($word), '*') ? '[^ ]*' : '');
            }
        }
        $this->pattern = '/(^| )(' . implode('|', $patterns) . ')( |$)/u';
    }

    /**
     * Whether a text contains a blocked word.
     *
     * @param string $text Text typed by a student.
     * @return bool
     */
    public function blocks(string $text): bool {
        if ($this->pattern === null) {
            return false;
        }
        $plain = self::simplify($text);
        $undisguised = self::simplify(strtr(word_normaliser::tidy($text), self::DISGUISES));
        // Repeated letters: fuuuck. Two of a kind are normal.
        $variants = [$plain, $undisguised, preg_replace('/(.)\1{2,}/u', '$1', $undisguised)];
        // Single letters: f u c k.
        $joined = fn(array $parts): string => str_replace(' ', '', $parts[0]);
        $variants[] = preg_replace_callback('/(?<![^ ])[^ ]( [^ ]){2,}(?![^ ])/u', $joined, $undisguised);
        foreach ($variants as $variant) {
            if (preg_match($this->pattern, $variant)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Bring a text into a form that can be compared.
     *
     * @param string $text Text.
     * @return string Small letters without accents, words separated by single spaces.
     */
    private static function simplify(string $text): string {
        $text = str_replace('ß', 'ss', \core_text::strtolower($text));
        $text = \Normalizer::normalize($text, \Normalizer::FORM_KD) ?: $text;
        $text = preg_replace('/\p{Mn}+/u', '', $text);
        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text));
    }
}
