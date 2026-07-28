<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Condition;

/**
 * Stable machine-readable condition reason codes.
 */
enum ConditionReasonCode: string
{
    case HostExactMatch = 'host_exact_match';
    case HostWildcardMatch = 'host_wildcard_match';
    case HostNoMatch = 'host_no_match';
    case PathExactMatch = 'path_exact_match';
    case PathWildcardMatch = 'path_wildcard_match';
    case PathNoMatch = 'path_no_match';
    case CombinedMatch = 'combined_match';
    case CombinedFailed = 'combined_failed';
    case EntireSiteMatch = 'entire_site_match';
    case InvalidCondition = 'invalid_condition';
    case ConfigurationError = 'configuration_error';
    case UnsupportedCondition = 'unsupported_condition';
    case Skipped = 'skipped';
    case SetAllMatched = 'set_all_matched';
    case SetAllFailed = 'set_all_failed';
    case SetAnyMatched = 'set_any_matched';
    case SetAnyFailed = 'set_any_failed';
    case EmptySetAll = 'empty_set_all';
    case EmptySetAny = 'empty_set_any';
}
