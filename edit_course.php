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
 * Course Version Control - Add/Edit Course
 *
 * @package   local_courseversion
 * @copyright 2025 Essay Grader AI
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use local_courseversion\output\page;

$id = optional_param('id', 0, PARAM_INT);

require_login();
$context = context_system::instance();
require_capability('local/courseversion:manage', $context);

page::setup(
    new moodle_url('/local/courseversion/edit_course.php', ['id' => $id]),
    get_string($id ? 'editcourse' : 'addcourse', 'local_courseversion')
);

$existing = $id ? $DB->get_record('local_courseversion_courses', ['id' => $id], '*', MUST_EXIST) : null;

// Get Moodle courses for linking.
$moodlecourses = $DB->get_records_select('course', 'id <> ?', [SITEID], 'fullname', 'id, fullname, shortname');

$form = new \local_courseversion\form\course_form(null, ['existing' => $existing, 'moodlecourses' => $moodlecourses]);

if ($existing) {
    $form->set_data($existing);
}

if ($form->is_cancelled()) {
    redirect(new moodle_url('/local/courseversion/index.php'));
}

if ($data = $form->get_data()) {
    $now = time();
    global $USER;

    if ($id) {
        $record = $DB->get_record('local_courseversion_courses', ['id' => $id], '*', MUST_EXIST);
        $record->course_code = $data->course_code;
        $record->course_name = $data->course_name;
        $record->category = $data->category ?: null;
        $record->description = $data->description ?: null;
        $record->moodle_course_id = $data->moodle_course_id ?: null;
        $record->timemodified = $now;
        $DB->update_record('local_courseversion_courses', $record);

        local_courseversion_log_action('edit', null, $id, get_string('auditcourseupdated', 'local_courseversion'));

        redirect(
            new moodle_url('/local/courseversion/versions.php', ['id' => $id]),
            get_string('courseupdated', 'local_courseversion')
        );
    } else {
        $record = new stdClass();
        $record->course_code = $data->course_code;
        $record->course_name = $data->course_name;
        $record->category = $data->category ?: null;
        $record->description = $data->description ?: null;
        $record->moodle_course_id = $data->moodle_course_id ?: null;
        $record->createdby = $USER->id;
        $record->timecreated = $now;
        $record->timemodified = $now;

        $newid = $DB->insert_record('local_courseversion_courses', $record);

        local_courseversion_log_action('create', null, $newid, get_string('auditcoursecreated', 'local_courseversion'));

        redirect(
            new moodle_url('/local/courseversion/versions.php', ['id' => $newid]),
            get_string('coursecreated', 'local_courseversion')
        );
    }
}

$data = [
    'header' => page::header(
        get_string($id ? 'editcourse' : 'addcourse', 'local_courseversion'),
        get_string($id ? 'editcourse_desc' : 'addcourse_desc', 'local_courseversion'),
        [
            'icon' => $id ? 't/edit' : 't/add',
            'backurl' => new moodle_url('/local/courseversion/index.php'),
            'backlabel' => get_string('backtodashboard', 'local_courseversion'),
        ]
    ) + ['guidance' => page::guidance(get_string('asqa_version_control', 'local_courseversion'))],
    'formhtml' => $form->render(),
];

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_courseversion/form_page', $data);
echo $OUTPUT->footer();
