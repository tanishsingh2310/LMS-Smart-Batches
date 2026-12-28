<?php
namespace enrol_batches\privacy;
defined('MOODLE_INTERNAL') || die();
use core_privacy\local\metadata\collection;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\writer;
class provider implements \core_privacy\local\metadata\provider, \core_privacy\local\request\plugin\provider, \core_privacy\local\request\core_userlist_provider {
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('enrol_batches_student', ['batchid'=>'privacy:metadata:batchid','userid'=>'privacy:metadata:userid'], 'privacy:metadata:assignments');
        $collection->add_database_table('enrol_batches_divstudent', [
            'divisionid'=>'privacy:metadata:divisionid', 'courseid'=>'privacy:metadata:courseid',
            'userid'=>'privacy:metadata:userid',
        ], 'privacy:metadata:divassignments');
        return $collection;
    }
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        $list->add_from_sql('SELECT DISTINCT c.id FROM {context} c JOIN {enrol_batches_batch} b ON b.courseid = c.instanceid JOIN {enrol_batches_student} s ON s.batchid = b.id WHERE c.contextlevel = :level AND s.userid = :uid', ['level'=>CONTEXT_COURSE,'uid'=>$userid]);
        $list->add_from_sql('SELECT DISTINCT c.id FROM {context} c JOIN {enrol_batches_divstudent} s ON s.courseid = c.instanceid WHERE c.contextlevel = :level AND s.userid = :uid', ['level'=>CONTEXT_COURSE,'uid'=>$userid]);
        return $list;
    }
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel != CONTEXT_COURSE) { continue; }
            $batches = $DB->get_records_sql('SELECT b.id,b.name FROM {enrol_batches_batch} b JOIN {enrol_batches_student} s ON s.batchid = b.id WHERE b.courseid = :cid AND s.userid = :uid', ['cid'=>$context->instanceid,'uid'=>$contextlist->get_user()->id]);
            $division = $DB->get_record_sql('SELECT d.id,d.name FROM {enrol_batches_division} d JOIN {enrol_batches_divstudent} s ON s.divisionid = d.id AND s.courseid = d.courseid WHERE s.courseid = :cid AND s.userid = :uid', ['cid'=>$context->instanceid,'uid'=>$contextlist->get_user()->id]);
            if ($batches || $division) {
                writer::with_context($context)->export_data(['Div and Batch'], (object)[
                    'batches'=>array_values(array_map(static function($b){return $b->name;}, $batches)),
                    'division'=>$division ? $division->name : null,
                ]);
            }
        }
    }
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context->contextlevel != CONTEXT_COURSE) { return; }
        $DB->delete_records_select('enrol_batches_student','batchid IN (SELECT id FROM {enrol_batches_batch} WHERE courseid = :cid)', ['cid'=>$context->instanceid]);
        $DB->delete_records('enrol_batches_divstudent', ['courseid'=>$context->instanceid]);
    }
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel != CONTEXT_COURSE) { continue; }
            $DB->delete_records_select('enrol_batches_student','userid = :uid AND batchid IN (SELECT id FROM {enrol_batches_batch} WHERE courseid = :cid)', ['uid'=>$contextlist->get_user()->id,'cid'=>$context->instanceid]);
            $DB->delete_records('enrol_batches_divstudent', ['userid'=>$contextlist->get_user()->id,'courseid'=>$context->instanceid]);
        }
    }
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context->contextlevel != CONTEXT_COURSE) { return; }
        $userlist->add_from_sql('userid','SELECT DISTINCT s.userid FROM {enrol_batches_student} s JOIN {enrol_batches_batch} b ON b.id = s.batchid WHERE b.courseid = :cid', ['cid'=>$context->instanceid]);
        $userlist->add_from_sql('userid','SELECT DISTINCT userid FROM {enrol_batches_divstudent} WHERE courseid = :cid', ['cid'=>$context->instanceid]);
    }
    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;
        $context = $userlist->get_context();
        if ($context->contextlevel != CONTEXT_COURSE || !$userlist->get_userids()) { return; }
        list($insql,$params) = $DB->get_in_or_equal($userlist->get_userids(), SQL_PARAMS_NAMED, 'uid');
        $params['cid'] = $context->instanceid;
        $DB->delete_records_select('enrol_batches_student', 'userid '.$insql.' AND batchid IN (SELECT id FROM {enrol_batches_batch} WHERE courseid = :cid)', $params);
        $DB->delete_records_select('enrol_batches_divstudent', 'userid '.$insql.' AND courseid = :cid', $params);
    }
}
