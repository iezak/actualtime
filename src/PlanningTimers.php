<?php

/**
 * Timers for standalone GLPI PlanningExternalEvent items.
 * Based on ActualTime, Copyright (C) 2018-2025 TICGAL Team.
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace GlpiPlugin\Actualtime;

use CommonDBTM;
use Ajax;
use Glpi\Application\View\TemplateRenderer;
use Planning;
use PlanningExternalEvent;
use Session;

class PlanningTimers
{
    /** Match the planner's owner/guest/group visibility, as well as entity rights. */
    public static function canRead(CommonDBTM $event): bool
    {
        global $DB;
        return $event->can($event->getID(), READ)
            && (bool)$DB->request([
                'SELECT' => ['id'],
                'FROM' => PlanningExternalEvent::getTable(),
                'WHERE' => ['id' => $event->getID()] + PlanningExternalEvent::getVisibilityCriteria(),
                'LIMIT' => 1,
            ])->current();
    }

    public static function showEditor(PlanningExternalEvent $event): void
    {
        global $CFG_GLPI;
        $id = (int) $event->getID();
        if (!Sourcetimer::canModify(PlanningExternalEvent::class, $id)) {
            return;
        }
        $suffix = $id . '_' . mt_rand();
        $editor = 'actualtime_planning_editor_' . $suffix;
        $button = 'actualtime_planning_modify_' . $suffix;
        TemplateRenderer::getInstance()->display('@actualtime/timer/planning_editor.html.twig', [
            'task_id' => $id, 'button' => $button, 'editor' => $editor,
        ]);
        $query = http_build_query(['itemtype' => PlanningExternalEvent::class, 'task_id' => $id]);
        echo Ajax::createIframeModalWindow($editor, $CFG_GLPI['root_doc'] . '/plugins/actualtime/ajax/changetimer.php?' . $query, [
            'display' => false,
            'reloadonclose' => false,
            'dialog_class' => 'modal-xl',
            'title' => __('Modify timers', 'actualtime'),
        ]);
    }

    /** Closing/reassigning/backgrounding the native event closes only its active period. */
    public static function preUpdate(CommonDBTM $event): CommonDBTM
    {
        if (isset($event->input['plugin_actualtime'])) {
            return $event;
        }
        $changed_owner = isset($event->input['users_id']) && (int)$event->input['users_id'] !== (int)$event->fields['users_id'];
        $done = isset($event->input['state']) && (int)$event->input['state'] === Planning::DONE;
        $background = !empty($event->input['background']);
        if (($changed_owner || $done || $background) && Task::checkTimerActive($event->getID(), $event->getType())) {
            $result = Task::pauseTimer($event->getID(), $event->getType(), Task::AUTO);
            if (($result['type'] ?? '') !== 'info') {
                $event->input = [];
                Session::addMessageAfterRedirect($result['message'], false, ERROR);
            }
        }
        return $event;
    }

    /** Purging an event removes its own periods and correction sources only. */
    public static function purge(CommonDBTM $event): void
    {
        global $DB;
        $where = ['itemtype' => PlanningExternalEvent::class, 'items_id' => (int)$event->getID()];
        $ids = [];
        foreach ($DB->request(['SELECT' => ['id'], 'FROM' => Task::getTable(), 'WHERE' => $where]) as $row) {
            $ids[] = (int)$row['id'];
        }
        if ($ids) {
            $DB->delete(Sourcetimer::getTable(), ['plugin_actualtime_tasks_id' => $ids]);
        }
        $DB->delete(Task::getTable(), $where);
    }
}
