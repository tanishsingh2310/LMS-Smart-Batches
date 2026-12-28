<?php
require_once(__DIR__.'/../../config.php');
require_once($CFG->libdir.'/enrollib.php');
require_once(__DIR__.'/batch_policy.php');
require_once(__DIR__.'/division_policy.php');

$id = required_param('id', PARAM_INT);
$course = get_course($id);
require_login($course);
$context = context_course::instance($id);
require_capability('enrol/batches:manage', $context);
require_capability('moodle/course:viewparticipants', $context);
if ($id == SITEID || !enrol_is_enabled('batches')) {
    throw new moodle_exception('nopermissions', 'error', '', 'Div / Batch');
}
$home = new moodle_url('/enrol/batches/index.php', ['id'=>$id]);
$base = new moodle_url('/enrol/batches/division.php', ['id'=>$id]);
$action = required_param('action', PARAM_ALPHA);
$did = optional_param('division', 0, PARAM_INT);
$division = $did ? $DB->get_record('enrol_batches_division', ['id'=>$did, 'courseid'=>$id]) : null;
if (!in_array($action, ['create','edit','save','delete','confirmdelete'], true)
        || ($did && !$division) || ($action === 'create' && $did)
        || (in_array($action, ['edit','delete','confirmdelete'], true) && !$division)) {
    throw new invalid_parameter_exception('Invalid division or action');
}
$students = enrol_batches_students($context);
$assignments = enrol_batches_division_memberships($id);
$members = $division ? $DB->get_records('enrol_batches_divstudent', ['divisionid'=>$did,'courseid'=>$id], '', 'userid') : [];
$selected = array_map('intval', array_keys(array_intersect_key($members, $students)));
$name = $division ? enrol_batches_text($division->name) : '';
$error = '';
$conflicts = [];

if ($action === 'save') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { throw new invalid_parameter_exception('POST required'); }
    require_sesskey();
    $name = trim(required_param('name', PARAM_TEXT));
    $selected = array_values(array_unique(array_map('intval', optional_param_array('students', [], PARAM_INT))));
    if ($name === '' || core_text::strlen($name) > 254) {
        $error = 'Enter a division name of 1–254 characters.';
    } else if (array_diff($selected, array_keys($students))) {
        $error = 'Some selected students are no longer eligible. Review the selection.';
    }
    if (!$error) {
        $lock = \core\lock\lock_config::get_lock_factory('enrol_batches')->get_lock('course:'.$id, 10);
        if (!$lock) {
            $error = 'Another update is in progress. Please try again.';
        } else {
            try {
                // Revalidate all input and assignments under the course lock.
                $students = enrol_batches_students($context);
                if (array_diff($selected, array_keys($students))) {
                    throw new \RuntimeException('Student eligibility changed.');
                }
                if ($did) {
                    $division = $DB->get_record('enrol_batches_division', ['id'=>$did,'courseid'=>$id], '*', MUST_EXIST);
                    $members = $DB->get_records('enrol_batches_divstudent', ['divisionid'=>$did,'courseid'=>$id], '', 'userid');
                }
                $assignments = enrol_batches_division_memberships($id);
                $conflicts = enrol_batches_division_conflicts($selected, $assignments, $did);
                if ($conflicts) {
                    $error = 'One or more selected students already belong to another division. No changes were saved. Remove those students from their existing division before assigning them here.';
                }
                foreach ($DB->get_records('enrol_batches_division', ['courseid'=>$id], '', 'id,name') as $other) {
                    if ((int)$other->id !== $did && core_text::strtolower(enrol_batches_text($other->name)) === core_text::strtolower($name)) {
                        if (!$error) { $error = 'A division with this name already exists in this course.'; }
                        break;
                    }
                }
                if (!$error) {
                    $tx = $DB->start_delegated_transaction();
                    try {
                        if ($did) {
                            $division->name = $name;
                            $division->timemodified = time();
                            $DB->update_record('enrol_batches_division', $division);
                            $target = $did;
                        } else {
                            $target = $DB->insert_record('enrol_batches_division', (object)[
                                'courseid'=>$id, 'name'=>$name, 'timecreated'=>time(), 'timemodified'=>time(),
                            ]);
                            if (!$target) { throw new \RuntimeException('Could not create division.'); }
                        }
                        foreach ($members as $uid=>$membership) {
                            if (!in_array((int)$uid, $selected, true)) {
                                $DB->delete_records('enrol_batches_divstudent', ['divisionid'=>$target,'courseid'=>$id,'userid'=>$uid]);
                            }
                        }
                        foreach ($selected as $uid) {
                            if (!isset($members[$uid])) {
                                // Unique (courseid, userid) index also prevents simultaneous duplicate assignments.
                                $DB->insert_record('enrol_batches_divstudent', (object)[
                                    'divisionid'=>$target, 'courseid'=>$id, 'userid'=>$uid,
                                ]);
                            }
                        }
                        $tx->allow_commit();
                    } catch (\Throwable $e) { $tx->rollback($e); }
                }
            } catch (\Throwable $e) {
                $error = 'Unable to save the division. No changes should have been committed. Please review the selection and try again.';
            } finally { $lock->release(); }
            if (!$error) { redirect($home, 'Division saved successfully.', null, \core\output\notification::NOTIFY_SUCCESS); }
        }
    }
    $action = $did ? 'edit' : 'create';
    // Refresh the display and never leave a conflicting checkbox checked.
    $students = enrol_batches_students($context);
    $assignments = enrol_batches_division_memberships($id);
    $conflicts = enrol_batches_division_conflicts($selected, $assignments, $did);
    $selected = array_values(array_diff(array_intersect($selected, array_keys($students)), array_keys($conflicts)));
}

if ($action === 'confirmdelete') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { throw new invalid_parameter_exception('POST required'); }
    require_sesskey();
    $submitted = required_param('confirmtoken', PARAM_ALPHANUM);
    $action = 'delete';
    $lock = \core\lock\lock_config::get_lock_factory('enrol_batches')->get_lock('course:'.$id, 10);
    if (!$lock) {
        $error = 'Another update is in progress. Please try again.';
    } else {
        $deleted = false;
        try {
            $division = $DB->get_record('enrol_batches_division', ['id'=>$did,'courseid'=>$id], '*', MUST_EXIST);
            $students = enrol_batches_students($context);
            $members = $DB->get_records('enrol_batches_divstudent', ['divisionid'=>$did,'courseid'=>$id], '', 'userid');
            $snapshot = enrol_batches_delete_snapshot($id, $division, $members, $students, 'division:'.sesskey());
            if (!hash_equals($snapshot['token'], $submitted)) {
                $error = 'The division name or student assignments have changed. Review the updated details and confirm again.';
            } else {
                $tx = $DB->start_delegated_transaction();
                try {
                    $DB->delete_records('enrol_batches_divstudent', ['divisionid'=>$did,'courseid'=>$id]);
                    $DB->delete_records('enrol_batches_division', ['id'=>$did,'courseid'=>$id]);
                    $tx->allow_commit();
                    $deleted = true;
                } catch (\Throwable $e) { $tx->rollback($e); }
            }
        } catch (\Throwable $e) {
            $error = 'Unable to delete the division. Please try again.';
        } finally { $lock->release(); }
        if ($deleted) { redirect($home, 'Division deleted successfully.', null, \core\output\notification::NOTIFY_SUCCESS); }
    }
    $division = $DB->get_record('enrol_batches_division', ['id'=>$did,'courseid'=>$id]);
    if (!$division) { redirect($home, 'The division no longer exists.'); }
    $students = enrol_batches_students($context);
    $members = $DB->get_records('enrol_batches_divstudent', ['divisionid'=>$did,'courseid'=>$id], '', 'userid');
}

$PAGE->set_url(new moodle_url($base, ['action'=>$action,'division'=>$did]));
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title('Div / Batch');
$PAGE->set_heading($course->fullname);
$PAGE->navbar->add('Div / Batch', $home);
$PAGE->requires->js(new moodle_url('/enrol/batches/manage.js', ['v'=>2026122800]));
echo $OUTPUT->header();
?>
<div class="batch-panel">
<div class="batch-top"><h2><?=$action === 'delete' ? 'Delete Division' : ($did ? 'Edit Division' : 'Create Division')?></h2></div>
<?php if ($error) { ?><div class="batch-error" role="alert"><?=s($error)?></div><?php } ?>
<?php if ($action === 'delete') {
    $snapshot = enrol_batches_delete_snapshot($id, $division, $members, $students, 'division:'.sesskey());
    ?>
    <section class="batch-delete-warning" aria-labelledby="division-delete-title">
        <h3 id="division-delete-title">Confirm division deletion</h3>
        <p>Are you sure you want to delete <strong><?=s(enrol_batches_text($division->name))?></strong>?</p>
        <dl class="batch-delete-details"><dt>Division Name</dt><dd><?=s(enrol_batches_text($division->name))?></dd><dt>Students</dt><dd><?=$snapshot['count']?></dd></dl>
        <p>This will remove the division and its student assignments. Students remain enrolled in the course and in their existing batches.</p>
        <?php if ($snapshot['total'] !== $snapshot['count']) { ?><p>There are also <?=$snapshot['total'] - $snapshot['count']?> assignments that are not currently eligible active students. These will be removed as well.</p><?php } ?>
    </section>
    <form method="post" action="<?=s($base->out(false))?>">
        <input type="hidden" name="id" value="<?=$id?>">
        <input type="hidden" name="action" value="confirmdelete">
        <input type="hidden" name="division" value="<?=$did?>">
        <input type="hidden" name="sesskey" value="<?=s(sesskey())?>">
        <input type="hidden" name="confirmtoken" value="<?=s($snapshot['token'])?>">
        <div class="batch-actions"><a class="batch-cancel-delete" href="<?=s($home->out(false))?>">Cancel</a>
        <button type="submit" class="batch-delete">Delete Division</button></div>
    </form>
<?php } else {
    uasort($students, static function($a,$b){ return strnatcasecmp(fullname($a),fullname($b)); });
    $ineligible = array_diff(array_keys($members),array_keys($students));
    ?>
    <form method="post" action="<?=s($base->out(false))?>" id="batch-form">
        <input type="hidden" name="sesskey" value="<?=s(sesskey())?>"><input type="hidden" name="id" value="<?=$id?>"><input type="hidden" name="action" value="save"><input type="hidden" name="division" value="<?=$did?>">
        <label for="batch-name">Division Name <span aria-hidden="true">*</span></label>
        <input class="form-control batch-input" id="batch-name" name="name" required maxlength="254" value="<?=s($name)?>">
        <label for="batch-search">Select students</label>
        <p class="division-hint">A student can belong to only one division in this course. Students already in another division cannot be selected.</p>
        <input class="form-control batch-input" type="search" id="batch-search" placeholder="Search by name or enrollment no.">
        <div class="batch-count" aria-live="polite">Total students: <?=count($students)?> | Selected: <span id="batch-selected"><?=count($selected)?></span></div>
        <?php if ($conflicts) { ?><ul class="batch-error"><?php foreach ($conflicts as $uid=>$assignment) { if (isset($students[$uid])) { ?><li><?=s(enrol_batches_text(fullname($students[$uid])))?> — <?=s(enrol_batches_text($assignment->name))?></li><?php } } ?></ul><?php } ?>
        <?php if ($ineligible) { ?><p class="batch-note">Some previously assigned students are no longer eligible. Saving will remove their assignments from this division only.</p><?php } ?>
        <?php if (!$students) { ?><div class="batch-empty">No active enrolled students found with the students role.</div><?php } ?>
        <div class="batch-scroll batch-picker"><table class="batch-table"><thead><tr><th><input type="checkbox" id="batch-all" aria-label="Select all eligible visible students"></th><th><button type="button" class="batch-sort" data-sort="name">Full Name ↑</button></th><th><button type="button" class="batch-sort" data-sort="number">Enrollment No. ↕</button></th><th>Status</th></tr></thead><tbody id="batch-rows">
        <?php foreach ($students as $u) {
            $assignment = $assignments[$u->id] ?? null;
            $blocked = $assignment && (int)$assignment->divisionid !== $did;
            $current = $assignment && !$blocked;
            ?><tr class="<?=$blocked ? 'division-blocked' : ''?>" data-name="<?=s(enrol_batches_text(fullname($u)))?>" data-number="<?=s($u->username)?>">
            <td><input type="checkbox" class="batch-student" name="students[]" value="<?=$u->id?>" aria-label="<?=s(enrol_batches_text(fullname($u)))?>" <?=$blocked?'disabled':(in_array((int)$u->id,$selected,true)?'checked':'')?>></td>
            <td><?=s(enrol_batches_text(fullname($u)))?></td><td><?=s($u->username)?></td>
            <td><?php if ($blocked) { ?><span class="division-status division-assigned">In <?=s(enrol_batches_text($assignment->name))?></span><?php }
            else if ($current) { ?><span class="division-status division-current">Current division</span><?php }
            else { ?><span class="division-status division-available">Available</span><?php } ?></td>
            </tr><?php } ?>
        </tbody></table></div>
        <div class="batch-actions"><a class="batch-secondary" href="<?=s($home->out(false))?>">Cancel</a>
        <button type="submit" class="batch-primary"><?=$did?'Save changes':'Create Division'?></button></div>
    </form>
<?php } ?></div>
<?php echo $OUTPUT->footer();
