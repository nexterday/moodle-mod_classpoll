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
 * Heat map of the places students marked in a picture.
 *
 * @module     mod_classpoll/heatmap
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** Width of the map in its own pixels. The browser stretches it, which also makes it smooth. */
const WIDTH = 240;

/** How far an answer spreads, as a share of the longer side. */
const SPREAD = 0.025;

/** Places are given in thousandths of the picture. */
const SCALE = 1000;

/** Colours from few to many answers: red, green, blue and opacity. They get lighter, so they work for colour-blind people. */
const COLOURS = [
    [60, 15, 110, 0],
    [120, 28, 109, 0.6],
    [207, 68, 70, 0.75],
    [251, 155, 6, 0.85],
    [252, 255, 164, 0.95],
];

/**
 * Colour of a density.
 *
 * @param {Number} share Density from 0 to 1.
 * @returns {Number[]}
 */
const colour = (share) => {
    const position = share * (COLOURS.length - 1);
    const index = Math.min(Math.floor(position), COLOURS.length - 2);
    return COLOURS[index].map((from, i) => from + (COLOURS[index + 1][i] - from) * (position - index));
};

/**
 * Draw the map.
 *
 * @param {HTMLCanvasElement} canvas Canvas that covers the picture.
 * @param {Object[]} spots Places, each with x, y and count.
 * @param {Number} ratio Height of the picture divided by its width.
 */
export const draw = (canvas, spots, ratio) => {
    const width = canvas.width = WIDTH;
    const height = canvas.height = Math.max(1, Math.round(WIDTH * ratio));
    if (!spots.length) {
        return;
    }
    const spread = SPREAD * Math.max(width, height);
    const reach = Math.ceil(3 * spread);
    const density = new Float32Array(width * height);
    spots.forEach(({x, y, count}) => {
        const left = x * width / SCALE;
        const top = y * height / SCALE;
        for (let row = Math.max(0, Math.floor(top - reach)); row < Math.min(height, top + reach); row++) {
            for (let column = Math.max(0, Math.floor(left - reach)); column < Math.min(width, left + reach); column++) {
                const distance = (column + 0.5 - left) ** 2 + (row + 0.5 - top) ** 2;
                density[row * width + column] += count * Math.exp(-distance / (2 * spread ** 2));
            }
        }
    });
    const most = density.reduce((a, b) => Math.max(a, b), 0);
    const context = canvas.getContext('2d');
    const image = context.createImageData(width, height);
    density.forEach((value, i) => {
        const [red, green, blue, opacity] = colour(value / most);
        image.data.set([red, green, blue, opacity * 255], i * 4);
    });
    context.putImageData(image, 0, 0);
};
