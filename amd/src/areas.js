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
 * Marks correct areas in a picture. The number fields are what is saved, the frames in the picture only show them.
 *
 * @module     mod_classpoll/areas
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** Smallest side of an area drawn with the mouse, in percent. Anything less was a click. */
const MINSIDE = 1;

/** Names of the fields: position from the left and the top, width and height. */
const FIELDS = ['x', 'y', 'w', 'h'];

class Areas {
    /**
     * Constructor.
     *
     * @param {HTMLElement} root Root of the template.
     */
    constructor(root) {
        this.root = root;
        this.list = root.querySelector('[data-region="areas"]');
        this.canvas = root.querySelector('[data-region="canvas"]');
        this.start = null;
        this.drawn = null;
        root.addEventListener('click', (e) => this.click(e.target.closest('[data-action]')));
        this.list.addEventListener('input', () => this.show());
        this.canvas?.addEventListener('pointerdown', (e) => this.begin(e));
        this.canvas?.addEventListener('pointermove', (e) => this.drag(e));
        ['pointerup', 'pointercancel'].forEach((name) => this.canvas?.addEventListener(name, () => this.end()));
        this.show();
    }

    /**
     * Rows with the fields of an area.
     *
     * @returns {HTMLElement[]}
     */
    rows() {
        return [...this.list.querySelectorAll('[data-region="area"]')];
    }

    /**
     * Handle a click on a button.
     *
     * @param {HTMLElement|null} button Button.
     */
    click(button) {
        if (button?.dataset.action === 'add') {
            this.add()?.querySelector('input').focus();
        } else if (button?.dataset.action === 'remove') {
            button.closest('[data-region="area"]').remove();
            this.root.querySelector('[data-action="add"]').disabled = false;
            this.root.querySelector('[data-action="add"]').focus();
        }
        this.show();
    }

    /**
     * Add an area.
     *
     * @returns {HTMLElement|null} Its row, null if there are enough.
     */
    add() {
        if (this.rows().length >= Number(this.root.dataset.max)) {
            return null;
        }
        const template = this.root.querySelector('[data-region="new"]');
        this.list.append(template.content.cloneNode(true));
        return this.rows().at(-1);
    }

    /**
     * Where the pointer is.
     *
     * @param {PointerEvent} e Event.
     * @returns {Number[]} Percentages from the left and the top.
     */
    position(e) {
        const box = this.canvas.getBoundingClientRect();
        const share = (value, size) => Math.min(100, Math.max(0, 100 * value / size));
        return [share(e.clientX - box.left, box.width), share(e.clientY - box.top, box.height)];
    }

    /**
     * Start to draw.
     *
     * @param {PointerEvent} e Event.
     */
    begin(e) {
        if (e.button === 0) {
            e.preventDefault();
            this.start = this.position(e);
            this.canvas.setPointerCapture(e.pointerId);
        }
    }

    /**
     * Change the size of the area that is being drawn.
     *
     * @param {PointerEvent} e Event.
     */
    drag(e) {
        if (!this.start) {
            return;
        }
        const [left, top] = this.start;
        const [x, y] = this.position(e);
        const values = [Math.min(left, x), Math.min(top, y), Math.abs(x - left), Math.abs(y - top)];
        if (!this.drawn && Math.min(values[2], values[3]) >= MINSIDE) {
            this.drawn = this.add();
        }
        if (this.drawn) {
            this.drawn.querySelectorAll('input').forEach((input, i) => {
                input.value = Math.max(i < 2 ? 0 : MINSIDE, values[i]).toFixed(1);
            });
            this.show();
        }
    }

    /**
     * Finish the area.
     */
    end() {
        this.start = null;
        this.drawn = null;
    }

    /**
     * Draw the frames and number the rows.
     */
    show() {
        const rows = this.rows();
        this.root.querySelector('[data-action="add"]').disabled = rows.length >= Number(this.root.dataset.max);
        this.canvas?.querySelectorAll('.clp-area').forEach((frame) => frame.remove());
        rows.forEach((row, i) => {
            row.querySelector('[data-region="number"]').textContent = i + 1;
            const [left, top, width, height] = FIELDS.map((name) => `${Number(row.querySelector(`[name="${name}[]"]`).value)}%`);
            const frame = document.createElement('span');
            frame.className = 'clp-area';
            Object.assign(frame.style, {left, top, width, height});
            frame.textContent = i + 1;
            this.canvas?.append(frame);
        });
    }
}

/**
 * Start the page.
 *
 * @param {String} id ID of the root element.
 */
export const init = (id) => {
    new Areas(document.getElementById(id));
};
