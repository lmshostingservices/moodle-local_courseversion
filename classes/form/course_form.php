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

namespace local_courseversion\form;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Course form.
 *
 * @package   local_courseversion
 * @copyright 2025 Essay Grader AI
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_form extends \moodleform {
    /**
     * Definition.
     */
    protected function definition() {
        $mform = $this->_form;
        $existing = $this->_customdata['existing'];
        $moodlecourses = $this->_customdata['moodlecourses'];
        $asqaenabled = $this->_customdata['asqaenabled'];

        $mform->addElement('hidden', 'id', $existing ? $existing->id : 0);
        $mform->setType('id', PARAM_INT);

        // Course Code.
        $mform->addElement(
            'text',
            'course_code',
            get_string('coursecode', 'local_courseversion'),
            ['class' => 'cv-form-input', 'size' => 30]
        );
        $mform->setType('course_code', PARAM_ALPHANUMEXT);
        $mform->addRule('course_code', null, 'required', null, 'client');
        $mform->addHelpButton('course_code', 'coursecode', 'local_courseversion');

        // Course Name.
        $mform->addElement(
            'text',
            'course_name',
            get_string('coursename', 'local_courseversion'),
            ['class' => 'cv-form-input', 'size' => 60]
        );
        $mform->setType('course_name', PARAM_TEXT);
        $mform->addRule('course_name', null, 'required', null, 'client');
        $mform->addHelpButton('course_name', 'coursename', 'local_courseversion');

        // Category.
        $mform->addElement(
            'text',
            'category',
            get_string('category', 'local_courseversion'),
            ['class' => 'cv-form-input', 'size' => 40]
        );
        $mform->setType('category', PARAM_TEXT);
        $mform->addHelpButton('category', 'category', 'local_courseversion');

        // Description.
        $mform->addElement(
            'textarea',
            'description',
            get_string('description', 'local_courseversion'),
            ['class' => 'cv-form-textarea', 'rows' => 4, 'cols' => 60]
        );
        $mform->setType('description', PARAM_TEXT);
        $mform->addHelpButton('description', 'description', 'local_courseversion');

        // Link to Moodle Course.
        $courseoptions = [0 => get_string('none')];
        foreach ($moodlecourses as $c) {
            $courseoptions[$c->id] = $c->fullname . ' (' . $c->shortname . ')';
        }
        $mform->addElement(
            'select',
            'moodle_course_id',
            get_string('moodlecourse', 'local_courseversion'),
            $courseoptions,
            ['class' => 'cv-form-select']
        );
        $mform->addHelpButton('moodle_course_id', 'moodlecourse', 'local_courseversion');

        $this->add_action_buttons(true, $existing ? get_string('savechanges') : get_string('addcourse', 'local_courseversion'));
    }

    /**
     * Validation.
     *
     * @param \stdClass $data
     * @param mixed $files
     */
    public function validation($data, $files) {
        global $DB;
        $errors = parent::validation($data, $files);

        // Check unique course code.
        $existing = $DB->get_record('local_courseversion_courses', ['course_code' => $data['course_code']]);
        if ($existing && $existing->id != $data['id']) {
            $errors['course_code'] = get_string('error_coursecodeexists', 'local_courseversion');
        }

        return $errors;
    }
}
