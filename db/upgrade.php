<?php
defined('MOODLE_INTERNAL') || die();
function xmldb_enrol_batches_upgrade($oldversion) {
    global $DB;
    if ($oldversion < 2026120504) {
        $dbman = $DB->get_manager();
        $batch = new xmldb_table('enrol_batches_batch');
        $batch->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $batch->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $batch->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL);
        $batch->add_field('legacygroupid', XMLDB_TYPE_INTEGER, '10');
        $batch->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $batch->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $batch->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $batch->add_key('courseid', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
        $batch->add_index('legacygroupid', XMLDB_INDEX_NOTUNIQUE, ['legacygroupid']);
        if (!$dbman->table_exists($batch)) { $dbman->create_table($batch); }
        $student = new xmldb_table('enrol_batches_student');
        $student->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $student->add_field('batchid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $student->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $student->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $student->add_key('batchid', XMLDB_KEY_FOREIGN, ['batchid'], 'enrol_batches_batch', ['id']);
        $student->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $student->add_index('batchuser', XMLDB_INDEX_UNIQUE, ['batchid','userid']);
        if (!$dbman->table_exists($student)) { $dbman->create_table($student); }
        // Copy only marked legacy batches. Never modify or delete native groups.
        require_once(__DIR__.'/../batch_policy.php');
        $like = $DB->sql_like('idnumber', ':prefix');
        $legacy = $DB->get_records_select('groups', $like, ['prefix'=>'scbatch:%'], 'id ASC', 'id,courseid,name,idnumber,timecreated,timemodified');
        foreach ($legacy as $group) {
            if (!enrol_batches_is_batch($group)) { continue; }
            $tx = $DB->start_delegated_transaction();
            $target = $DB->get_field('enrol_batches_batch', 'id', ['legacygroupid'=>$group->id]);
            if (!$target) {
                $target = $DB->insert_record('enrol_batches_batch', (object)[
                    'courseid'=>$group->courseid, 'name'=>$group->name, 'legacygroupid'=>$group->id,
                    'timecreated'=>$group->timecreated, 'timemodified'=>$group->timemodified,
                ]);
            }
            $users = $DB->get_records('groups_members', ['groupid'=>$group->id], '', 'id,userid');
            foreach ($users as $user) {
                if (!$DB->record_exists('enrol_batches_student', ['batchid'=>$target,'userid'=>$user->userid])) {
                    $DB->insert_record('enrol_batches_student', (object)['batchid'=>$target,'userid'=>$user->userid]);
                }
            }
            $tx->allow_commit();
        }
        upgrade_plugin_savepoint(true, 2026120504, 'enrol', 'batches');
    }
    if ($oldversion < 2026122800) {
        $dbman = $DB->get_manager();
        $division = new xmldb_table('enrol_batches_division');
        $division->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $division->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $division->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL);
        $division->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $division->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $division->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $division->add_key('courseid', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
        if (!$dbman->table_exists($division)) { $dbman->create_table($division); }

        $student = new xmldb_table('enrol_batches_divstudent');
        $student->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $student->add_field('divisionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $student->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $student->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $student->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $student->add_key('divisionid', XMLDB_KEY_FOREIGN, ['divisionid'], 'enrol_batches_division', ['id']);
        $student->add_key('courseid', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
        $student->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $student->add_index('courseuser', XMLDB_INDEX_UNIQUE, ['courseid', 'userid']);
        if (!$dbman->table_exists($student)) { $dbman->create_table($student); }
        // Existing batch records and native groups are not modified.
        upgrade_plugin_savepoint(true, 2026122800, 'enrol', 'batches');
    }
    return true;
}
