<?php
namespace enrol_batches;
defined('MOODLE_INTERNAL') || die();
class observer {
    public static function course_deleted(\core\event\course_deleted $event): void {
        global $DB;
        $courseid = $event->objectid;
        $DB->delete_records_select('enrol_batches_student', 'batchid IN (SELECT id FROM {enrol_batches_batch} WHERE courseid = :courseid)', ['courseid'=>$courseid]);
        $DB->delete_records('enrol_batches_batch', ['courseid'=>$courseid]);
        $DB->delete_records('enrol_batches_divstudent', ['courseid'=>$courseid]);
        $DB->delete_records('enrol_batches_division', ['courseid'=>$courseid]);
    }
    public static function user_deleted(\core\event\user_deleted $event): void {
        global $DB;
        $DB->delete_records('enrol_batches_student', ['userid'=>$event->objectid]);
        $DB->delete_records('enrol_batches_divstudent', ['userid'=>$event->objectid]);
    }
    public static function enrolment_deleted(\core\event\user_enrolment_deleted $event): void {
        global $DB;
        // Preserve assignments if another enrolment still exists in the course.
        $uid = $event->relateduserid;
        $courseid = $event->courseid;
        if (!$uid || !$courseid || $DB->record_exists_sql('SELECT 1 FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid WHERE ue.userid = :uid AND e.courseid = :cid', ['uid'=>$uid,'cid'=>$courseid])) { return; }
        $DB->delete_records_select('enrol_batches_student', 'userid = :uid AND batchid IN (SELECT id FROM {enrol_batches_batch} WHERE courseid = :cid)', ['uid'=>$uid,'cid'=>$courseid]);
        $DB->delete_records('enrol_batches_divstudent', ['courseid'=>$courseid,'userid'=>$uid]);
    }
}
