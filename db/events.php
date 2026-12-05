<?php
defined('MOODLE_INTERNAL') || die();
$observers = [
    ['eventname'=>'\\core\\event\\course_deleted', 'callback'=>'\\enrol_batches\\observer::course_deleted'],
    ['eventname'=>'\\core\\event\\user_deleted', 'callback'=>'\\enrol_batches\\observer::user_deleted'],
    ['eventname'=>'\\core\\event\\user_enrolment_deleted', 'callback'=>'\\enrol_batches\\observer::enrolment_deleted'],
];
