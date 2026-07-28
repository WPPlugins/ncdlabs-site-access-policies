<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Database\Migrations;

use WPAccessPolicyManager\Database\Migration;
use WPAccessPolicyManager\Database\DbDelta;
use WPAccessPolicyManager\Support\TableNames;

final class CreateEmailDomainsTable implements Migration
{
    public function up(): void
    {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        $table = TableNames::emailDomains();

        DbDelta::run("CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            uuid char(36) NOT NULL,
            domain varchar(191) NOT NULL,
            mode varchar(32) NOT NULL DEFAULT 'existing_only',
            settings longtext NULL,
            status varchar(32) NOT NULL DEFAULT 'enabled',
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY uuid (uuid),
            UNIQUE KEY domain (domain)
        ) {$charset};");
    }
}
