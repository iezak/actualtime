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

use Glpi\Exception\Http\NotFoundHttpException;
use GlpiPlugin\Actualtime\ReportStatistics;

// These reports are built on top of the "reports" plugin
if (!Plugin::isPluginActive('reports') || !class_exists(PluginReportsAutoReport::class)) {
    throw new NotFoundHttpException();
}

$report = new PluginReportsAutoReport(__('ActualTimeUser'));
//Filtro fecha
new PluginReportsDateIntervalCriteria(
    $report,
    'glpi_tickets.closedate',
    __("Close date"),
);
//Filtro user
$choices = [
    0 => __('Technician'),
    1 => __('Requester'),
];
$filter_active = new PluginReportsArrayCriteria(
    $report,
    'glpi_tickets_users.type',
    __('Group by'),
    $choices,
);

$report->displayCriteriasForm();
$report->setColumns([
    new PluginReportsColumnLink(
        'user_id',
        __('User'),
        'User',
        [
            'with_navigate' => true,
        ],
    ),
    new PluginReportsColumnTimestamp(
        'duration',
        __("Total duration"),
    ),
    new PluginReportsColumnTimestamp(
        'totalduration',
        "ActualTime - " . __("Total duration"),
    ),
    new PluginReportsColumnTimestamp(
        'diff',
        __("Duration Diff", "actualtime"),
    ),
    new PluginReportsColumn(
        'diffpercent',
        __("Duration Diff", "actualtime") . " (%)",
    ),
]);
$entities = array_map('intval', Session::getActiveEntities());
$scope = "AND glpi_tickets.entities_id IN (" . (count($entities) ? implode(',', $entities) : '-1') . ")";
$by_requester = (int) $filter_active->getParameterValue() === 1;
$report->delCriteria('glpi_tickets_users.type');
$query = ReportStatistics::userReportSql($by_requester, $scope, $report->addSqlCriteriasRestriction());
$report->setSqlRequest($query);
$report->execute();
