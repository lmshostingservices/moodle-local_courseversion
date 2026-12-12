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
 * Override form.
 *
 * @package   local_courseversion
 * @copyright 2025 Essay Grader AI
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class override_form extends \moodleform {
    /**
     * Definition.
     */
    protected function definition() {
        $mform = $this->_form;
        $version = $this->_customdata['version'];

        $mform->addElement('hidden', 'id', $version->id);
        $mform->setType('id', PARAM_INT);

        $mform->addElement(
            'textarea',
            'reason',
            get_string('overridereason', 'local_courseversion'),
            ['class' => 'cv-form-textarea', 'rows' => 4, 'cols' => 60]
        );
        $mform->setType('reason', PARAM_TEXT);
        $mform->addRule('reason', get_string('error_noreason', 'local_courseversion'), 'required', null, 'client');
        $mform->addHelpButton('reason', 'overridereason', 'local_courseversion');

        $this->add_action_buttons(true, get_string('overridelock', 'local_courseversion'));
    }
}
