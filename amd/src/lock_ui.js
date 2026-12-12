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
 * Hides the editing controls of a locked course.
 *
 * The lock itself is enforced on the server; this module only removes controls that
 * would fail, and explains why when a structural form is submitted.
 *
 * @module     local_courseversion/lock_ui
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Notification from 'core/notification';

/** Controls that change the course structure. */
const SELECTORS = [
    '.editing .activity-actions',
    '.editing .section-actions',
    '.editing [data-action="cmDuplicate"]',
    '.editing [data-action="cmDelete"]',
    '.editing [data-action="sectionDelete"]',
    '.editing .activity-item .actions',
    '.editing .section .actions',
    '.editing #changenumsections',
    '.editing .add-activity-or-resource',
    '.editing .activity-add',
    '.editing .section-add-menus',
    '.editing .activity-moveicon',
    '.editing .section-moveicon',
    '.course-content a.quickeditlink',
    '.course-content .quickediticon',
    '.course-content a[data-inplaceeditablelink="1"]',
    '.course-content .editsection',
    '.section-modchooser',
].join(', ');

/** Forms that post to structural pages. */
const FORMACTIONS = ['/course/mod.php', '/course/modedit.php', '/course/editsection.php'];

/**
 * Hides every structural control currently on the page.
 */
const hideControls = () => {
    document.querySelectorAll(SELECTORS).forEach((element) => {
        element.style.setProperty('display', 'none', 'important');
    });
};

/**
 * Starts the module.
 *
 * @param {string} message The "course is locked" message.
 */
export const init = (message) => {
    document.body.classList.add('local-courseversion-locked');
    hideControls();

    // The course editor re-renders sections and activities; hide new controls too.
    const content = document.querySelector('.course-content') || document.body;
    new MutationObserver(hideControls).observe(content, {childList: true, subtree: true});

    document.addEventListener('submit', (e) => {
        const action = e.target.getAttribute('action') || '';
        if (FORMACTIONS.some((page) => action.includes(page))) {
            e.preventDefault();
            Notification.alert('', message);
        }
    }, true);
};
