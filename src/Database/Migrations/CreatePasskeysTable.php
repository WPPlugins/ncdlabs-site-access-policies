<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Database\Migrations;

use WPAccessPolicyManager\Database\Migration;
use WPAccessPolicyManager\Database\DbDelta;
use WPAccessPolicyManager\Support\TableNames;

final class CreatePasskeysTable implements Migration
{
    public function up(): void
    {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        $table = TableNames::passkeys();

        DbDelta::run("CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            uuid char(36) NOT NULL,
            credential_id varchar(1024) NOT NULL,
            public_key longtext NOT NULL,
            user_handle varchar(255) NULL,
            wp_user_id bigint(20) unsigned NULL,
            group_id bigint(20) unsigned NULL,
            label varchar(191) NULL,
            transports text NULL,
            sign_count bigint(20) unsigned NOT NULL DEFAULT 0,
            backup_eligible tinyint(1) NOT NULL DEFAULT 0,
            backup_state tinyint(1) NOT NULL DEFAULT 0,
            status varchar(32) NOT NULL DEFAULT 'enabled',
            expires_at datetime NULL,
            last_used_at datetime NULL,
            notes text NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY uuid (uuid),
            KEY credential_id (credential_id(191)),
            KEY wp_user_id (wp_user_id)
        ) {$charset};");
    }
}
