<?php
// Rules for additional batch assignments. No database changes are made here.
defined('MOODLE_INTERNAL') || die();

/** Return only new assignments which would place a student in at least two batches. */
function enrol_batches_conflicts(array $selected, array $current, array $otherbatches): array {
    $conflicts = [];
    foreach ($selected as $uid) {
        if (isset($current[$uid]) || count($otherbatches[$uid] ?? []) < 1) {
            continue;
        }
        $names = $otherbatches[$uid];
        ksort($names, SORT_NUMERIC);
        $conflicts[$uid] = $names;
    }
    ksort($conflicts, SORT_NUMERIC);
    return $conflicts;
}

/** Bind confirmation to the course, target, name, selection and exact conflicts. */
function enrol_batches_confirmation(int $courseid, int $groupid, string $name, array $selected, array $conflicts): string {
    sort($selected, SORT_NUMERIC);
    return hash('sha256', serialize([$courseid, $groupid, $name, $selected, $conflicts]));
}

// Legacy group marker used only during upgrade.
function enrol_batches_is_batch($group): bool {
    return $group && preg_match('/^scbatch:[a-f0-9]{32}$/D', (string)$group->idnumber);
}
function enrol_batches_text($value): string {
    return str_replace('&emp;', '&', html_entity_decode((string)$value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

/** Capture the exact batch details shown in a delete confirmation. */
function enrol_batches_delete_snapshot(int $courseid, $group, array $members, array $students, string $secret): array {
    $assignments = [];
    foreach ($members as $uid => $membership) {
        $assignments[(int)$uid] = true;
    }
    ksort($assignments, SORT_NUMERIC);
    $eligible = array_keys(array_intersect_key($assignments, $students));
    sort($eligible, SORT_NUMERIC);
    return [
        'count' => count($eligible),
        'total' => count($assignments),
        'token' => hash_hmac('sha256', serialize([$courseid, (int)$group->id, 
            (string)$group->name, $assignments, $eligible]), $secret),
    ];
}

// Active course enrolments only; accept the configured institutional student role
// when assigned at system level or inherited in the course context.
function enrol_batches_students($context): array {
    global $DB;
    $users = get_enrolled_users($context, '', 0, 'u.*', 'u.id ASC', 0, 0, true);
    $role = $DB->get_record('role', ['shortname'=>'students']);
    if (!$role) { return []; }
    $contexts = array_merge([$context->id], array_map(static function($c) { return $c->id; }, $context->get_parent_contexts()));
    // Filter role assignments in this course's context chain in one query.
    list($insql, $params) = $DB->get_in_or_equal($contexts, SQL_PARAMS_NAMED, 'ctx');
    $params['roleid'] = $role->id;
    $assigned = $DB->get_records_sql('SELECT DISTINCT userid FROM {role_assignments} WHERE roleid = :roleid AND contextid '.$insql, $params);
    return array_filter($users, static function($u) use ($assigned) {
        return isset($assigned[$u->id]) && !$u->deleted && !$u->suspended && !isguestuser($u) && !is_siteadmin($u->id);
    });
}
