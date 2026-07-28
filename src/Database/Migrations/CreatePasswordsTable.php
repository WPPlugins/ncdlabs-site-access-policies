<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Database\Migrations;

use WPAccessPolicyManager\Database\Migration;
use WPAccessPolicyManager\Database\DbDelta;
use WPAccessPolicyManager\Support\TableNames;

final class CreatePasswordsTable implements Migration
{
    public function up(): void
    {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        $table = TableNames::passwords();

        DbDelta::run("CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            uuid char(36) NOT NULL,
            name varchar(191) NOT NULL,
            password_hash varchar(255) NOT NULL,
            status varchar(32) NOT NULL DEFAULT 'enabled',
            policy_id bigint(20) unsigned NULL,
            group_id bigint(20) unsigned NULL,
            expires_at datetime NULL,
            last_used_at datetime NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY uuid (uuid)
        ) {$charset};");
    }
}
