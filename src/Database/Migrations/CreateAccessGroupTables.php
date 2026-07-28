<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Database\Migrations;

use WPAccessPolicyManager\Database\Migration;
use WPAccessPolicyManager\Database\DbDelta;
use WPAccessPolicyManager\Support\TableNames;

final class CreateAccessGroupTables implements Migration
{
    public function up(): void
    {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        $groups = TableNames::accessGroups();
        $members = TableNames::accessGroupMembers();

        DbDelta::run("CREATE TABLE {$groups} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            uuid char(36) NOT NULL,
            name varchar(191) NOT NULL,
            description text NULL,
            status varchar(32) NOT NULL DEFAULT 'enabled',
            expires_at datetime NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY uuid (uuid)
        ) {$charset};");

        DbDelta::run("CREATE TABLE {$members} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            group_id bigint(20) unsigned NOT NULL,
            member_type varchar(64) NOT NULL,
            member_value varchar(255) NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY group_id (group_id),
            KEY member_lookup (member_type, member_value)
        ) {$charset};");
    }
}
