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
 * Course Version Control - Release Version
 *
 * @package   local_courseversion
 * @copyright 2025 Essay Grader AI
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use local_courseversion\output\page;

$id = required_param('id', PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

require_login();
$context = context_system::instance();
require_capability('local/courseversion:release', $context);

$version = $DB->get_record('local_courseversion_versions', ['id' => $id], '*', MUST_EXIST);
$course = $DB->get_record('local_courseversion_courses', ['id' => $version->courseid], '*', MUST_EXIST);

page::setup(new moodle_url('/local/courseversion/release.php', ['id' => $id]), get_string('releaseversion', 'local_courseversion'));

// Check if can release.
if ($version->status !== 'draft') {
    throw new moodle_exception('cannotrelease', 'local_courseversion');
}

if (empty($version->change_summary)) {
    redirect(
        new moodle_url('/local/courseversion/edit_version.php', ['id' => $id]),
        get_string('changesummaryrequired', 'local_courseversion'),
        null,
        \core\output\notification::NOTIFY_ERROR
    );
}

if ($confirm && data_submitted() && confirm_sesskey()) {
    local_courseversion_release_version($id);
    redirect(
        new moodle_url('/local/courseversion/versions.php', ['id' => $version->courseid]),
        get_string('versionreleased', 'local_courseversion', $version->version_number)
    );
}

$data = [
    'header' => page::header(
        get_string('confirmrelease', 'local_courseversion'),
        $course->course_code . ' v' . $version->version_number,
        [
            'icon' => 'i/checked',
            'tone' => 'success',
            'backurl' => new moodle_url('/local/courseversion/versions.php', ['id' => $version->courseid]),
            'backlabel' => get_string('backto', 'local_courseversion', $course->course_code),
        ]
    ) + ['guidance' => page::guidance(get_string('asqa_release_checklist', 'local_courseversion'))],
    'number' => $version->version_number,
    'summary' => nl2br(s($version->change_summary)),
    'tas' => $version->tas_version,
    'actionurl' => (new moodle_url('/local/courseversion/release.php'))->out(false),
    'id' => $id,
    'sesskey' => sesskey(),
    'cancelurl' => (new moodle_url('/local/courseversion/versions.php', ['id' => $version->courseid]))->out(false),
];

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_courseversion/release', $data);
echo $OUTPUT->footer();
