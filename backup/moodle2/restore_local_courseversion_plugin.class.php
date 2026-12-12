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
 * Restore of the version-control record of a course.
 *
 * @package   local_courseversion
 * @copyright 2026 LMS Labs
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Restores the course's version-control record, versions and audit log.
 *
 * The restored record is linked to the new course. Course codes are unique, so when the
 * code is already used on this site (for example when a course is duplicated) the course
 * id is added to the code. A course that already has a version-control record keeps it
 * and nothing is restored into it.
 *
 * @package   local_courseversion
 */
class restore_local_courseversion_plugin extends restore_local_plugin {
    /** @var int|null New version-control course id, or null when nothing is restored. */
    protected $cvcourseid = null;

    /** @var array New version id => old superseded version id. */
    protected $supersedes = [];

    /**
     * Course-level paths.
     *
     * @return restore_path_element[]
     */
    protected function define_course_plugin_structure() {
        $paths = [
            new restore_path_element('local_courseversion_cvcourse', $this->get_pathfor('/cvcourse')),
            new restore_path_element('local_courseversion_version', $this->get_pathfor('/cvcourse/versions/version')),
            new restore_path_element('local_courseversion_astate', $this->get_pathfor('/cvcourse/versions/version/astate')),
        ];
        if ($this->get_setting_value('users')) {
            $paths[] = new restore_path_element('local_courseversion_audit', $this->get_pathfor('/cvcourse/auditlog/audit'));
        }
        return $paths;
    }

    /**
     * Maps a user id from the backup, keeping it on the same site and using 0 when unknown.
     *
     * @param mixed $olduserid
     * @return int|null
     */
    protected function map_user($olduserid) {
        if ($olduserid === null || $olduserid === '') {
            return null;
        }
        $newid = $this->get_mappingid('user', $olduserid);
        if ($newid) {
            return (int)$newid;
        }
        return $this->task->is_samesite() ? (int)$olduserid : 0;
    }

    /**
     * Restores the version-control course record.
     *
     * @param array $data
     */
    public function process_local_courseversion_cvcourse($data) {
        global $DB;
        $data = (object)$data;
        $courseid = $this->task->get_courseid();

        if ($DB->record_exists('local_courseversion_courses', ['moodle_course_id' => $courseid])) {
            $this->cvcourseid = null;
            return;
        }
        $code = $data->course_code;
        if ($DB->record_exists('local_courseversion_courses', ['course_code' => $code])) {
            $suffix = '-' . $courseid;
            $code = core_text::substr($code, 0, 50 - core_text::strlen($suffix)) . $suffix;
            if ($DB->record_exists('local_courseversion_courses', ['course_code' => $code])) {
                $this->cvcourseid = null;
                return;
            }
        }
        $record = (object)[
            'course_code' => $code,
            'course_name' => $data->course_name,
            'category' => $data->category,
            'description' => $data->description,
            'moodle_course_id' => $courseid,
            'createdby' => (int)$this->map_user($data->createdby),
            'timecreated' => $data->timecreated,
            'timemodified' => time(),
        ];
        $this->cvcourseid = $DB->insert_record('local_courseversion_courses', $record);
        $this->set_mapping('local_courseversion_cvcourse', $data->id, $this->cvcourseid);
    }

    /**
     * Restores a version.
     *
     * @param array $data
     */
    public function process_local_courseversion_version($data) {
        global $DB;
        if (!$this->cvcourseid) {
            return;
        }
        $data = (object)$data;
        $oldid = $data->id;
        unset($data->id);
        $data->courseid = $this->cvcourseid;
        $data->createdby = (int)$this->map_user($data->createdby);
        $data->releasedby = $this->map_user($data->releasedby);
        $oldsupersedes = $data->supersedes_version_id ?? null;
        $data->supersedes_version_id = null;
        $newid = $DB->insert_record('local_courseversion_versions', $data);
        if ($oldsupersedes) {
            $this->supersedes[$newid] = $oldsupersedes;
        }
        $this->set_mapping('local_courseversion_version', $oldid, $newid);
    }

    /**
     * Restores a version's assessment state.
     *
     * @param array $data
     */
    public function process_local_courseversion_astate($data) {
        global $DB;
        if (!$this->cvcourseid) {
            return;
        }
        $data = (object)$data;
        $versionid = $this->get_new_parentid('local_courseversion_version');
        if (!$versionid) {
            return;
        }
        unset($data->id);
        $data->versionid = $versionid;
        $DB->insert_record('local_courseversion_astate', $data);
    }

    /**
     * Restores an audit log entry.
     *
     * @param array $data
     */
    public function process_local_courseversion_audit($data) {
        global $DB;
        if (!$this->cvcourseid) {
            return;
        }
        $data = (object)$data;
        unset($data->id);
        $data->courseid = $this->cvcourseid;
        $versionid = $data->versionid ? $this->get_mappingid('local_courseversion_version', $data->versionid) : null;
        $data->versionid = $versionid ?: null;
        $data->userid = (int)$this->map_user($data->userid);
        $DB->insert_record('local_courseversion_audit', $data);
    }

    /**
     * Links superseded versions and records the restore in the audit log.
     */
    public function after_restore_course() {
        global $DB, $USER;
        if (!$this->cvcourseid) {
            return;
        }
        // Link superseded versions now that every version exists.
        foreach ($this->supersedes as $newid => $oldsupersedes) {
            $mapped = $this->get_mappingid('local_courseversion_version', $oldsupersedes);
            if ($mapped) {
                $DB->set_field('local_courseversion_versions', 'supersedes_version_id', $mapped, ['id' => $newid]);
            }
        }
        $DB->insert_record('local_courseversion_audit', (object)[
            'action' => 'restore',
            'versionid' => null,
            'courseid' => $this->cvcourseid,
            'userid' => (int)$USER->id,
            'reason' => get_string('auditrestored', 'local_courseversion'),
            'details' => json_encode(['moodle_course_id' => (int)$this->task->get_courseid()]),
            'ipaddress' => getremoteaddr(),
            'timecreated' => time(),
        ]);
    }
}
