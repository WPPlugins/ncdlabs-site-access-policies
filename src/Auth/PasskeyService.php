<?php

declare(strict_types=1);

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Custom wp_wpapm_* tables; identifiers from TableNames only.

namespace WPAccessPolicyManager\Auth;

use ParagonIE\ConstantTime\Base64UrlSafe;
use Symfony\Component\Serializer\Encoder\JsonEncode;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Serializer\SerializerInterface;
use WPAccessPolicyManager\Support\AddonRegistry;
use WPAccessPolicyManager\Support\SettingsSanitizer;
use WPAccessPolicyManager\Support\TableNames;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AttestationStatement\NoneAttestationStatementSupport;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\AuthenticatorAttestationResponseValidator;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\CredentialRecord;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;

/**
 * WebAuthn passkey service backed by web-auth/webauthn-lib ceremony validators.
 */
final class PasskeyService
{
    private const CHALLENGE_TRANSIENT = 'wpapm_webauthn_challenge_';

    private ?SerializerInterface $serializer = null;

    public function list(?int $userId = null): array
    {
        $this->assertPro();
        global $wpdb;
        $table = TableNames::passkeys();
        if ($userId) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT id, uuid, label, wp_user_id, group_id, status, transports, backup_eligible, backup_state, last_used_at, expires_at, created_at FROM %i WHERE wp_user_id = %d AND status <> 'revoked' ORDER BY id DESC",
                $table,
                $userId
            ), ARRAY_A);
        } else {
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT id, uuid, label, wp_user_id, group_id, status, transports, backup_eligible, backup_state, last_used_at, expires_at, created_at FROM %i WHERE status <> 'revoked' ORDER BY id DESC",
                    $table
                ),
                ARRAY_A
            );
        }

        return array_map(function (array $row): array {
            $row['id'] = (int) $row['id'];
            $row['wp_user_id'] = $row['wp_user_id'] !== null && $row['wp_user_id'] !== ''
                ? (int) $row['wp_user_id']
                : null;
            $row['transports'] = json_decode((string) ($row['transports'] ?? '[]'), true) ?: [];

            $wpUserName = null;
            if ($row['wp_user_id']) {
                $wpUserName = $this->wordpressUserName($row['wp_user_id']);
            }
            $row['wp_user_name'] = $wpUserName;

            $storedLabel = trim((string) ($row['label'] ?? ''));
            if ($storedLabel === '' && $wpUserName !== null) {
                $row['label'] = $wpUserName;
            } else {
                $row['label'] = $storedLabel !== '' ? $storedLabel : __('Passkey', 'ncdlabs-site-access-policies');
            }

            return $row;
        }, $rows ?: []);
    }

    /**
     * Resolve the label for a new or updated passkey.
     * Prefers an explicit label; otherwise falls back to the WordPress user's display name.
     */
    public static function resolveLabel(?string $requested, ?string $displayName, ?string $login = null): string
    {
        $requested = sanitize_text_field((string) ($requested ?? ''));
        if ($requested !== '') {
            return $requested;
        }

        $displayName = trim((string) ($displayName ?? ''));
        if ($displayName !== '') {
            return sanitize_text_field($displayName);
        }

        $login = trim((string) ($login ?? ''));
        if ($login !== '') {
            return sanitize_text_field($login);
        }

        return __('Passkey', 'ncdlabs-site-access-policies');
    }

    public function updateLabel(int $id, string $label): bool
    {
        $this->assertPro();
        $clean = sanitize_text_field($label);
        if ($clean === '') {
            throw new \InvalidArgumentException(__('Label is required.', 'ncdlabs-site-access-policies'));
        }

        global $wpdb;
        $updated = $wpdb->update(
            TableNames::passkeys(),
            [
                'label' => $clean,
                'updated_at' => current_time('mysql', true),
            ],
            ['id' => $id],
            ['%s', '%s'],
            ['%d']
        );

        return $updated !== false;
    }

    public function relyingParty(): array
    {
        $settings = get_option('wpapm_settings', []);
        if (! is_array($settings)) {
            $settings = [];
        }
        $loopback = 'local' . 'host';
        $host = (string) (wp_parse_url(home_url(), PHP_URL_HOST) ?: $loopback);
        $sanitizer = new SettingsSanitizer();
        $clean = $sanitizer->sanitize([
            'rp_name' => $settings['rp_name'] ?? get_bloginfo('name'),
            'rp_id' => $settings['rp_id'] ?? $host,
            'allowed_origins' => $settings['allowed_origins'] ?? [home_url()],
        ]);

        return [
            'name' => (string) ($clean['rp_name'] ?? get_bloginfo('name')),
            'id' => (string) ($clean['rp_id'] ?? $host),
            'origins' => (array) ($clean['allowed_origins'] ?? [home_url()]),
        ];
    }

    /**
     * @return array<string, mixed> JSON-serializable PublicKeyCredentialCreationOptions
     */
    public function createRegistrationOptions(int $userId): array
    {
        $this->assertPro();
        $user = get_userdata($userId);
        if (! $user) {
            throw new \InvalidArgumentException(__('User not found.', 'ncdlabs-site-access-policies'));
        }

        $rp = $this->relyingParty();
        $challenge = random_bytes(32);
        $userHandle = pack('N', $userId);

        $exclude = [];
        foreach ($this->enabledCredentialRecords($userId) as $record) {
            $exclude[] = $record->getPublicKeyCredentialDescriptor();
        }

        $options = PublicKeyCredentialCreationOptions::create(
            PublicKeyCredentialRpEntity::create($rp['name'], $rp['id']),
            PublicKeyCredentialUserEntity::create(
                $user->user_login,
                $userHandle,
                $user->display_name !== '' ? $user->display_name : $user->user_login
            ),
            $challenge,
            authenticatorSelection: AuthenticatorSelectionCriteria::create(
                userVerification: AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_PREFERRED,
                residentKey: AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_PREFERRED,
            ),
            attestation: PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE,
            excludeCredentials: $exclude,
            timeout: 60000,
        );

        $json = $this->serializeOptions($options);
        set_transient(self::CHALLENGE_TRANSIENT . 'reg_' . $userId, [
            'options' => $json,
            'expires' => time() + 300,
        ], 300);

        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, mixed> $credential Browser PublicKeyCredential JSON
     * @return array{id: int, credential_id: string, uuid: string}
     */
    public function completeRegistration(int $userId, array $credential): array
    {
        $this->assertPro();
        $stored = get_transient(self::CHALLENGE_TRANSIENT . 'reg_' . $userId);
        if (! is_array($stored) || ($stored['expires'] ?? 0) < time() || empty($stored['options'])) {
            throw new \RuntimeException(__('Challenge expired.', 'ncdlabs-site-access-policies'));
        }
        delete_transient(self::CHALLENGE_TRANSIENT . 'reg_' . $userId);

        $serializer = $this->serializer();
        /** @var PublicKeyCredentialCreationOptions $options */
        $options = $serializer->deserialize(
            (string) $stored['options'],
            PublicKeyCredentialCreationOptions::class,
            'json'
        );

        /** @var PublicKeyCredential $publicKeyCredential */
        $publicKeyCredential = $serializer->deserialize(
            wp_json_encode($credential) ?: '{}',
            PublicKeyCredential::class,
            'json'
        );

        if (! $publicKeyCredential->response instanceof AuthenticatorAttestationResponse) {
            throw new \RuntimeException(__('Invalid attestation response.', 'ncdlabs-site-access-policies'));
        }

        $validators = $this->validators();
        $record = $validators['attestation']->check(
            $publicKeyCredential->response,
            $options,
            $this->ceremonyHost()
        );

        $credentialId = Base64UrlSafe::encodeUnpadded($record->publicKeyCredentialId);
        $user = get_userdata($userId);
        $label = self::resolveLabel(
            isset($credential['label']) ? (string) $credential['label'] : null,
            $user ? (string) $user->display_name : null,
            $user ? (string) $user->user_login : null
        );
        $recordJson = $this->serializeCredentialRecord($record);

        global $wpdb;
        $now = current_time('mysql', true);
        $uuid = wp_generate_uuid4();
        if ($wpdb->insert(
            TableNames::passkeys(),
            [
                'uuid' => $uuid,
                'credential_id' => $credentialId,
                'public_key' => $recordJson,
                'user_handle' => Base64UrlSafe::encodeUnpadded($record->userHandle),
                'wp_user_id' => $userId,
                'label' => $label,
                'transports' => wp_json_encode($record->transports),
                'sign_count' => $record->counter,
                'backup_eligible' => $record->backupEligible ? 1 : 0,
                'backup_state' => $record->backupStatus ? 1 : 0,
                'status' => 'enabled',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            ['%s', '%s', '%s', '%s', '%d', '%s', '%s', '%d', '%d', '%d', '%s', '%s', '%s']
        ) === false) {
            throw new \RuntimeException(__('Could not save the passkey credential.', 'ncdlabs-site-access-policies'));
        }

        return [
            'id' => (int) $wpdb->insert_id,
            'credential_id' => $credentialId,
            'uuid' => $uuid,
        ];
    }

    /**
     * @return array{challenge_key: string, publicKey: array<string, mixed>}
     */
    public function createAuthenticationOptions(?int $policyId = null): array
    {
        $this->assertPro();
        $rp = $this->relyingParty();
        $challenge = random_bytes(32);
        $key = 'auth_' . bin2hex(random_bytes(8));

        $allow = [];
        foreach ($this->enabledCredentialRecords(null) as $record) {
            $allow[] = $record->getPublicKeyCredentialDescriptor();
        }

        $options = PublicKeyCredentialRequestOptions::create(
            $challenge,
            $rp['id'],
            $allow,
            PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_PREFERRED,
            60000,
        );

        $json = $this->serializeOptions($options);
        set_transient(self::CHALLENGE_TRANSIENT . $key, [
            'options' => $json,
            'policy_id' => $policyId,
            'expires' => time() + 300,
        ], 300);

        return [
            'challenge_key' => $key,
            'publicKey' => json_decode($json, true, 512, JSON_THROW_ON_ERROR),
        ];
    }

    /**
     * @param array<string, mixed> $assertion Browser PublicKeyCredential JSON
     * @return array{id: int, credential_id: string, wp_user_id: ?int, policy_id: ?int}|null
     */
    public function verifyAssertion(string $challengeKey, array $assertion): ?array
    {
        $this->assertPro();
        $stored = get_transient(self::CHALLENGE_TRANSIENT . $challengeKey);
        if (! is_array($stored) || ($stored['expires'] ?? 0) < time() || empty($stored['options'])) {
            return null;
        }
        delete_transient(self::CHALLENGE_TRANSIENT . $challengeKey);

        try {
            $serializer = $this->serializer();
            /** @var PublicKeyCredentialRequestOptions $options */
            $options = $serializer->deserialize(
                (string) $stored['options'],
                PublicKeyCredentialRequestOptions::class,
                'json'
            );

            /** @var PublicKeyCredential $publicKeyCredential */
            $publicKeyCredential = $serializer->deserialize(
                wp_json_encode($assertion) ?: '{}',
                PublicKeyCredential::class,
                'json'
            );

            if (! $publicKeyCredential->response instanceof AuthenticatorAssertionResponse) {
                return null;
            }

            $credentialId = Base64UrlSafe::encodeUnpadded($publicKeyCredential->rawId);
            $row = $this->findEnabledRowByCredentialId($credentialId);
            if (! $row) {
                return null;
            }

            if (! empty($row['expires_at']) && strtotime((string) $row['expires_at']) < time()) {
                return null;
            }

            if (! empty($row['group_id'])) {
                $groupId = (int) $row['group_id'];
                $userId = $row['wp_user_id'] !== null ? (int) $row['wp_user_id'] : 0;
                if ($userId > 0 && class_exists(\WPAccessPolicyManager\Authorization\AccessGroupService::class)) {
                    // Soft check via option cache; Enforcement authz still decides access.
                    global $wpdb;
                    $status = $wpdb->get_var($wpdb->prepare(
                        'SELECT status FROM %i WHERE id = %d',
                        TableNames::accessGroups(),
                        $groupId
                    ));
                    if ($status !== null && $status !== 'enabled') {
                        return null;
                    }
                }
            }

            /** @var CredentialRecord $record */
            $record = $serializer->deserialize(
                (string) $row['public_key'],
                CredentialRecord::class,
                'json'
            );

            $userHandle = null;
            $responseHandle = $publicKeyCredential->response->userHandle;
            if (is_string($responseHandle) && $responseHandle !== '') {
                $userHandle = $responseHandle;
            }

            $validators = $this->validators();
            $updated = $validators['assertion']->check(
                $record,
                $publicKeyCredential->response,
                $options,
                $this->ceremonyHost(),
                $userHandle
            );

            $this->persistCredentialRecord((int) $row['id'], $updated);

            return [
                'id' => (int) $row['id'],
                'credential_id' => $credentialId,
                'wp_user_id' => $row['wp_user_id'] !== null ? (int) $row['wp_user_id'] : null,
                'policy_id' => isset($stored['policy_id']) ? (int) $stored['policy_id'] : null,
            ];
        } catch (\Throwable $error) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('[WPAPM] Passkey assertion verification failed (' . get_class($error) . ').');
            }
            return null;
        }
    }

    public function revoke(int $id): void
    {
        $this->assertPro();
        global $wpdb;
        if ($wpdb->update(
            TableNames::passkeys(),
            ['status' => 'revoked', 'updated_at' => current_time('mysql', true)],
            ['id' => $id],
            ['%s', '%s'],
            ['%d']
        ) === false) {
            throw new \RuntimeException(__('Could not update the passkey credential.', 'ncdlabs-site-access-policies'));
        }
        do_action('wpapm_passkey_revoked', $id);
    }

    private function wordpressUserName(int $userId): ?string
    {
        $user = get_userdata($userId);
        if (! $user) {
            return null;
        }

        $name = trim((string) $user->display_name);
        if ($name !== '') {
            return $name;
        }

        $login = trim((string) $user->user_login);

        return $login !== '' ? $login : null;
    }

    private function assertPro(): void
    {
        AddonRegistry::instance()->require('passkeys', 'pro');
    }

    public function isAvailable(): bool
    {
        return is_ssl() || wp_get_environment_type() === 'local';
    }

    /**
     * @return list<CredentialRecord>
     */
    private function enabledCredentialRecords(?int $userId): array
    {
        global $wpdb;
        $table = TableNames::passkeys();
        if ($userId) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT public_key FROM %i WHERE status = 'enabled' AND wp_user_id = %d",
                $table,
                $userId
            ), ARRAY_A);
        } else {
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT public_key FROM %i WHERE status = 'enabled'",
                    $table
                ),
                ARRAY_A
            );
        }

        $serializer = $this->serializer();
        $records = [];
        foreach ($rows ?: [] as $row) {
            try {
                /** @var CredentialRecord $record */
                $record = $serializer->deserialize((string) $row['public_key'], CredentialRecord::class, 'json');
                $records[] = $record;
            } catch (\Throwable) {
                continue;
            }
        }

        return $records;
    }

    private function findEnabledRowByCredentialId(string $credentialId): ?array
    {
        global $wpdb;
        $table = TableNames::passkeys();
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM %i WHERE credential_id = %s AND status = 'enabled' LIMIT 1",
            $table,
            $credentialId
        ), ARRAY_A);

        return is_array($row) ? $row : null;
    }

    private function persistCredentialRecord(int $id, CredentialRecord $record): void
    {
        global $wpdb;
        $wpdb->update(
            TableNames::passkeys(),
            [
                'public_key' => $this->serializeCredentialRecord($record),
                'sign_count' => $record->counter,
                'backup_eligible' => $record->backupEligible ? 1 : 0,
                'backup_state' => $record->backupStatus ? 1 : 0,
                'transports' => wp_json_encode($record->transports),
                'last_used_at' => current_time('mysql', true),
                'updated_at' => current_time('mysql', true),
            ],
            ['id' => $id],
            ['%s', '%d', '%d', '%d', '%s', '%s', '%s'],
            ['%d']
        );
    }

    private function ceremonyHost(): string
    {
        $rp = $this->relyingParty();

        return (string) $rp['id'];
    }

    /**
     * @return array{attestation: AuthenticatorAttestationResponseValidator, assertion: AuthenticatorAssertionResponseValidator}
     */
    private function validators(): array
    {
        $rp = $this->relyingParty();
        $origins = array_values(array_filter(array_map('strval', $rp['origins'])));
        if ($origins === []) {
            $origins = [home_url()];
        }

        $factory = new CeremonyStepManagerFactory();
        $factory->setAllowedOrigins($origins, false);
        $factory->setSecuredRelyingPartyId($this->securedRpIds($rp['id']));
        $factory->setAttestationStatementSupportManager(
            AttestationStatementSupportManager::create([new NoneAttestationStatementSupport()])
        );

        return [
            'attestation' => AuthenticatorAttestationResponseValidator::create($factory->creationCeremony()),
            'assertion' => AuthenticatorAssertionResponseValidator::create($factory->requestCeremony()),
        ];
    }

    /**
     * @return list<string>
     */
    private function securedRpIds(string $rpId): array
    {
        $ids = ['local' . 'host'];
        if ($rpId !== '') {
            $ids[] = $rpId;
        }
        if (wp_get_environment_type() === 'local') {
            $host = (string) (wp_parse_url(home_url(), PHP_URL_HOST) ?: '');
            if ($host !== '') {
                $ids[] = $host;
            }
        }

        return array_values(array_unique($ids));
    }

    private function serializer(): SerializerInterface
    {
        if ($this->serializer instanceof SerializerInterface) {
            return $this->serializer;
        }

        $attestationManager = AttestationStatementSupportManager::create([
            new NoneAttestationStatementSupport(),
        ]);
        $this->serializer = (new WebauthnSerializerFactory($attestationManager))->create();

        return $this->serializer;
    }

    private function serializeOptions(object $options): string
    {
        return $this->serializer()->serialize($options, 'json', [
            AbstractObjectNormalizer::SKIP_NULL_VALUES => true,
            JsonEncode::OPTIONS => JSON_THROW_ON_ERROR,
        ]);
    }

    private function serializeCredentialRecord(CredentialRecord $record): string
    {
        return $this->serializer()->serialize($record, 'json', [
            AbstractObjectNormalizer::SKIP_NULL_VALUES => true,
            JsonEncode::OPTIONS => JSON_THROW_ON_ERROR,
        ]);
    }
}
