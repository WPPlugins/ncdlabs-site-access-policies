<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Authorization;

enum AuthorizationDecisionStatus: string
{
    case Authorized = 'authorized';
    case Denied = 'denied';
    case NotApplicable = 'not_applicable';
    case UnsupportedConfiguration = 'unsupported_configuration';
    case InvalidConfiguration = 'invalid_configuration';
    case Error = 'error';
}
