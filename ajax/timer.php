<?php

/**
 * -------------------------------------------------------------------------
 * ActualTime plugin for GLPI
 * Copyright (C) 2018-2026 by the TICGAL Team.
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
 * along with ActualTime. If not, see <http://www.gnu.org/licenses/>.
 * -------------------------------------------------------------------------
 * @package   ActualTime
 * @author    the TICGAL team
 * @copyright Copyright (c) 2018-2026 TICGAL team
 * @license   AGPL License 3.0 or (at your option) any later version
 *            http://www.gnu.org/licenses/agpl-3.0-standalone.html
 * @link      https://www.tic.gal/
 * @since     2018
 * -------------------------------------------------------------------------
 */

use Glpi\Application\View\TemplateRenderer;
use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\RichText\UserMention;
use GlpiPlugin\Actualtime\TimerState;
use GlpiPlugin\Actualtime\Task;

header("Content-Type: text/html; charset=UTF-8");
Html::header_nocache();

if (Session::getLoginUserID() === false || !isset($_SESSION['glpiactiveprofile'])) {
    http_response_code(204);
    exit;
}

/** @var \Glpi\Config\ConfigContainer $CFG_GLPI */
global $CFG_GLPI;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST["action"])) {
    header('Content-Type: application/json; charset=UTF-8');
    $task_id = (int) ($_POST["task_id"] ?? 0);
    $itemtype = $_POST["itemtype"] ?? '';
    if ($task_id <= 0 || !Task::isAllowedItemtype($itemtype)) {
        http_response_code(400);
        exit;
    }
    switch ($_POST["action"]) {
        case 'start':
            $result = Task::startTimer($task_id, $itemtype, Task::WEB);
            echo json_encode($result);
            break;
        case 'end':
            $result = Task::stopTimer($task_id, $itemtype, Task::WEB);
            echo json_encode($result);
            break;
        case 'pause':
            $result = Task::pauseTimer($task_id, $itemtype, Task::WEB);
            echo json_encode($result);
            break;
        default:
            // SEC-09: the unused 'count' action was removed; unknown actions are rejected
            http_response_code(400);
            exit;
    }
} elseif (isset($_GET['segments'])) {
    $type = $_GET['itemtype'] ?? null;
    $task_id = $_GET['task_id'] ?? null;
    try {
        TimerState::taskContext($type, $task_id);
    } catch (InvalidArgumentException | RuntimeException $error) {
        throw new AccessDeniedHttpException();
    }
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['segment' => Task::getSegment((int) $task_id, $type)]);
} elseif (isset($_GET['footer'])) {
    $raw = $_GET['watch'] ?? '';
    $watch = is_string($raw) && strlen($raw) <= 16384 ? json_decode($raw, true) : [];
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(TimerState::footerData(is_array($watch) ? $watch : []));
} elseif (isset($_GET['showform'])) {
    $task_id = $_GET['task_id'] ?? null;
    $itemtype = $_GET['itemtype'] ?? null;
    try {
        ['task' => $item, 'parent' => $parent] = TimerState::taskContext($itemtype, $task_id);
    } catch (InvalidArgumentException | RuntimeException $error) {
        throw new AccessDeniedHttpException();
    }
    $task_id = $item->getID();
    $parent_id = $parent->getID();
    echo  "<div class='modal-header'>";
    echo "<h4 class='modal-title'>" . __s('Update of a task') . "</h4>";
    echo "<button type='button' class='btn-close' data-bs-dismiss='modal' aria-label='" . __s("Close") . "'>";
    echo "</button>";
    echo "</div>";
    echo "<div class='modal-body'>";
    echo "<div class='center'>";
    $url = Task::getRedirectURL($parent, (int) $parent_id);
    echo "<a class='btn btn-outline-secondary' href='" . htmlescape($url) . "'>";
    echo "<i class='ti ti-eye'></i><span>" . __s("View this item in its context") . "</span></a>";
    echo "</div><hr>";
    if ($item instanceof CommonITILTask && $parent instanceof CommonITILObject) {
        // Same context as the core timeline (ajax/timeline.php), required by form_task.html.twig
        TemplateRenderer::getInstance()->display('components/itilobject/timeline/form_task.html.twig', [
            'item'               => $parent,
            'subitem'            => $item,
            'mention_options'    => UserMention::getMentionOptions($parent),
            'has_pending_reason' => PendingReason_Item::getForItem($parent) !== false,
            'params'             => ['parent' => $parent],
        ]);
    } else {
        // Project task
        $item->showForm($task_id, $item instanceof PlanningExternalEvent ? [] : ['parent' => $parent]);
    }
    echo "</div>";
}
