<?php

/**
 * -------------------------------------------------------------------------
 * ActualTime plugin for GLPI
 * Copyright (C) 2018-2025 by the TICGAL Team.
 * https://www.tic.gal/
 * -------------------------------------------------------------------------
 * LICENSE
 * This file is part of the ActualTime plugin.
 * ActualTime plugin is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 * ActualTime plugin is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along withOneTimeSecret. If not, see <http://www.gnu.org/licenses/>.
 * -------------------------------------------------------------------------
 * @package   ActualTime
 * @author    the TICGAL team
 * @copyright Copyright (c) 2018-2025 TICGAL team
 * @license   AGPL License 3.0 or (at your option) any later version
 *            http://www.gnu.org/licenses/agpl-3.0-standalone.html
 * @link      https://www.tic.gal/
 * @since     2018
 * -------------------------------------------------------------------------
 */

if (!defined('GLPI_ROOT')) {
    die("Sorry. You can't access directly to this file");
}

class PluginActualtimeSourcetimer extends CommonDBTM
{
    public static string $rightname = 'plugin_actualtime_sourcetimer';
    public const TICKET     = 1024;
    public const CHANGE     = 2048;
    public const PROJECT    = 4096;
    public const PROBLEM    = 8192;
    public const PLANNING   = 16384;

    /**
     * getRights
     *
     * @param  mixed $interface
     * @return array
     */
    public function getRights($interface = 'central'): array
    {
        if ($interface == 'central') {
            return [
                self::TICKET    => __('Modify tickets', 'actualtime'),
                self::CHANGE    => __('Modify changes', 'actualtime'),
                self::PROJECT   => __('Modify projects', 'actualtime'),
                self::PROBLEM   => __('Modify problems', 'actualtime'),
                self::PLANNING  => __('Modify planning timers', 'actualtime'),
            ];
        }
        return [];
    }

    /**
     * checkItemtypeRight
     *
     * @param  mixed $itemtype
     * @return bool
     */
    public static function checkItemtypeRight($itemtype): bool
    {
        switch ($itemtype) {
            case PlanningExternalEvent::class:
                return Session::haveRight(self::$rightname, self::PLANNING);
            case 'TicketTask':
                return Session::haveRight(self::$rightname, self::TICKET);
            case 'ChangeTask':
                return Session::haveRight(self::$rightname, self::CHANGE);
            case 'ProblemTask':
                return Session::haveRight(self::$rightname, self::PROBLEM);
            case 'ProjectTask':
                return Session::haveRight(self::$rightname, self::PROJECT);
            default:
                return false;
        }
    }

    /**
     * canModify
     *
     * @param  mixed $itemtype
     * @param  mixed $items_id
     * @return bool
     */
    public static function canModify($itemtype, $items_id): bool
    {
        /** @var \DBmysql $DB */
        global $DB;

        if (
            !Session::getLoginUserID()
            || !is_string($itemtype)
            || filter_var($items_id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false
            || !self::checkItemtypeRight($itemtype)
        ) {
            return false;
        }

        $task = new $itemtype();
        if (!$task->can((int)$items_id, READ) || !empty($task->fields['is_deleted'])) {
            return false;
        }

        if ($task instanceof PlanningExternalEvent) {
            return empty($task->fields['background']) && PluginActualtimePlanning::canRead($task) && $task->can((int)$items_id, UPDATE);
        }

        $parent_type = $itemtype === ProjectTask::class ? Project::class : $task->getItilObjectItemType();
        $parent = getItemForItemtype($parent_type);
        if (
            !$parent
            || !$parent->can((int)$task->fields[$parent->getForeignKeyField()], READ)
            || !empty($parent->fields['is_deleted'])
        ) {
            return false;
        }

        if ($itemtype !== ProjectTask::class) {
            return (int)$parent->fields['status'] < CommonITILObject::SOLVED;
        }
        foreach ($DB->request([
            'SELECT' => ['id'],
            'FROM' => ProjectState::getTable(),
            'WHERE' => ['is_finished' => 1],
        ]) as $state) {
            if ((int)$task->getField('projectstates_id') === (int)$state['id']) {
                return false;
            }
        }
        return true;
    }

    /**
     * postShowItem
     *
     * @param  mixed $params
     * @return void
     */
    public static function postShowItem($params): void
    {
        $item = $params['item'];
        if (!is_object($item) || !method_exists($item, 'getType')) {
           // Sometimes, params['item'] is just an array, like 'Solution'
            return;
        }
        $itemtype = $item->getType();
        if (!self::checkItemtypeRight($itemtype)) {
            return;
        }
        if (!self::canModify($itemtype, $item->getID())) {
            return;
        }

        $task_id = $item->getID();

        $html = "<div class='dropdown ms-2'>";
        $html .= "<a href='#' data-bs-toggle='modal' data-bs-target='#add_time_{$itemtype}_{$task_id}'>";
        $html .= "<span class='fas fa-calendar-plus control_item' title='" . __("Modify timers", "actualtime");
        $html .= "'></span>";
        $html .= "</a></div>";
        $script = <<<JAVASCRIPT
$(document).ready(function() {
	$("div[data-itemtype='{$itemtype}'][data-items-id='{$task_id}'] div.timeline-item-buttons").prepend("{$html}");
});
JAVASCRIPT;
        echo Html::scriptBlock($script);
        echo Ajax::createIframeModalWindow(
            'add_time_' . $itemtype . '_' . $task_id,
            (($GLOBALS['CFG_GLPI']['root_doc'] ?? '') . '/plugins/actualtime') . "/ajax/changetimer.php?itemtype=" . $itemtype . "&task_id=" . $task_id,
            [
                'reloadonclose' => true,
                'dialog_class'  => 'modal-xl',
                'title'         => __('Modify timers', 'actualtime')
            ]
        );
    }

    /** Escape output using PHP itself; GLPI 10 has no global htmlescape helper. */
    private static function escapeHtml($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Use the same GLPI calendar as upstream ActualTime 3.2.0. */
    public static function showDateTimeField(string $name, $value = '', bool $required = false, bool $past_only = false): void
    {
        $display_value = '';
        if ($value !== '') {
            try {
                $display_value = PluginActualtimeManualtimer::normalizeDateTime($value);
            } catch (InvalidArgumentException $error) {
                // Leave invalid dates empty, including values from cached forms.
            }
        }
        Html::showDateTimeField($name, [
            'value' => $display_value,
            'required' => $required,
            'maybeempty' => !$required,
            'timestep' => $required ? 1 : -1,
            'maxdate' => $past_only ? date('Y-m-d H:i:s') : '',
        ]);
    }

    /**
     * modalForm
     *
     * @param  mixed $itemtype
     * @param  mixed $items_id
     * @return void
     */
    public function modalForm($itemtype, $items_id): void
    {
        /** @var \DBmysql $DB */
        global $DB;

        $task = PluginActualtimeManualtimer::getEditableTask($itemtype, $items_id);
        $items_id = (int)$items_id;
        $saved = $_SESSION['plugin_actualtime_manualtimer'][$itemtype][$items_id] ?? [];
        unset($_SESSION['plugin_actualtime_manualtimer'][$itemtype][$items_id]);
        $saved_edits = $_SESSION['plugin_actualtime_edittimers'][$itemtype][$items_id] ?? [];
        unset($_SESSION['plugin_actualtime_edittimers'][$itemtype][$items_id]);

        echo "<div class='card-body'>";
        echo "<h3>" . __('Add a manual timer', 'actualtime') . "</h3>";
        echo "<p class='text-muted'>" . __('Enter the start and end of the period worked.', 'actualtime') . "</p>";
        echo "<form method='post' action='" . (($GLOBALS['CFG_GLPI']['root_doc'] ?? '') . '/plugins/actualtime') . "/front/manualtimer.form.php' data-submit-once>";
        echo Html::hidden('itemtype', ['value' => $itemtype]);
        echo Html::hidden('items_id', ['value' => $items_id]);
        echo "<div class='mb-3'><label class='form-label'>" . __('Start date') . "</label>";
        self::showDateTimeField('manual_begin', $saved['manual_begin'] ?? '', true, true);
        echo "</div><div class='mb-3'><label class='form-label'>" . __('End date') . "</label>";
        self::showDateTimeField('manual_end', $saved['manual_end'] ?? '', true, true);
        echo "</div><p>" . __('Technician') . ": ";
        echo self::escapeHtml(getUserName(PluginActualtimeManualtimer::getTechnician($task))) . "</p>";
        echo "<button class='btn btn-primary' type='submit' name='add_manual' value='1'>";
        echo "<i class='fas fa-plus me-1'></i>" . __('Add a manual timer', 'actualtime') . "</button>";
        Html::closeForm();
        echo "</div>";

        $query = [
            'FROM' => PluginActualtimeTask::getTable(),
            'WHERE' => [
                'items_id' => $items_id,
                'itemtype' => $itemtype,
                'NOT' => ['actual_begin' => null],
            ],
            'ORDER' => ['actual_begin ASC', 'id ASC'],
        ];

        $timers = $DB->request($query);
        if (count($timers) === 0) {
            return;
        }

        echo "<div class='card-body border-top'>";
        echo "<h3>" . __('Existing timers', 'actualtime') . "</h3>";
        echo "<p class='text-muted'>" . __('Edit start and end dates. For a running timer, only the start can be changed.', 'actualtime') . "</p>";
        echo "<p class='text-muted'>" . __('Moving the start earlier overwrites previous periods in this task: fully covered entries are deleted and a partially covered entry ends at the new start. Changes are recorded in history.', 'actualtime') . "</p>";
        echo "<form name='form' id='form' method='post' action='" . $this->getFormURL() . "' data-submit-once>";
        echo Html::hidden('itemtype', ['value' => $itemtype]);
        echo Html::hidden('items_id', ['value' => $items_id]);
        $delete_forms = [];
        foreach ($timers as $data) {
            $id = (int)$data['id'];
            $begin_value = $data['actual_begin'];
            $end_value = $data['actual_end'];
            $stale = false;
            if (isset($saved_edits['original_begin'][$id]) && array_key_exists($id, $saved_edits['original_end'] ?? [])) {
                if (
                    $saved_edits['original_begin'][$id] === (string)$data['actual_begin']
                    && $saved_edits['original_end'][$id] === (string)$data['actual_end']
                ) {
                    $begin_value = $saved_edits['actual_begin'][$id] ?? $begin_value;
                    $end_value = $saved_edits['actual_end'][$id] ?? $end_value;
                } else {
                    $stale = true;
                }
            }
            echo "<div class='card-body row' data-actualtime-timer-id='" . $id . "'>";
            echo "<div class='col-12 mb-2 d-flex justify-content-between align-items-center'>";
            echo "<strong>" . sprintf(__('Timer #%d', 'actualtime'), $id) . "</strong>";
            if ($data['actual_end'] !== null) {
                $delete_forms[] = $data;
                echo "<button class='btn btn-sm btn-outline-danger' type='submit' form='actualtime_delete_" . $id . "' name='preview_delete' value='1'>";
                echo "<i class='fas fa-trash-alt me-1' aria-hidden='true'></i>" . __('Delete timer', 'actualtime') . "</button>";
            } else {
                echo "<span class='text-muted'>" . __('Pause the running timer before deleting this entry.', 'actualtime') . "</span>";
            }
            echo "</div>";
            if ($stale) {
                echo "<div class='alert alert-warning'>" . __('This timer changed. Its latest values are shown.', 'actualtime') . "</div>";
            }
            echo Html::hidden('original_begin[' . $id . ']', ['value' => (string)$data['actual_begin']]);
            echo Html::hidden('original_end[' . $id . ']', ['value' => (string)$data['actual_end']]);

            echo "<div class='form-field row col-12 mb-2'>";
            echo "<label class='col-form-label col-2 text-xxl-end'>" . __('Start date') . "</label>";
            echo "<div class='col-4 field-container'>";
            self::showDateTimeField('actual_begin[' . $id . ']', $begin_value, true, true);
            echo "</div>";
            echo "<label class='col-form-label col-2 text-xxl-end'>" . __('End date') . "</label>";
            echo "<div class='col-4 field-container'>";
            if ($data['actual_end'] === null) {
                echo Html::hidden('actual_end[' . $id . ']', ['value' => '']);
                echo "<span class='form-control-plaintext'>" . __('In progress') . "</span>";
            } else {
                self::showDateTimeField('actual_end[' . $id . ']', $end_value, true, true);
            }
            echo "</div>";

            echo "</div>";
            echo "</div>";
        }

        echo "<div class='card-body mx-n2 mb-4 border-top d-flex flex-row-reverse align-items-start flex-wrap'>";
        echo "<button class='btn btn-primary me-2' type='submit' name='update' value='1'>";
        echo "<i class='far fa-save'></i>";
        echo "<span>" . _x('button', 'Save') . "</span>";
        echo "</button>";
        echo "</div>";
        Html::closeForm();
        echo "</div>";

        // External forms keep deletion independent of unsaved/required edit fields.
        foreach ($delete_forms as $data) {
            echo "<form class='d-none' id='actualtime_delete_" . (int)$data['id'] . "' method='post' action='"
                . (($GLOBALS['CFG_GLPI']['root_doc'] ?? '') . '/plugins/actualtime') . "/front/deletetimer.form.php' data-submit-once>";
            self::deletionFields($itemtype, $items_id, $data);
            Html::closeForm();
        }
    }

    private static function deletionFields(string $itemtype, int $items_id, array $timer): void
    {
        echo Html::hidden('itemtype', ['value' => $itemtype]);
        echo Html::hidden('items_id', ['value' => $items_id]);
        echo Html::hidden('timer_id', ['value' => (int)$timer['id']]);
        foreach (['begin', 'end', 'actiontime', 'users_id'] as $field) {
            $column = $field === 'users_id' ? $field : 'actual_' . $field;
            echo Html::hidden('original_' . $field, ['value' => (string)$timer[$column]]);
        }
    }

    /** Confirmation uses persisted values, never unsaved calendar inputs. */
    public static function deletionForm(string $itemtype, int $items_id, array $timer): void
    {
        echo "<div class='card-body' data-actualtime-delete-confirmation>";
        echo "<h3>" . __('Delete timer', 'actualtime') . " #" . (int)$timer['id'] . "</h3>";
        echo "<p>" . __('Permanently delete this timer? Its dates and duration will remain in the item history.', 'actualtime') . "</p>";
        echo "<dl class='row'>";
        foreach ([
            __('Task') => '#' . $items_id,
            __('Start date') => $timer['actual_begin'],
            __('End date') => $timer['actual_end'],
            __('Duration') => Html::timestampToString($timer['actual_actiontime']),
            __('Technician') => getUserName($timer['users_id']),
        ] as $label => $value) {
            echo "<dt class='col-sm-3'>" . self::escapeHtml($label) . "</dt><dd class='col-sm-9'>" . self::escapeHtml($value) . "</dd>";
        }
        echo "</dl>";
        echo "<form method='post' action='" . (($GLOBALS['CFG_GLPI']['root_doc'] ?? '') . '/plugins/actualtime') . "/front/deletetimer.form.php' data-submit-once>";
        self::deletionFields($itemtype, $items_id, $timer);
        echo "<button type='submit' name='confirm_delete' value='1' class='btn btn-danger me-2'>" . __('Confirm deletion', 'actualtime') . "</button>";
        echo "<a class='btn btn-secondary' data-actualtime-delete-cancel href='" . (($GLOBALS['CFG_GLPI']['root_doc'] ?? '') . '/plugins/actualtime')
            . "/ajax/changetimer.php?itemtype=" . rawurlencode($itemtype) . "&amp;task_id=" . $items_id . "'>" . __('Cancel') . "</a>";
        Html::closeForm();
        echo "</div>";
    }

    /**
     * install
     *
     * @param  Migration $migration
     * @return void
     */
    public static function install(Migration $migration): void
    {
        /** @var \DBmysql $DB */
        global $DB;

        $default_charset = DBConnection::getDefaultCharset();
        $default_collation = DBConnection::getDefaultCollation();
        $default_key_sign = DBConnection::getDefaultPrimaryKeySignOption();

        $table = self::getTable();

        if (!$DB->tableExists($table)) {
            $migration->displayMessage("Installing $table");

            $query = "CREATE TABLE IF NOT EXISTS $table (
                `id` int {$default_key_sign} NOT NULL auto_increment,
                `plugin_actualtime_tasks_id` int {$default_key_sign} NOT NULL DEFAULT '0',
                `users_id` int {$default_key_sign} NOT NULL DEFAULT '0',
                `source_end` TIMESTAMP NULL DEFAULT NULL,
                `source_actiontime` int {$default_key_sign} NOT NULL DEFAULT 0,
                `date_creation` TIMESTAMP NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `plugin_actualtime_tasks_id` (`plugin_actualtime_tasks_id`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB  DEFAULT CHARSET={$default_charset}
            COLLATE={$default_collation} ROW_FORMAT=DYNAMIC;";
            $DB->doQuery($query);
        }
    }
}
