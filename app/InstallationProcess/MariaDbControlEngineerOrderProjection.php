<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** Read-only SQL shared by current-engineer projections and access scopes. */
final class MariaDbControlEngineerOrderProjection
{
    public static function applicationId(string $prefix, string $case): string
    {
        self::prefix($prefix);
        return "(SELECT eo.application_id FROM `{$prefix}fm2_assignment_order_applications` eo JOIN `{$prefix}fm2_process_events` ee ON ee.id=eo.process_event_id AND ee.installation_case_id=eo.installation_case_id WHERE eo.installation_case_id=$case AND ee.event_type='assignment_order_composition_applied' AND JSON_UNQUOTE(JSON_EXTRACT(ee.payload_json,'$.controlEngineerAssignment'))='signed_order' AND eo.kind IN('initial','new_order') ORDER BY eo.application_sequence DESC LIMIT 1)";
    }

    public static function engineerId(string $prefix, string $case): string
    {
        self::prefix($prefix);
        $application=self::applicationId($prefix,$case);
        return "COALESCE((SELECT ea.control_engineer_user_id FROM `{$prefix}fm2_assignment_order_applications` ea WHERE ea.application_id=$application),(SELECT eh.engineer_user_id FROM `{$prefix}fm2_control_engineer_assignments` eh WHERE eh.installation_case_id=$case ORDER BY eh.assignment_sequence DESC LIMIT 1))";
    }

    private static function prefix(string $prefix): void
    {
        if(preg_match('/^[A-Za-z0-9_]{0,28}$/D',$prefix)!==1)throw new \InvalidArgumentException();
    }
}
