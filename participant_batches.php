<?php
// Read batch labels for the participant rows requested by an authorized course batch manager.
require_once(__DIR__.'/../../config.php');
require_once($CFG->libdir.'/enrollib.php');
require_once(__DIR__.'/batch_policy.php');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    throw new invalid_parameter_exception('POST required');
}
$id = required_param('id', PARAM_INT);
$course = get_course($id);
require_login($course, false);
require_sesskey();
$context = context_course::instance($id);
require_capability('enrol/batches:manage', $context);
require_capability('moodle/course:viewparticipants', $context);
if ($id == SITEID || !enrol_is_enabled('batches')) {
    throw new moodle_exception('nopermissions', 'error', '', 'Batches');
}
$userids = array_values(array_unique(array_filter(optional_param_array('users', [], PARAM_INT), static function($uid) {
    return $uid > 0;
})));
if (count($userids) > 200) {
    throw new invalid_parameter_exception('Too many participant rows');
}
$labels = [];
$divisions = [];
$role = $DB->get_record('role', ['shortname' => 'students'], 'id');
if ($userids && $role) {
    $contexts = array_merge([$context->id], $context->get_parent_context_ids());
    list($uidql, $params) = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'uid');
    list($ctxsql, $ctxparams) = $DB->get_in_or_equal($contexts, SQL_PARAMS_NAMED, 'ctx');
    $params = array_merge($params, $ctxparams, ['courseid' => $id, 'roleid' => $role->id]);
    $records = $DB->get_recordset_sql("SELECT gm.id, gm.userid, g.name
        FROM {enrol_batches_student} gm JOIN {enrol_batches_batch} g ON g.id = gm.batchid
        WHERE g.courseid = :courseid AND gm.userid $uidql
        AND EXISTS (SELECT 1 FROM {role_assignments} ra
            WHERE ra.userid = gm.userid AND ra.roleid = :roleid AND ra.contextid $ctxsql)
        ORDER BY g.name ASC, g.id ASC", $params);
    try {
        foreach ($records as $record) {
            $labels[$record->userid][] = enrol_batches_text($record->name);
        }
    } finally {
        $records->close();
    }
    // The same course and student-role constraints apply to the new independent column.
    $records = $DB->get_recordset_sql("SELECT s.id, s.userid, d.name
        FROM {enrol_batches_divstudent} s JOIN {enrol_batches_division} d
          ON d.id = s.divisionid AND d.courseid = s.courseid
        WHERE s.courseid = :courseid AND s.userid $uidql
        AND EXISTS (SELECT 1 FROM {role_assignments} ra
            WHERE ra.userid = s.userid AND ra.roleid = :roleid AND ra.contextid $ctxsql)", $params);
    try {
        foreach ($records as $record) {
            $divisions[$record->userid] = enrol_batches_text($record->name);
        }
    } finally {
        $records->close();
    }
}
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode(['batches' => (object)$labels, 'divisions' => (object)$divisions], JSON_INVALID_UTF8_SUBSTITUTE);
