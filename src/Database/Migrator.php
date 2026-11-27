<?php

declare(strict_types=1);

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Custom wp_wpapm_* tables; identifiers from TableNames only.

namespace WPAccessPolicyManager\Database;

use WPAccessPolicyManager\Database\Migrations\CreateAccessGroupTables;
use WPAccessPolicyManager\Database\Migrations\CreateAppearanceTable;
use WPAccessPolicyManager\Database\Migrations\CreateAuditTable;
use WPAccessPolicyManager\Database\Migrations\CreateAuthorizedUsersTable;
use WPAccessPolicyManager\Database\Migrations\CreateEmailDomainsTable;
use WPAccessPolicyManager\Database\Migrations\CreatePasskeysTable;
use WPAccessPolicyManager\Database\Migrations\CreatePasswordsTable;
use WPAccessPolicyManager\Database\Migrations\CreatePoliciesTable;
use WPAccessPolicyManager\Database\Migrations\CreateRecoveryTable;
use WPAccessPolicyManager\Database\Migrations\CreateSessionsTable;
use WPAccessPolicyManager\Database\Migrations\AddSessionIdleTimeoutColumn;
use WPAccessPolicyManager\Database\Migrations\AddPolicyPasswordIdColumn;
use WPAccessPolicyManager\Database\Migrations\AddPolicyTimedDeactivationColumns;
use WPAccessPolicyManager\Database\Migrations\RemapSetupScopeVocabulary;
use WPAccessPolicyManager\Support\TableNames;

final class Migrator
{
    /** @var list<class-string<Migration>> */
    private array $migrations = [
        CreatePoliciesTable::class,
        CreatePasswordsTable::class,
        CreatePasskeysTable::class,
        CreateSessionsTable::class,
        CreateAuditTable::class,
        CreateAccessGroupTables::class,
        CreateEmailDomainsTable::class,
        CreateAppearanceTable::class,
        CreateRecoveryTable::class,
        CreateAuthorizedUsersTable::class,
        AddSessionIdleTimeoutColumn::class,
        AddPolicyPasswordIdColumn::class,
        RemapSetupScopeVocabulary::class,
        AddPolicyTimedDeactivationColumns::class,
    ];

    public function run(): void
    {
        $current = (int) get_option('wpapm_db_version', 0);
        $target = count($this->migrations);

        if ($current >= $target) {
            return;
        }

        // Create* migrations load upgrade.php via Database\DbDelta::run()
        // (require_once + immediate dbDelta call — documented WP exception).
        for ($index = $current; $index < $target; $index++) {
            $migration = new $this->migrations[$index]();
            $migration->up();
        }

        update_option('wpapm_db_version', $target);
    }

    public function seedDefaults(): void
    {
        global $wpdb;
        $table = TableNames::policies();
        $count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}"); // phpcs:ignore

        if ($count > 0) {
            return;
        }

        $now = current_time('mysql', true);
        $wpdb->insert(
            $table,
            [
                'uuid' => wp_generate_uuid4(),
                'name' => 'Default Policy',
                'status' => 'enabled',
                'is_default' => 1,
                'sort_order' => 999999,
                'scope_type' => 'entire_site',
                'scope_value' => '',
                'auth_methods' => wp_json_encode([]),
                'auth_mode' => 'any',
                'authz' => wp_json_encode(['mode' => 'allow_all']),
                'behavior' => wp_json_encode([
                    'default_action' => 'allow',
                    'session_duration' => 86400,
                    'idle_timeout' => 3600,
                ]),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            ['%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s']
        );
    }

    public function dropAll(): void
    {
        global $wpdb;
        $tables = [
            TableNames::policies(),
            TableNames::policyRevisions(),
            TableNames::passwords(),
            TableNames::passkeys(),
            TableNames::sessions(),
            TableNames::audit(),
            TableNames::accessGroups(),
            TableNames::accessGroupMembers(),
            TableNames::emailDomains(),
            TableNames::appearanceProfiles(),
            TableNames::recovery(),
            TableNames::authorizedUsers(),
        ];

        foreach ($tables as $table) {
            $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $table));
        }

        delete_option('wpapm_db_version');
        delete_option('wpapm_version');
        delete_option('wpapm_license');
        delete_option('wpapm_settings');
        delete_option('wpapm_onboarding');
        delete_option('wpapm_welcome_seen');
        delete_option('wpapm_language_pack_locale');
        delete_option('wpapm_ncdlabs_admin_menu');
        delete_option('wpapm_review_prompt');
    }
}
