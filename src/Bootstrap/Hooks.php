<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Bootstrap;

use WPAccessPolicyManager\Admin\AdminApp;
use WPAccessPolicyManager\Admin\DeactivationFeedback;
use WPAccessPolicyManager\Admin\StyleGuide;
use WPAccessPolicyManager\Application\Policy\PolicyReenableService;
use WPAccessPolicyManager\Audit\AuditService;
use WPAccessPolicyManager\Container;
use WPAccessPolicyManager\Database\Migrator;
use WPAccessPolicyManager\Diagnostics\SiteHealth;
use WPAccessPolicyManager\Policy\Enforcement;
use WPAccessPolicyManager\Rest\RestRegistrar;
use WPAccessPolicyManager\Support\Privacy;
use WPAccessPolicyManager\Support\StagingHostDetector;

final class Hooks
{
    public static function register(Container $container): void
    {
        add_action('wp_initialize_site', static function (\WP_Site $site): void {
            Activator::activateNewSite((int) $site->blog_id);
        }, 200);

        $container->set(Enforcement::class, static function (Container $c): Enforcement {
            return new Enforcement($c);
        });

        add_action('init', static function (): void {
            load_plugin_textdomain(
                'ncdlabs-site-access-policies',
                false,
                dirname(WPAPM_PLUGIN_BASENAME) . '/languages'
            );
        }, 0);

        add_action('plugins_loaded', static function () use ($container): void {
            (new Migrator())->run();
            $container->get(\WPAccessPolicyManager\Session\SessionService::class);
        });

        // Public recovery / email-verify tokens as registered query vars (not raw $_GET).
        add_filter('query_vars', static function (array $vars): array {
            $vars[] = 'wpapm_recovery';
            $vars[] = 'wpapm_verify_email';

            return $vars;
        });

        add_action('template_redirect', static function () use ($container): void {
            /** @var Enforcement $enforcement */
            $enforcement = $container->get(Enforcement::class);
            $enforcement->maybeEnforce();
        }, 0);

        // admin-ajax.php never hits template_redirect.
        add_action('admin_init', static function () use ($container): void {
            if (! wp_doing_ajax()) {
                return;
            }
            /** @var Enforcement $enforcement */
            $enforcement = $container->get(Enforcement::class);
            $enforcement->maybeEnforceAjax();
        }, 0);

        add_filter('rest_pre_dispatch', static function ($result, $server, $request) use ($container) {
            /** @var Enforcement $enforcement */
            $enforcement = $container->get(Enforcement::class);

            return $enforcement->filterRestPreDispatch($result, $server, $request);
        }, 10, 3);

        add_action('rest_api_init', static function () use ($container): void {
            (new RestRegistrar($container))->register();
        });

        add_action('admin_menu', static function (): void {
            // Early: create shared ncdLabs folder when this plugin opted in.
            \WPAccessPolicyManager\Support\NcdLabsAdminMenu::ensureParent();
        }, 5);

        add_action('admin_menu', static function () use ($container): void {
            // Later: nest under ncdLabs when the folder exists (ours or another suite plugin).
            (new AdminApp($container))->registerMenu();
        }, 20);

        // Quiet style guide: admin.php?page=wpapm-style-guide — no menu entry.
        (new StyleGuide())->register();

        add_action('admin_enqueue_scripts', static function ($hook) use ($container): void {
            $app = new AdminApp($container);
            $app->enqueueNcdLabsMenuIcon();
            $app->enqueue((string) $hook);
            (new DeactivationFeedback())->enqueue((string) $hook);
        });

        add_filter('admin_body_class', static function (string $classes) use ($container): string {
            return (new AdminApp($container))->bodyClass($classes);
        });

        add_action('wpapm_daily_cleanup', static function () use ($container): void {
            /** @var AuditService $audit */
            $audit = $container->get(AuditService::class);
            $audit->cleanupExpired();
        });

        // Re-enable policies whose timed deactivation has elapsed. Run on every request for reliability.
        add_action('init', static function () use ($container): void {
            /** @var PolicyReenableService $reenable */
            $reenable = $container->get(PolicyReenableService::class);
            $reenable->processDue(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        }, 20);

        add_action(PolicyReenableService::CRON_HOOK, static function () use ($container): void {
            /** @var PolicyReenableService $reenable */
            $reenable = $container->get(PolicyReenableService::class);
            $reenable->processDue(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        }, 10, 0);

        add_filter('site_status_tests', static function (array $tests) use ($container): array {
            return (new SiteHealth($container))->registerTests($tests);
        });

        add_filter('robots_txt', static function (string $output, bool $public) use ($container): string {
            /** @var StagingHostDetector $detector */
            $detector = $container->get(StagingHostDetector::class);
            if ($detector->isNonProductionHost()) {
                return "User-agent: *\nDisallow: /\n";
            }

            return $output;
        }, 10, 2);

        add_action('wp_privacy_personal_data_exporters', [Privacy::class, 'registerExporter']);
        add_action('wp_privacy_personal_data_erasers', [Privacy::class, 'registerEraser']);

        if (defined('WP_CLI') && WP_CLI) {
            require_once WPAPM_PLUGIN_DIR . 'src/Cli/Commands.php';
        }
    }
}
