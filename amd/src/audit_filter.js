// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Applies the audit log course filter as soon as a course is chosen.
 *
 * @module     local_courseversion/audit_filter
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Starts the module.
 */
export const init = () => {
    const form = document.querySelector('[data-region="local_courseversion-audit-filter"]');
    if (!form) {
        return;
    }
    const select = form.querySelector('select[name="courseid"]');
    const apply = form.querySelector('[data-action="apply"]');
    if (apply) {
        apply.classList.add('d-none');
    }
    select.addEventListener('change', () => form.submit());
};
