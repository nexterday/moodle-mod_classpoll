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
 * Finds out which entries of a word cloud mean the same.
 *
 * The rules are simple on purpose. A plural is only recognised if somebody also entered the singular, so a wrong rule can join two
 * words but never invents one.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class word_normaliser {
    /** @var int Shortest word that can be a plural, in characters. */
    private const MINPLURAL = 4;

    /** @var string[] Language => words that say nothing on their own. */
    private const STOPWORDS = [
        'de' => 'der die das den dem des ein eine einer eines einem einen und oder aber als am an auf aus bei bis durch für im in
            ins mit nach ob um von vom vor zu zum zur ist sind war es er sie wir ich du ihr man sich dass wenn wie auch so sehr',
        'en' => 'a an the and or but as at by for from in into of on onto to with is are was were be been it its this that these
            those he she we they i you my your our their so than then there very',
        'es' => 'el la los las un una unos unas y e o u pero como a al ante con de del desde en entre hasta para por según sobre es
            son era ser lo le les se su sus mi tu yo él ella nosotros ellos que muy',
        'fr' => 'le la les un une des du de et ou mais à au aux avec chez dans en par pour sur sous vers est sont être ce cet cette
            ces il elle on nous vous ils elles je tu se sa son ses que qui très',
        'it' => 'il lo la i gli le un uno una e ed o ma a al allo alla ai agli alle con da dal dalla di del della dei delle in nel
            nella per su sul sulla tra fra è sono essere che si io tu lui lei noi voi loro molto',
        'pt' => 'o a os as um uma uns umas e ou mas ao aos à às com de do da dos das em no na nos nas para por pelo pela é são ser
            que se eu tu ele ela nós eles elas seu sua muito',
    ];

    /** @var array[] Language => endings of plurals, each with the endings the singular can have. */
    private const PLURALS = [
        'de' => ['en' => ['', 'e'], 'n' => [''], 'e' => [''], 's' => ['']],
        'en' => ['ies' => ['y'], 'es' => ['', 'is', 'e'], 's' => ['']],
        'es' => ['ces' => ['z'], 'es' => [''], 's' => ['']],
        'fr' => ['aux' => ['al', 'au'], 'x' => [''], 's' => ['']],
        'it' => ['i' => ['o', 'e'], 'e' => ['a']],
        'pt' => ['ões' => ['ão'], 'es' => [''], 's' => ['']],
    ];

    /** @var string Short name of the language. */
    private readonly string $language;

    /** @var int[] Stop words as keys. */
    private readonly array $stopwords;

    /**
     * Constructor.
     *
     * @param string $language Language of the course, for example de or de_ch. Without rules for it only capital letters and
     *     punctuation are ignored.
     */
    public function __construct(string $language) {
        $this->language = explode('_', $language)[0];
        $this->stopwords = array_flip(preg_split('/\s+/', self::STOPWORDS[$this->language] ?? '', -1, PREG_SPLIT_NO_EMPTY));
    }

    /**
     * Remove punctuation around an entry.
     *
     * @param string $text Entry.
     * @return string The entry itself if it has nothing else. Signs that belong to a word stay, as in C++ or C#.
     */
    public static function tidy(string $text): string {
        $edge = '\s.,;:!?…"\'\x{60}´’‘“”„«»‹›()\[\]{}*_-';
        $tidy = preg_replace('/^[¿¡' . $edge . ']+|[' . $edge . ']+$/u', '', $text);
        return $tidy === '' ? $text : $tidy;
    }

    /**
     * What two entries have in common if they mean the same.
     *
     * @param string $text Entry.
     * @return string In small letters and without stop words at the beginning, empty if there are only stop words.
     */
    public function key(string $text): string {
        $text = self::tidy($text);
        $small = \core_text::strtolower($text);
        // A single word in capitals is an abbreviation or a letter, such as IT or vitamin A.
        if (!str_contains($text, ' ') && $text !== $small && $text === \core_text::strtoupper($text)) {
            return $small;
        }
        $words = explode(' ', $small);
        while ($words && isset($this->stopwords[$words[0]])) {
            array_shift($words);
        }
        return implode(' ', $words);
    }

    /**
     * Join plurals with their singulars.
     *
     * @param string[] $keys Keys of all entries.
     * @return string[] Plural => singular, only for entries that have both.
     */
    public function plurals(array $keys): array {
        $known = array_flip($keys);
        $found = [];
        foreach ($keys as $key) {
            foreach ($this->singulars((string) $key) as $singular) {
                if (isset($known[$singular])) {
                    $found[$key] = $singular;
                    break;
                }
            }
        }
        return $found;
    }

    /**
     * What the singular of a word could be.
     *
     * @param string $word Word in small letters.
     * @return string[] Always shorter than the word or different in its ending only.
     */
    private function singulars(string $word): array {
        if (\core_text::strlen($word) < self::MINPLURAL || preg_match('/(ss|us|is)$/', $word)) {
            return [];
        }
        $singulars = [];
        foreach (self::PLURALS[$this->language] ?? [] as $ending => $replacements) {
            if (str_ends_with($word, $ending)) {
                $stem = substr($word, 0, -strlen($ending));
                $singulars = [...$singulars, ...array_map(fn(string $new): string => $stem . $new, $replacements)];
            }
        }
        return $singulars;
    }
}
