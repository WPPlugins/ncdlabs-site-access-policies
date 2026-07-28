<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Pepper;

/**
 * Canonical PePper pose identifiers (map to approved assets via PepperPoseRegistry).
 */
enum PepperPoseId: string
{
    case Welcome = 'welcome';
    case Wizard = 'wizard';
    case Success = 'success';
    case Celebrating = 'celebrating';
    case Protected = 'protected';
    case Inspect = 'inspect';
    case Searching = 'searching';
    case Checklist = 'checklist';
    case Working = 'working';
    case Waiting = 'waiting';
    case Explain = 'explain';
    case Thinking = 'thinking';
    case Pointing = 'pointing';
    case Concerned = 'concerned';
    case Warning = 'warning';
    case Defending = 'defending';
    case StandingBy = 'standingBy';
    case OnTheWay = 'onTheWay';
}
