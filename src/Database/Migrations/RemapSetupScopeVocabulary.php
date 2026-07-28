<?php

declare(strict_types=1);

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Custom wp_wpapm_* tables; identifiers from TableNames only.

namespace WPAccessPolicyManager\Database\Migrations;

use WPAccessPolicyManager\Database\Migration;
use WPAccessPolicyManager\Domain\Policy\ScopeType;
use WPAccessPolicyManager\Support\TableNames;

/**
 * Rewrite setup-wizard scope ids (`path` / `hostname` / `hostname_path`) to ScopeMatcher vocabulary.
 */
final class RemapSetupScopeVocabulary implements Migration
{
    public function up(): void
    {
        global $wpdb;
        $table = TableNames::policies();

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, scope_type, scope_value FROM %i WHERE scope_type IN ('path', 'hostname', 'hostname_path')",
                $table
            ),
            ARRAY_A
        );

        foreach ($rows ?: [] as $row) {
            $id = (int) ($row['id'] ?? 0);
            $from = (string) ($row['scope_type'] ?? '');
            $value = (string) ($row['scope_value'] ?? '');
            if ($id <= 0 || $from === '') {
                continue;
            }
            $to = ScopeType::mapSetupAlias($from, $value);
            if ($to === $from) {
                continue;
            }
            $wpdb->update(
                $table,
                ['scope_type' => $to],
                ['id' => $id],
                ['%s'],
                ['%d']
            );
        }
    }
}
