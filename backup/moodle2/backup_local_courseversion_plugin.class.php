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
 * Backup of the version-control record of a course.
 *
 * @package   local_courseversion
 * @copyright 2026 LMS Labs
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Adds the course's version-control record, its versions and (with user data) its audit log to course backups.
 *
 * @package   local_courseversion
 */
class backup_local_courseversion_plugin extends backup_local_plugin {
    /**
     * Course-level structure.
     *
     * @return backup_plugin_element
     */
    protected function define_course_plugin_structure() {
        $plugin = $this->get_plugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $plugin->add_child($wrapper);

        $cvcourse = new backup_nested_element('cvcourse', ['id'], [
            'course_code', 'course_name', 'category', 'description', 'createdby', 'timecreated', 'timemodified',
        ]);
        $versions = new backup_nested_element('versions');
        $version = new backup_nested_element('version', ['id'], [
            'version_number', 'release_year', 'status', 'change_summary', 'tas_version', 'validation_date',
            'validation_notes', 'locked', 'lock_reason', 'supersedes_version_id', 'releasedby', 'releasedat',
            'createdby', 'timecreated', 'timemodified',
        ]);
        $astate = new backup_nested_element('astate', ['id'], [
            'has_enrolments', 'has_attempts', 'enrolment_count', 'attempt_count', 'last_attempt_date', 'last_sync',
            'timecreated', 'timemodified',
        ]);
        $auditlog = new backup_nested_element('auditlog');
        $audit = new backup_nested_element('audit', ['id'], [
            'action', 'versionid', 'userid', 'reason', 'details', 'ipaddress', 'timecreated',
        ]);

        $wrapper->add_child($cvcourse);
        $cvcourse->add_child($versions);
        $versions->add_child($version);
        $version->add_child($astate);
        $cvcourse->add_child($auditlog);
        $auditlog->add_child($audit);

        $cvcourse->set_source_table('local_courseversion_courses', ['moodle_course_id' => backup::VAR_COURSEID]);
        $version->set_source_table('local_courseversion_versions', ['courseid' => backup::VAR_PARENTID], 'id ASC');
        $astate->set_source_table('local_courseversion_astate', ['versionid' => backup::VAR_PARENTID]);
        if ($this->get_setting_value('users')) {
            $audit->set_source_table('local_courseversion_audit', ['courseid' => backup::VAR_PARENTID], 'id ASC');
        }

        $cvcourse->annotate_ids('user', 'createdby');
        $version->annotate_ids('user', 'createdby');
        $version->annotate_ids('user', 'releasedby');
        $audit->annotate_ids('user', 'userid');

        return $plugin;
    }
}
