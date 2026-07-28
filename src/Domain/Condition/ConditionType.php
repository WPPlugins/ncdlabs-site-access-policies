<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Condition;

/**
 * Condition kinds used by snapshots and ConditionEngine evaluation.
 */
enum ConditionType: string
{
    case EntireSite = 'entire_site';
    case Hostname = 'hostname';
    case Path = 'path';
    case HostnameAndPath = 'hostname_and_path';
    case EmailDomain = 'email_domain';
    case User = 'user';
    case Role = 'role';
    case Capability = 'capability';
    case IpRange = 'ip_range';
    case TimeWindow = 'time_window';
    case RequestHeader = 'request_header';
    case RestRoute = 'rest_route';
    case HttpMethod = 'http_method';
    case QueryParameter = 'query_parameter';
    case Country = 'country';
    case DeviceTrust = 'device_trust';
}
