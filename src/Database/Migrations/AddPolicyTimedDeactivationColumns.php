<?php

declare(strict_types=1);

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Custom wp_wpapm_* tables; identifiers from TableNames only.

namespace WPAccessPolicyManager\Database\Migrations;

use WPAccessPolicyManager\Database\Migration;
use WPAccessPolicyManager\Support\TableNames;

final class AddPolicyTimedDeactivationColumns implements Migration
{
    public function up(): void
    {
        global $wpdb;
        $table = TableNames::policies();
        $columns = $wpdb->get_results(
            $wpdb->prepare("SHOW COLUMNS FROM %i LIKE %s", $table, 'reenable_at')
        );
        if ($columns) {
            return;
        }

        $wpdb->query($wpdb->prepare(
            'ALTER TABLE %i ADD COLUMN reenable_at datetime NULL AFTER ends_at',
            $table
        ));
        $wpdb->query($wpdb->prepare(
            'ALTER TABLE %i ADD COLUMN reenable_status varchar(32) NULL AFTER reenable_at',
            $table
        ));
    }
}
