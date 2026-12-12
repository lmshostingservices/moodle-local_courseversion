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
 * Course Version Control - Add/Edit Version
 *
 * @package   local_courseversion
 * @copyright 2025 Essay Grader AI
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use local_courseversion\output\page;

$id = optional_param('id', 0, PARAM_INT);
$courseid = optional_param('courseid', 0, PARAM_INT);

require_login();
$context = context_system::instance();
require_capability('local/courseversion:create', $context);

$existing = $id ? $DB->get_record('local_courseversion_versions', ['id' => $id], '*', MUST_EXIST) : null;

if ($existing) {
    $courseid = $existing->courseid;
    if ($existing->locked) {
        throw new moodle_exception('cannoteditversionlocked', 'local_courseversion');
    }
}

$course = $DB->get_record('local_courseversion_courses', ['id' => $courseid], '*', MUST_EXIST);

page::setup(
    new moodle_url('/local/courseversion/edit_version.php', ['id' => $id, 'courseid' => $courseid]),
    get_string($id ? 'editversion' : 'createversion', 'local_courseversion')
);

// Suggest next version number.
$year = date('y');
$latestversion = $DB->get_field_sql(
    "SELECT MAX(version_number) FROM {local_courseversion_versions} WHERE courseid = ?",
    [$courseid]
);
if ($latestversion) {
    $parts = explode('.', $latestversion);
    if (count($parts) >= 2 && $parts[0] == $year) {
        $suggestedversion = $year . '.' . ($parts[1] + 1);
    } else {
        $suggestedversion = $year . '.0';
    }
} else {
    $suggestedversion = $year . '.0';
}

$form = new \local_courseversion\form\version_form(null, [
    'existing' => $existing,
    'courseid' => $courseid,
    'suggestedversion' => $suggestedversion,
]);

if ($existing) {
    $formdata = clone $existing;
    $formdata->validation_date = $existing->validation_date ?: 0;
    $form->set_data($formdata);
}

if ($form->is_cancelled()) {
    redirect(new moodle_url('/local/courseversion/versions.php', ['id' => $courseid]));
}

if ($data = $form->get_data()) {
    $now = time();
    global $USER;

    if ($id) {
        $record = $DB->get_record('local_courseversion_versions', ['id' => $id], '*', MUST_EXIST);
        $record->version_number = $data->version_number;
        $record->release_year = $data->release_year;
        $record->tas_version = $data->tas_version ?: null;
        $record->validation_date = $data->validation_date ?: null;
        $record->change_summary = $data->change_summary ?: null;
        $record->validation_notes = $data->validation_notes ?: null;
        $record->timemodified = $now;
        $DB->update_record('local_courseversion_versions', $record);

        local_courseversion_log_action('edit', $id, $courseid, get_string('auditversionupdated', 'local_courseversion'));

        redirect(
            new moodle_url('/local/courseversion/versions.php', ['id' => $courseid]),
            get_string('versionupdated', 'local_courseversion')
        );
    } else {
        $record = new stdClass();
        $record->courseid = $courseid;
        $record->version_number = $data->version_number;
        $record->release_year = $data->release_year;
        $record->status = 'draft';
        $record->tas_version = $data->tas_version ?: null;
        $record->validation_date = $data->validation_date ?: null;
        $record->change_summary = $data->change_summary ?: null;
        $record->validation_notes = $data->validation_notes ?: null;
        $record->locked = 0;
        $record->lock_reason = null;
        $record->supersedes_version_id = null;
        $record->releasedby = null;
        $record->releasedat = null;
        $record->createdby = $USER->id;
        $record->timecreated = $now;
        $record->timemodified = $now;

        $newid = $DB->insert_record('local_courseversion_versions', $record);

        // Create assessment state record.
        $state = new stdClass();
        $state->versionid = $newid;
        $state->has_enrolments = 0;
        $state->has_attempts = 0;
        $state->enrolment_count = 0;
        $state->attempt_count = 0;
        $state->last_attempt_date = null;
        $state->last_sync = null;
        $state->timecreated = $now;
        $state->timemodified = $now;
        $DB->insert_record('local_courseversion_astate', $state);

        local_courseversion_log_action('create', $newid, $courseid, get_string('auditversioncreated', 'local_courseversion'));

        redirect(
            new moodle_url('/local/courseversion/versions.php', ['id' => $courseid]),
            get_string('versioncreated', 'local_courseversion', $data->version_number)
        );
    }
}

$data = [
    'header' => page::header(
        get_string($id ? 'editversion' : 'createversion', 'local_courseversion'),
        $course->course_code . ' - ' . $course->course_name,
        [
            'icon' => $id ? 't/edit' : 't/add',
            'backurl' => new moodle_url('/local/courseversion/versions.php', ['id' => $courseid]),
            'backlabel' => get_string('backto', 'local_courseversion', $course->course_code),
        ]
    ) + ['guidance' => page::guidance(get_string('asqa_change_summary', 'local_courseversion') . ' ' .
        get_string('asqa_tas_link', 'local_courseversion'))],
    'formhtml' => $form->render(),
];

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_courseversion/form_page', $data);
echo $OUTPUT->footer();
