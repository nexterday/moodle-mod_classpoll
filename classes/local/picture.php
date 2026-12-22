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
 * Pictures of questions.
 *
 * A picture is made smaller when it is saved, because a whole class loads it at the same moment. This also removes hidden data
 * such as the place where a photo was taken. Its address is signed and only sent to people who may see the question, so prepared
 * questions stay secret, and visitors and the Moodle App need no login to load it.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class picture {
    /** @var string File area. The item ID is the question. */
    public const FILEAREA = 'picture';

    /** @var string[] Types of files that can be used. */
    public const TYPES = ['.png', '.jpg', '.jpeg'];

    /** @var int Longest description, in characters. */
    public const MAXTEXT = 255;

    /** @var int Longest side of a saved picture, in pixels. */
    private const MAXSIDE = 1600;

    /** @var int Largest picture that can be uploaded, in pixels. Larger ones need more memory than most servers allow. */
    private const MAXPIXELS = 40000000;

    /** @var int Quality of JPEG files. */
    private const QUALITY = 85;

    /** @var int An address is valid for one to two times this long, in seconds. */
    private const PERIOD = 6 * HOURSECS;

    /** @var int[] Orientation in the data of a photo => degrees to turn it, counterclockwise. */
    private const TURNS = [3 => 180, 6 => 270, 8 => 90];

    /**
     * Picture of a question.
     *
     * @param \context $context Context of the room.
     * @param int $questionid Question.
     * @return \stored_file|null Null if it has none.
     */
    public static function file(\context $context, int $questionid): ?\stored_file {
        $files = get_file_storage()->get_area_files(
            $context->id,
            'mod_classpoll',
            self::FILEAREA,
            $questionid,
            'id',
            false
        );
        return $files ? reset($files) : null;
    }

    /**
     * Save the picture of a question.
     *
     * @param \context $context Context of the room.
     * @param int $questionid Question.
     * @param \stored_file $source Uploaded file, or the picture of another version of the question.
     */
    public static function save(\context $context, int $questionid, \stored_file $source): void {
        $old = self::file($context, $questionid);
        if ($old && $old->get_id() === $source->get_id()) {
            return;
        }
        $ours = $source->get_component() === 'mod_classpoll' && $source->get_filearea() === self::FILEAREA;
        [$content, $type] = $ours
            ? [$source->get_content(), pathinfo($source->get_filename(), PATHINFO_EXTENSION)]
            : self::shrink($source->get_content());
        self::delete($context, $questionid);
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_classpoll',
            'filearea' => self::FILEAREA,
            'itemid' => $questionid,
            'filepath' => '/',
            'filename' => 'picture.' . $type,
        ], $content);
    }

    /**
     * Delete the picture of a question.
     *
     * @param \context $context Context of the room.
     * @param int $questionid Question.
     */
    public static function delete(\context $context, int $questionid): void {
        get_file_storage()->delete_area_files($context->id, 'mod_classpoll', self::FILEAREA, $questionid);
    }

    /**
     * Whether a file can be used as a picture.
     *
     * @param \stored_file $file Uploaded file.
     * @return bool
     */
    public static function is_usable(\stored_file $file): bool {
        $info = @getimagesizefromstring($file->get_content());
        return $info
            && in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)
            && $info[0] * $info[1] <= self::MAXPIXELS;
    }

    /**
     * Picture of a question as the screens need it.
     *
     * @param question $question Question.
     * @param int $pollid Its room.
     * @return string[] Keys: picture, the address, and picturetext, the description. Both are empty if there is no picture.
     */
    public static function describe(question $question, int $pollid): array {
        $file = $question->qtype === 'picture' ? self::file(room::from_id($pollid)->context, $question->id) : null;
        return $file
            ? ['picture' => self::url($file), 'picturetext' => $question->picturetext]
            : ['picture' => '', 'picturetext' => ''];
    }

    /**
     * Address of a picture. Send it only to people who may see the question.
     *
     * @param \stored_file $file Picture.
     * @return string
     */
    public static function url(\stored_file $file): string {
        // The end moves in large steps, so the address stays the same for hours and browsers can keep the picture.
        $now = \core\di::get(\core\clock::class)->time();
        $expires = (intdiv($now, self::PERIOD) + 2) * self::PERIOD;
        return \moodle_url::make_pluginfile_url(
            $file->get_contextid(),
            'mod_classpoll',
            self::FILEAREA,
            $file->get_itemid(),
            '/' . $expires . '-' . self::sign($file, $expires) . '/',
            $file->get_filename()
        )->out(false);
    }

    /**
     * The picture an address leads to.
     *
     * @param \context $context Context of the room.
     * @param string[] $args Question, end of validity with signature, and file name.
     * @return \stored_file|null Null if the address is wrong or no longer valid.
     */
    public static function from_url(\context $context, array $args): ?\stored_file {
        if (count($args) !== 3 || !preg_match('/^(\d{1,12})-([0-9a-f]{64})$/', $args[1], $parts)) {
            return null;
        }
        $file = self::file($context, (int) $args[0]);
        $expires = (int) $parts[1];
        $valid = $file
            && $file->get_filename() === $args[2]
            && $expires >= \core\di::get(\core\clock::class)->time()
            && hash_equals(self::sign($file, $expires), $parts[2]);
        return $valid ? $file : null;
    }

    /**
     * Signature of an address.
     *
     * @param \stored_file $file Picture.
     * @param int $expires When the address stops working.
     * @return string
     */
    private static function sign(\stored_file $file, int $expires): string {
        return site_key::sign("picture:{$file->get_contextid()}:{$file->get_itemid()}:{$file->get_contenthash()}:$expires");
    }

    /**
     * Turn a photo upright and make it small enough for phones.
     *
     * @param string $content Content of the uploaded file.
     * @return string[] Content and file extension.
     * @throws \moodle_exception If it cannot be read.
     */
    private static function shrink(string $content): array {
        raise_memory_limit(MEMORY_EXTRA);
        $image = @imagecreatefromstring($content);
        if (!$image) {
            throw new \moodle_exception('error:picture', 'mod_classpoll');
        }
        $scale = min(1, self::MAXSIDE / max(imagesx($image), imagesy($image)));
        $width = max(1, (int) round(imagesx($image) * $scale));
        $height = max(1, (int) round(imagesy($image) * $scale));
        $small = imagecreatetruecolor($width, $height);
        // Transparent parts become white, or black drawings would vanish on a dark projector.
        imagefill($small, 0, 0, imagecolorallocate($small, 255, 255, 255));
        imagecopyresampled($small, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));
        $turn = self::TURNS[self::orientation($content)] ?? 0;
        if ($turn) {
            $small = imagerotate($small, $turn, 0);
        }
        $jpeg = self::encode(fn(): bool => imagejpeg($small, null, self::QUALITY));
        $png = self::encode(fn(): bool => imagepng($small, null, 9));
        // Drawings are smaller and sharper as PNG, photos much smaller as JPEG.
        return strlen($png) <= strlen($jpeg) ? [$png, 'png'] : [$jpeg, 'jpg'];
    }

    /**
     * How a camera was held.
     *
     * @param string $content Content of a file.
     * @return int Value of the Exif field, 1 if it is unknown.
     */
    private static function orientation(string $content): int {
        if (!function_exists('exif_read_data') || !str_starts_with($content, "\xFF\xD8")) {
            return 1;
        }
        $stream = fopen('php://temp', 'r+b');
        fwrite($stream, $content);
        rewind($stream);
        $data = @exif_read_data($stream);
        fclose($stream);
        return (int) ($data['Orientation'] ?? 1);
    }

    /**
     * Catch the output of an image function.
     *
     * @param callable $write Writes the image.
     * @return string
     */
    private static function encode(callable $write): string {
        ob_start();
        $write();
        return (string) ob_get_clean();
    }
}
