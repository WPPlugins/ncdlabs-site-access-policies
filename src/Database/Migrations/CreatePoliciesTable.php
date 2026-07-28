<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Database\Migrations;

use WPAccessPolicyManager\Database\Migration;
use WPAccessPolicyManager\Database\DbDelta;
use WPAccessPolicyManager\Support\TableNames;

final class CreatePoliciesTable implements Migration
{
    public function up(): void
    {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        $policies = TableNames::policies();
        $revisions = TableNames::policyRevisions();

        DbDelta::run("CREATE TABLE {$policies} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            uuid char(36) NOT NULL,
            name varchar(191) NOT NULL,
            status varchar(32) NOT NULL DEFAULT 'draft',
            is_default tinyint(1) NOT NULL DEFAULT 0,
            sort_order int NOT NULL DEFAULT 0,
            scope_type varchar(64) NOT NULL,
            scope_value text NOT NULL,
            auth_methods longtext NOT NULL,
            auth_mode varchar(32) NOT NULL DEFAULT 'any',
            authz longtext NOT NULL,
            behavior longtext NOT NULL,
            observe_only tinyint(1) NOT NULL DEFAULT 0,
            starts_at datetime NULL,
            ends_at datetime NULL,
            created_by bigint(20) unsigned NULL,
            updated_by bigint(20) unsigned NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY uuid (uuid),
            KEY status_sort (status, sort_order)
        ) {$charset};");

        DbDelta::run("CREATE TABLE {$revisions} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            policy_id bigint(20) unsigned NOT NULL,
            revision_number int NOT NULL,
            snapshot longtext NOT NULL,
            change_notes text NULL,
            author_id bigint(20) unsigned NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY policy_rev (policy_id, revision_number)
        ) {$charset};");
    }
}
