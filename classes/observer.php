<?php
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
 * Event observers for local_courseversion.
 *
 * Prevents editing of locked courses.
 *
 * @package   local_courseversion
 * @copyright 2025 Essay Grader AI
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseversion;

use local_courseversion\local\lock_guard;

/**
 * Records changes made to locked courses in the audit log.
 *
 * Changes by users without the override capability are stopped before they happen
 * (see lock_guard). These observers record anything that still changed a locked course,
 * for example a change made by a user who may override the lock.
 *
 * @package   local_courseversion
 * @copyright 2025 Essay Grader AI
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * Course settings changed.
     *
     * @param \core\event\course_updated $event
     */
    public static function course_updated(\core\event\course_updated $event) {
        self::record($event->courseid, 'auditlocked_course');
    }

    /**
     * Activity changed.
     *
     * @param \core\event\course_module_updated $event
     */
    public static function course_module_updated(\core\event\course_module_updated $event) {
        self::record($event->courseid, 'auditlocked_cmupdated');
    }

    /**
     * Activity added.
     *
     * @param \core\event\course_module_created $event
     */
    public static function course_module_created(\core\event\course_module_created $event) {
        self::record($event->courseid, 'auditlocked_cmcreated');
    }

    /**
     * Activity deleted.
     *
     * @param \core\event\course_module_deleted $event
     */
    public static function course_module_deleted(\core\event\course_module_deleted $event) {
        self::record($event->courseid, 'auditlocked_cmdeleted');
    }

    /**
     * Writes an audit entry when the course is locked.
     *
     * @param int $moodlecourseid
     * @param string $stringkey Reason string.
     */
    protected static function record($moodlecourseid, string $stringkey): void {
        $lockinfo = lock_guard::get_lock_info((int)$moodlecourseid);
        if (!$lockinfo) {
            return;
        }
        require_once(__DIR__ . '/../lib.php');
        local_courseversion_log_action(
            'locked_change',
            null,
            $lockinfo->cvcourse_id,
            get_string($stringkey, 'local_courseversion'),
            ['moodle_course_id' => (int)$moodlecourseid]
        );
    }

    /**
     * Check if a course is locked via version control.
     *
     * @param int $moodlecourseid The Moodle course ID
     * @return bool True if locked
     */
    public static function is_course_locked($moodlecourseid) {
        return lock_guard::get_lock_info((int)$moodlecourseid) !== null;
    }

    /**
     * Get lock info for a course.
     *
     * @param int $moodlecourseid The Moodle course ID
     * @return object|false Lock info or false if not locked
     */
    public static function get_lock_info($moodlecourseid) {
        return lock_guard::get_lock_info((int)$moodlecourseid) ?? false;
    }
}
