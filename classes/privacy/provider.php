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

namespace local_courseversion\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider for local_courseversion.
 *
 * Personal data is held at system context:
 * - local_courseversion_audit: the user who performed each version-control action.
 * - local_courseversion_courses.createdby: who added a course to version control.
 * - local_courseversion_versions.createdby and releasedby: who created and released a version.
 *
 * Deletion requests anonymise the course and version user ids (set to 0). Audit log
 * entries are retained: the log is the evidence trail for course-change compliance
 * (Standards for RTOs 2025), so deleting or altering entries would destroy records the
 * organisation is required to keep.
 *
 * @package   local_courseversion
 * @copyright 2025 Essay Grader AI
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /** @var array Tables and user id fields anonymised on deletion. */
    const USER_FIELDS = [
        'local_courseversion_courses' => ['createdby'],
        'local_courseversion_versions' => ['createdby', 'releasedby'],
    ];

    /**
     * Describe the personal data stored by this plugin.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(
            'local_courseversion_audit',
            [
                'userid' => 'privacy:metadata:audit_log:userid',
                'action' => 'privacy:metadata:audit_log:action',
                'reason' => 'privacy:metadata:audit_log:reason',
                'ipaddress' => 'privacy:metadata:audit_log:ipaddress',
                'timecreated' => 'privacy:metadata:audit_log:timecreated',
            ],
            'privacy:metadata:audit_log'
        );
        $collection->add_database_table(
            'local_courseversion_courses',
            [
                'createdby' => 'privacy:metadata:courses:createdby',
                'course_code' => 'privacy:metadata:courses:course_code',
                'timecreated' => 'privacy:metadata:courses:timecreated',
            ],
            'privacy:metadata:courses'
        );
        $collection->add_database_table(
            'local_courseversion_versions',
            [
                'createdby' => 'privacy:metadata:versions:createdby',
                'releasedby' => 'privacy:metadata:versions:releasedby',
                'releasedat' => 'privacy:metadata:versions:releasedat',
                'version_number' => 'privacy:metadata:versions:version_number',
                'timecreated' => 'privacy:metadata:versions:timecreated',
            ],
            'privacy:metadata:versions'
        );
        $collection->add_external_location_link(
            'lms_labs_unlock',
            [
                'siteid' => 'privacy:metadata:lms_labs_unlock:siteid',
            ],
            'privacy:metadata:lms_labs_unlock'
        );
        return $collection;
    }

    /**
     * Whether the user has any data in this plugin.
     *
     * @param int $userid
     * @return bool
     */
    protected static function user_has_data(int $userid): bool {
        global $DB;
        if ($DB->record_exists('local_courseversion_audit', ['userid' => $userid])) {
            return true;
        }
        foreach (self::USER_FIELDS as $table => $fields) {
            foreach ($fields as $field) {
                if ($DB->record_exists($table, [$field => $userid])) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Get the contexts holding data for a user.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        if (self::user_has_data($userid)) {
            $contextlist->add_system_context();
        }
        return $contextlist;
    }

    /**
     * Get the users with data in a context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist) {
        if ($userlist->get_context()->contextlevel != CONTEXT_SYSTEM) {
            return;
        }
        $userlist->add_from_sql('userid', 'SELECT userid FROM {local_courseversion_audit}', []);
        foreach (self::USER_FIELDS as $table => $fields) {
            foreach ($fields as $field) {
                $userlist->add_from_sql($field, "SELECT $field FROM {{$table}} WHERE $field > 0", []);
            }
        }
    }

    /**
     * Export the user's audit log entries, courses and versions.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;

        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel != CONTEXT_SYSTEM) {
                continue;
            }
            $writer = writer::with_context($context);

            $entries = [];
            foreach ($DB->get_records('local_courseversion_audit', ['userid' => $userid], 'timecreated ASC') as $record) {
                $entries[] = (object) [
                    'action' => $record->action,
                    'versionid' => $record->versionid,
                    'courseid' => $record->courseid,
                    'reason' => $record->reason,
                    'details' => $record->details,
                    'ipaddress' => $record->ipaddress,
                    'timecreated' => transform::datetime($record->timecreated),
                ];
            }
            if ($entries) {
                $path = [get_string('privacy:path:auditlog', 'local_courseversion')];
                $writer->export_data($path, (object) ['entries' => $entries]);
            }

            $courses = [];
            foreach ($DB->get_records('local_courseversion_courses', ['createdby' => $userid], 'id ASC') as $record) {
                $courses[] = (object) [
                    'course_code' => $record->course_code,
                    'course_name' => $record->course_name,
                    'timecreated' => transform::datetime($record->timecreated),
                ];
            }
            if ($courses) {
                $path = [get_string('privacy:path:courses', 'local_courseversion')];
                $writer->export_data($path, (object) ['courses' => $courses]);
            }

            $versions = [];
            $sql = "SELECT v.*, c.course_code
                      FROM {local_courseversion_versions} v
                 LEFT JOIN {local_courseversion_courses} c ON c.id = v.courseid
                     WHERE v.createdby = :createdby OR v.releasedby = :releasedby
                  ORDER BY v.id ASC";
            foreach ($DB->get_records_sql($sql, ['createdby' => $userid, 'releasedby' => $userid]) as $record) {
                $versions[] = (object) [
                    'course_code' => $record->course_code,
                    'version_number' => $record->version_number,
                    'created' => transform::yesno($record->createdby == $userid),
                    'released' => transform::yesno($record->releasedby == $userid),
                    'releasedat' => $record->releasedat ? transform::datetime($record->releasedat) : '',
                    'timecreated' => transform::datetime($record->timecreated),
                ];
            }
            if ($versions) {
                $path = [get_string('privacy:path:versions', 'local_courseversion')];
                $writer->export_data($path, (object) ['versions' => $versions]);
            }
        }
    }

    /**
     * Anonymises the given users in the course and version records.
     *
     * @param int[]|null $userids null for every user
     */
    protected static function anonymise(?array $userids): void {
        global $DB;
        foreach (self::USER_FIELDS as $table => $fields) {
            foreach ($fields as $field) {
                if ($userids === null) {
                    $DB->set_field_select($table, $field, 0, "$field > 0");
                    continue;
                }
                if (!$userids) {
                    continue;
                }
                [$in, $params] = $DB->get_in_or_equal($userids);
                $DB->set_field_select($table, $field, 0, "$field $in", $params);
            }
        }
    }

    /**
     * Anonymises course and version user ids. Audit log entries are retained (see class docblock).
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        if ($context->contextlevel == CONTEXT_SYSTEM) {
            self::anonymise(null);
        }
    }

    /**
     * Anonymises the user's course and version user ids. Audit log entries are retained.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel == CONTEXT_SYSTEM) {
                self::anonymise([(int)$contextlist->get_user()->id]);
            }
        }
    }

    /**
     * Anonymises the users' course and version user ids. Audit log entries are retained.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        if ($userlist->get_context()->contextlevel == CONTEXT_SYSTEM) {
            self::anonymise(array_map('intval', $userlist->get_userids()));
        }
    }
}
