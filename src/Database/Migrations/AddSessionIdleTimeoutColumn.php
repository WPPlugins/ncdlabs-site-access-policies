<?php

declare(strict_types=1);

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Custom wp_wpapm_* tables; identifiers from TableNames only.

namespace WPAccessPolicyManager\Database\Migrations;

use WPAccessPolicyManager\Database\Migration;
use WPAccessPolicyManager\Support\TableNames;

final class AddSessionIdleTimeoutColumn implements Migration
{
    public function up(): void
    {
        global $wpdb;
        $table = TableNames::sessions();
        $column = $wpdb->get_results($wpdb->prepare("SHOW COLUMNS FROM %i LIKE %s", $table, 'idle_timeout'));
        if ($column) {
            return;
        }

        $wpdb->query($wpdb->prepare(
            'ALTER TABLE %i ADD COLUMN idle_timeout int unsigned NOT NULL DEFAULT 3600 AFTER expires_at',
            $table
        ));
    }
}
