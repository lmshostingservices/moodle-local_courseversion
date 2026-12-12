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
 * Course Version Control - Override Lock
 *
 * @package   local_courseversion
 * @copyright 2025 Essay Grader AI
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use local_courseversion\output\page;

$id = required_param('id', PARAM_INT);

require_login();
$context = context_system::instance();
require_capability('local/courseversion:override', $context);

$version = $DB->get_record('local_courseversion_versions', ['id' => $id], '*', MUST_EXIST);
$course = $DB->get_record('local_courseversion_courses', ['id' => $version->courseid], '*', MUST_EXIST);

page::setup(new moodle_url('/local/courseversion/override.php', ['id' => $id]), get_string('overridelock', 'local_courseversion'));

$form = new \local_courseversion\form\override_form(null, ['version' => $version]);

if ($form->is_cancelled()) {
    redirect(new moodle_url('/local/courseversion/versions.php', ['id' => $version->courseid]));
}

if ($data = $form->get_data()) {
    local_courseversion_override_lock($id, $data->reason);
    redirect(
        new moodle_url('/local/courseversion/versions.php', ['id' => $version->courseid]),
        get_string('lockoverridden', 'local_courseversion')
    );
}

// Get assessment state.
$state = $DB->get_record('local_courseversion_astate', ['versionid' => $id]);

$warnings = [[
    'title' => get_string('overridewarning_title', 'local_courseversion'),
    'text' => s(get_string('confirmoverride_desc', 'local_courseversion')),
]];
if ($state && ($state->enrolment_count > 0 || $state->attempt_count > 0)) {
    $warnings[] = [
        'title' => get_string('assessmentdatadetected', 'local_courseversion'),
        'text' => s(get_string('assessmentdatadetected_desc', 'local_courseversion', (object)[
            'enrolments' => (int)$state->enrolment_count,
            'attempts' => (int)$state->attempt_count,
        ])),
    ];
}
$details = [];
if ($version->lock_reason) {
    $details[] = ['title' => get_string('currentlockreason', 'local_courseversion'), 'text' => nl2br(s($version->lock_reason))];
}

$data = [
    'header' => page::header(
        get_string('confirmoverride', 'local_courseversion'),
        $course->course_code . ' v' . $version->version_number,
        [
            'icon' => 'i/warning',
            'tone' => 'danger',
            'backurl' => new moodle_url('/local/courseversion/versions.php', ['id' => $version->courseid]),
            'backlabel' => get_string('backto', 'local_courseversion', $course->course_code),
        ]
    ) + ['guidance' => page::guidance(
        get_string('asqa_override_warning', 'local_courseversion'),
        true,
        get_string('asqa_override_warning_title', 'local_courseversion')
    )],
    'warnings' => $warnings,
    'details' => $details,
    'cardtitle' => get_string('provideoverridereason', 'local_courseversion'),
    'formhtml' => $form->render(),
];

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_courseversion/form_page', $data);
echo $OUTPUT->footer();
