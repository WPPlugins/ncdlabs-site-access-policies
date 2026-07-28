<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Database\Migrations;

use WPAccessPolicyManager\Database\Migration;
use WPAccessPolicyManager\Database\DbDelta;
use WPAccessPolicyManager\Support\TableNames;

final class CreateAuditTable implements Migration
{
    public function up(): void
    {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        $table = TableNames::audit();

        DbDelta::run("CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            event_type varchar(64) NOT NULL,
            severity varchar(16) NOT NULL DEFAULT 'info',
            actor varchar(191) NULL,
            subject varchar(191) NULL,
            policy_id bigint(20) unsigned NULL,
            user_id bigint(20) unsigned NULL,
            credential_id varchar(191) NULL,
            ip_address varchar(45) NULL,
            user_agent text NULL,
            result varchar(32) NULL,
            reason text NULL,
            metadata longtext NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY event_type (event_type),
            KEY created_at (created_at)
        ) {$charset};");
    }
}
