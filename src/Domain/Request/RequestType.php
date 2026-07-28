<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Request;

enum RequestType: string
{
    case Front = 'front';
    case Rest = 'rest';
    case Ajax = 'ajax';
    case Admin = 'admin';
    case Cron = 'cron';
    case XmlRpc = 'xmlrpc';
    case Cli = 'cli';
}
