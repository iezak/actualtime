<?php

namespace GlpiPlugin\Actualtime;

require __DIR__ . '/../../src/ReportStatistics.php';

// Resolve the timer table without booting a GLPI database for the SQL fixture.
final class Task
{
    public static function getTable(): string
    {
        return 'glpi_plugin_actualtime_tasks';
    }
}

$scope = 'AND glpi_tickets.entities_id IN (1)';
$date = "AND glpi_tickets.closedate >= '2025-01-01 00:00:00' AND glpi_tickets.closedate <= '2025-01-31 23:59:59'";
echo json_encode([
    'tickets' => ReportStatistics::ticketReportSql($scope, ''),
    'technicians' => ReportStatistics::userReportSql(false, $scope, ''),
    'requesters' => ReportStatistics::userReportSql(true, $scope, ''),
    'date' => ReportStatistics::ticketReportSql($scope, $date),
    'requester' => ReportStatistics::ticketReportSql($scope, 'AND glpi_tickets_users.users_id = 100'),
    'no_entity' => ReportStatistics::ticketReportSql('AND glpi_tickets.entities_id IN (99)', ''),
    'tech_date' => ReportStatistics::userReportSql(false, $scope, $date),
    'requester_date' => ReportStatistics::userReportSql(true, $scope, $date),
], JSON_THROW_ON_ERROR);
