<?php

/**
 * Manual timer creation for the London fork of ActualTime.
 * Based on ActualTime, Copyright (C) 2018-2025 TICGAL Team.
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

// GLPI checks request origin before dispatching this form.

Session::checkLoginUser();

$itemtype = $_POST['itemtype'] ?? null;
$task_id = $_POST['items_id'] ?? null;
if (
    $_SERVER['REQUEST_METHOD'] !== 'POST'
    || !isset($_POST['add_manual'])
    || !(new Plugin())->isActivated('actualtime')
    || !PluginActualtimeSourcetimer::canModify($itemtype, $task_id)
) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

$task_id = (int)$task_id;
$values = [
    'manual_begin' => $_POST['manual_begin'] ?? '',
    'manual_end' => $_POST['manual_end'] ?? '',
];
try {
    PluginActualtimeManualtimer::create($itemtype, $task_id, $values['manual_begin'], $values['manual_end']);
    unset($_SESSION['plugin_actualtime_manualtimer'][$itemtype][$task_id]);
    Session::addMessageAfterRedirect(__('Manual timer added.', 'actualtime'), false, INFO);
} catch (Throwable $error) {
    // Preserve valid local dates from both native controls and previous forms.
    foreach ($values as &$value) {
        try {
            $value = PluginActualtimeManualtimer::normalizeDateTime($value);
        } catch (InvalidArgumentException $invalid_date) {
            $value = '';
        }
    }
    unset($value);
    $_SESSION['plugin_actualtime_manualtimer'][$itemtype][$task_id] = $values;
    $message = $error instanceof InvalidArgumentException
        ? $error->getMessage()
        : __('Could not save the manual timer. No changes were saved.', 'actualtime');
    Session::addMessageAfterRedirect($message, false, ERROR);
    if (!($error instanceof InvalidArgumentException)) {
        Toolbox::logInFile('php-errors', "ActualTime manual timer: " . $error->getMessage() . "\n");
    }
}

Html::redirect((($GLOBALS['CFG_GLPI']['root_doc'] ?? '') . '/plugins/actualtime') . '/ajax/changetimer.php?itemtype=' . rawurlencode($itemtype) . '&task_id=' . $task_id);
