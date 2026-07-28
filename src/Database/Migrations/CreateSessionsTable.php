<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Database\Migrations;

use WPAccessPolicyManager\Database\Migration;
use WPAccessPolicyManager\Database\DbDelta;
use WPAccessPolicyManager\Support\TableNames;

final class CreateSessionsTable implements Migration
{
    public function up(): void
    {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        $table = TableNames::sessions();

        DbDelta::run("CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            token_hash char(64) NOT NULL,
            policy_id bigint(20) unsigned NULL,
            session_type varchar(64) NOT NULL,
            auth_method varchar(64) NOT NULL,
            wp_user_id bigint(20) unsigned NULL,
            credential_id varchar(191) NULL,
            ip_address varchar(45) NULL,
            user_agent text NULL,
            created_at datetime NOT NULL,
            last_activity_at datetime NOT NULL,
            expires_at datetime NOT NULL,
            revoked_at datetime NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY token_hash (token_hash),
            KEY expires (expires_at),
            KEY wp_user_id (wp_user_id)
        ) {$charset};");
    }
}
