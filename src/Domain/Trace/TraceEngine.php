<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Trace;

/**
 * Which subsystem emitted a trace event.
 */
enum TraceEngine: string
{
    case Decision = 'decision';
    case Policy = 'policy';
    case Condition = 'condition';
    case Authentication = 'authentication';
    case Authorization = 'authorization';
    case Challenge = 'challenge';
    case Simulation = 'simulation';
}
