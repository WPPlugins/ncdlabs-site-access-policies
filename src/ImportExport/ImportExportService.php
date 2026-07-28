<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\ImportExport;

use WPAccessPolicyManager\Authorization\AccessGroupService;
use WPAccessPolicyManager\Authorization\EmailDomainService;
use WPAccessPolicyManager\Notifications\NotificationService;
use WPAccessPolicyManager\Policy\PolicyRepository;
use WPAccessPolicyManager\Policy\PolicyValidator;
use WPAccessPolicyManager\Support\FeatureUnavailableException;
use WPAccessPolicyManager\Support\SettingsSanitizer;

/**
 * Free: policy export + preview. Full import / settings backup is Premium.
 */
class ImportExportService
{
    public function __construct(
        protected readonly PolicyRepository $policies,
        protected readonly PolicyValidator $validator,
        protected readonly SettingsSanitizer $settingsSanitizer,
        protected readonly NotificationService $notifications,
        protected readonly ?AccessGroupService $groups = null,
        protected readonly ?EmailDomainService $domains = null,
    ) {
    }

    public function export(array $types = ['policies', 'settings']): array
    {
        $payload = [
            'version' => WPAPM_VERSION,
            'exported_at' => gmdate('c'),
            'site' => home_url(),
        ];

        if (in_array('policies', $types, true)) {
            $policies = $this->policies->all();
            $payload['policies'] = array_map(static function (array $p): array {
                unset($p['id']);

                return $p;
            }, $policies);
        }

        return array_merge($payload, $this->exportPremiumExtras($types));
    }

    /**
     * @param list<string> $types
     * @return array<string, mixed>
     */
    protected function exportPremiumExtras(array $types): array
    {
        unset($types);

        return [];
    }

    public function preview(array $payload): array
    {
        $errors = [];
        foreach ($payload['policies'] ?? [] as $index => $policy) {
            if (! is_array($policy) || ! empty($policy['is_default'])) {
                continue;
            }
            foreach ($this->validator->validate($policy) as $error) {
                $errors[] = "Policy #{$index}: {$error}";
            }
        }

        return [
            'policies' => count($payload['policies'] ?? []),
            'access_groups' => count($payload['access_groups'] ?? []),
            'email_domains' => count($payload['email_domains'] ?? []),
            'has_settings' => isset($payload['settings']),
            'conflicts' => $errors,
        ];
    }

    public function import(array $payload, string $mode = 'merge'): array
    {
        unset($payload, $mode);
        throw new FeatureUnavailableException('pro', 'full_import_export');
    }
}
