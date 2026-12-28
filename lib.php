<?php
defined('MOODLE_INTERNAL') || die();
class enrol_batches_plugin extends enrol_plugin {
    public function can_add_instance($courseid) { return false; }
    public function add_default_instance($course) { return null; }
    public function can_hide_show_instance($instance) { return false; }
    public function can_edit_instance($instance) { return false; }
    public function get_manual_enrol_button(course_enrolment_manager $manager) {
        global $PAGE;
        $course = $manager->get_course();
        $context = context_course::instance($course->id);
        if ($course->id == SITEID || !enrol_is_enabled('batches') ||
                !has_capability('enrol/batches:manage', $context) ||
                !has_capability('moodle/course:viewparticipants', $context)) { return null; }
        $PAGE->requires->js(new moodle_url('/enrol/batches/launcher.js', ['v'=>2026122800]));
        $button = new enrol_user_button(new moodle_url('/enrol/batches/index.php', ['id'=>$course->id]), get_string('pluginname','enrol_batches'), 'get');
        $button->class .= ' batches-launch';
        return $button;
    }
}
