<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Database\Migrations;

use WPAccessPolicyManager\Database\Migration;
use WPAccessPolicyManager\Database\DbDelta;
use WPAccessPolicyManager\Support\TableNames;

final class CreateRecoveryTable implements Migration
{
    public function up(): void
    {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        $table = TableNames::recovery();

        DbDelta::run("CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            uuid char(36) NOT NULL,
            recovery_type varchar(64) NOT NULL,
            code_hash varchar(255) NULL,
            token_hash char(64) NULL,
            status varchar(32) NOT NULL DEFAULT 'enabled',
            expires_at datetime NULL,
            used_at datetime NULL,
            metadata longtext NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY uuid (uuid),
            KEY token_hash (token_hash)
        ) {$charset};");
    }
}
