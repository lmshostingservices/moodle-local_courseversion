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
 * Course Version Control - Archive Version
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
require_capability('local/courseversion:archive', $context);

$version = $DB->get_record('local_courseversion_versions', ['id' => $id], '*', MUST_EXIST);
$course = $DB->get_record('local_courseversion_courses', ['id' => $version->courseid], '*', MUST_EXIST);

page::setup(new moodle_url('/local/courseversion/archive.php', ['id' => $id]), get_string('archiveversion', 'local_courseversion'));

// Cannot archive active version.
if ($version->status === 'active') {
    throw new moodle_exception('error_cannotarchiveactive', 'local_courseversion');
}

$form = new \local_courseversion\form\archive_form(null, ['version' => $version]);

if ($form->is_cancelled()) {
    redirect(new moodle_url('/local/courseversion/versions.php', ['id' => $version->courseid]));
}

if ($data = $form->get_data()) {
    local_courseversion_archive_version($id, $data->reason);
    redirect(
        new moodle_url('/local/courseversion/versions.php', ['id' => $version->courseid]),
        get_string('versionarchived', 'local_courseversion', $version->version_number)
    );
}

$data = [
    'header' => page::header(
        get_string('confirmarchive', 'local_courseversion'),
        $course->course_code . ' v' . $version->version_number,
        [
            'icon' => 'i/folder',
            'tone' => 'muted',
            'backurl' => new moodle_url('/local/courseversion/versions.php', ['id' => $version->courseid]),
            'backlabel' => get_string('backto', 'local_courseversion', $course->course_code),
        ]
    ) + ['guidance' => page::guidance(get_string('asqa_archive_retention', 'local_courseversion'))],
    'warnings' => [[
        'title' => get_string('archiveversion', 'local_courseversion'),
        'text' => s(get_string('confirmarchive_desc', 'local_courseversion')),
    ]],
    'cardtitle' => get_string('archiveversionnumber', 'local_courseversion', $version->version_number),
    'details' => [[
        'title' => get_string('versiondetails', 'local_courseversion'),
        'text' => get_string('versiondetails_text', 'local_courseversion', (object)[
            'status' => get_string('status_' . $version->status, 'local_courseversion'),
            'created' => userdate($version->timecreated, get_string('strftimedate', 'langconfig')),
        ]) . ($version->change_summary ? '<br>' . nl2br(s($version->change_summary)) : ''),
    ]],
    'formhtml' => $form->render(),
];

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_courseversion/form_page', $data);
echo $OUTPUT->footer();
