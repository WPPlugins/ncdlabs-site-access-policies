<?php

declare(strict_types=1);

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Custom wp_wpapm_* tables; identifiers from TableNames only.

namespace WPAccessPolicyManager\Database\Migrations;

use WPAccessPolicyManager\Database\Migration;
use WPAccessPolicyManager\Support\TableNames;

/**
 * Policies optionally reference one vault password (password_id).
 * One vault password may be shared by many policies.
 * Migrates legacy passwords.policy_id bindings onto policies.password_id.
 */
final class AddPolicyPasswordIdColumn implements Migration
{
    public function up(): void
    {
        global $wpdb;
        $policies = TableNames::policies();
        $passwords = TableNames::passwords();

        $column = $wpdb->get_results($wpdb->prepare("SHOW COLUMNS FROM %i LIKE %s", $policies, 'password_id'));
        if (! $column) {
            $wpdb->query($wpdb->prepare(
                'ALTER TABLE %i ADD COLUMN password_id bigint(20) unsigned NULL AFTER auth_mode',
                $policies
            ));
            $wpdb->query($wpdb->prepare(
                'ALTER TABLE %i ADD KEY password_id (password_id)',
                $policies
            ));
        }

        // Backfill from legacy password→policy ownership (first wins if multiples).
        $legacy = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT id, policy_id FROM %i WHERE policy_id IS NOT NULL AND status = %s ORDER BY id ASC',
                $passwords,
                'enabled'
            ),
            ARRAY_A
        );

        foreach ($legacy ?: [] as $row) {
            $passwordId = (int) $row['id'];
            $policyId = (int) $row['policy_id'];
            if ($passwordId <= 0 || $policyId <= 0) {
                continue;
            }
            $existing = $wpdb->get_var($wpdb->prepare(
                'SELECT password_id FROM %i WHERE id = %d',
                $policies,
                $policyId
            ));
            if ($existing !== null && (int) $existing > 0) {
                continue;
            }
            $wpdb->update(
                $policies,
                ['password_id' => $passwordId],
                ['id' => $policyId],
                ['%d'],
                ['%d']
            );
        }

        // Clear legacy ownership column; association now lives on policies.
        $wpdb->query($wpdb->prepare('UPDATE %i SET policy_id = NULL WHERE policy_id IS NOT NULL', $passwords));
    }
}
