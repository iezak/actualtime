<?php

namespace GlpiPlugin\Actualtime;

use Glpi\Application\View\TemplateRenderer;

final class ManualTimerEditor
{
    public static function show(string $itemtype, int $items_id): void
    {
        global $DB;
        $task = ManualTimer::getEditableTask($itemtype, $items_id);
        $timers = iterator_to_array($DB->request([
            'FROM' => Task::getTable(),
            'WHERE' => ['itemtype' => $itemtype, 'items_id' => $items_id, 'NOT' => ['actual_begin' => null]],
            'ORDER' => ['actual_begin', 'id'],
        ]));
        $draft = $_SESSION['plugin_actualtime_manualtimer'][$itemtype][$items_id] ?? [];
        unset($_SESSION['plugin_actualtime_manualtimer'][$itemtype][$items_id]);
        $editDraft = $_SESSION['plugin_actualtime_edittimers'][$itemtype][$items_id] ?? [];
        unset($_SESSION['plugin_actualtime_edittimers'][$itemtype][$items_id]);
        $staleDraft = false;
        foreach ($timers as &$timer) {
            $id = (int) $timer['id'];
            if (!isset($editDraft['original_begin'][$id])) {
                continue;
            }
            if (
                $editDraft['original_begin'][$id] !== $timer['actual_begin']
                || ($editDraft['original_end'][$id] ?? '') !== (string) $timer['actual_end']
            ) {
                $staleDraft = true;
                continue;
            }
            $timer['draft_begin'] = $editDraft['actual_begin'][$id] ?? $timer['actual_begin'];
            $timer['draft_end'] = $editDraft['actual_end'][$id] ?? $timer['actual_end'];
        }
        unset($timer);
        TemplateRenderer::getInstance()->display('@actualtime/forms/london_timers.html.twig', [
            'itemtype' => $itemtype,
            'items_id' => $items_id,
            'timers' => $timers,
            'technician' => getUserName(ManualTimer::getTechnician($task)),
            'draft' => $draft,
            'stale_draft' => $staleDraft,
        ]);
    }

    public static function showDeletion(string $itemtype, int $items_id, array $timer): void
    {
        TemplateRenderer::getInstance()->display('@actualtime/forms/london_timer_delete.html.twig', [
            'itemtype' => $itemtype,
            'items_id' => $items_id,
            'timer' => $timer,
        ]);
    }
}
