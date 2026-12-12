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
 * Version form.
 *
 * @package   local_courseversion
 * @copyright 2025 Essay Grader AI
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class version_form extends \moodleform {
    /**
     * Definition.
     */
    protected function definition() {
        $mform = $this->_form;
        $existing = $this->_customdata['existing'];
        $courseid = $this->_customdata['courseid'];
        $suggestedversion = $this->_customdata['suggestedversion'];
        $asqaenabled = $this->_customdata['asqaenabled'];

        $mform->addElement('hidden', 'id', $existing ? $existing->id : 0);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'courseid', $courseid);
        $mform->setType('courseid', PARAM_INT);

        // Version Number.
        $mform->addElement(
            'text',
            'version_number',
            get_string('versionnumber', 'local_courseversion'),
            ['class' => 'cv-form-input', 'size' => 20]
        );
        $mform->setType('version_number', PARAM_TEXT);
        $mform->setDefault('version_number', $existing ? $existing->version_number : $suggestedversion);
        $mform->addRule('version_number', null, 'required', null, 'client');
        $mform->addHelpButton('version_number', 'versionnumber', 'local_courseversion');

        // Release Year.
        $currentyear = date('Y');
        $years = [];
        for ($y = $currentyear - 5; $y <= $currentyear + 5; $y++) {
            $years[$y] = $y;
        }
        $mform->addElement(
            'select',
            'release_year',
            get_string('releaseyear', 'local_courseversion'),
            $years,
            ['class' => 'cv-form-select']
        );
        $mform->setDefault('release_year', $existing ? $existing->release_year : $currentyear);
        $mform->addHelpButton('release_year', 'releaseyear', 'local_courseversion');

        // TAS Version.
        $mform->addElement(
            'text',
            'tas_version',
            get_string('tasversion', 'local_courseversion'),
            ['class' => 'cv-form-input', 'size' => 30]
        );
        $mform->setType('tas_version', PARAM_TEXT);
        $mform->addHelpButton('tas_version', 'tasversion', 'local_courseversion');

        // Validation Date.
        $mform->addElement(
            'date_selector',
            'validation_date',
            get_string('validationdate', 'local_courseversion'),
            ['optional' => true]
        );
        $mform->addHelpButton('validation_date', 'validationdate', 'local_courseversion');

        // Change Summary.
        $mform->addElement(
            'textarea',
            'change_summary',
            get_string('changesummary', 'local_courseversion'),
            ['class' => 'cv-form-textarea', 'rows' => 5, 'cols' => 60]
        );
        $mform->setType('change_summary', PARAM_TEXT);
        $mform->addHelpButton('change_summary', 'changesummary', 'local_courseversion');

        // Validation Notes.
        $mform->addElement(
            'textarea',
            'validation_notes',
            get_string('validationnotes', 'local_courseversion'),
            ['class' => 'cv-form-textarea', 'rows' => 4, 'cols' => 60]
        );
        $mform->setType('validation_notes', PARAM_TEXT);
        $mform->addHelpButton('validation_notes', 'validationnotes', 'local_courseversion');

        $this->add_action_buttons(true, $existing ? get_string('savechanges') : get_string('createversion', 'local_courseversion'));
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

        // Check unique version number for this course.
        $existing = $DB->get_record_sql(
            "SELECT id FROM {local_courseversion_versions} WHERE courseid = ? AND version_number = ? AND id != ?",
            [$data['courseid'], $data['version_number'], $data['id']]
        );
        if ($existing) {
            $errors['version_number'] = get_string('error_versionexists', 'local_courseversion');
        }

        return $errors;
    }
}
