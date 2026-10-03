<?php

declare(strict_types=1);

namespace WPAccessPolicyManager;

if (! defined('ABSPATH')) {
    exit;
}

use WPAccessPolicyManager\Appearance\AppearanceService;
use WPAccessPolicyManager\Audit\AuditService;
use WPAccessPolicyManager\Auth\ChallengeAuthenticationService;
use WPAccessPolicyManager\Auth\PasswordService;
use WPAccessPolicyManager\Auth\PasskeyService;
use WPAccessPolicyManager\Authorization\AccessGroupService;
use WPAccessPolicyManager\Authorization\AuthorizationService;
use WPAccessPolicyManager\Authorization\EmailDomainService;
use WPAccessPolicyManager\Cloud\CloudClient;
use WPAccessPolicyManager\Diagnostics\CriticalAlertService;
use WPAccessPolicyManager\Diagnostics\DashboardService;
use WPAccessPolicyManager\Diagnostics\DiagnosticsService;
use WPAccessPolicyManager\Diagnostics\PolicyRepositoryMutationAdapter;
use WPAccessPolicyManager\Enterprise\ComplianceService;
use WPAccessPolicyManager\Enterprise\IdentityProviderRegistry;
use WPAccessPolicyManager\Enterprise\ScimService;
use WPAccessPolicyManager\Enterprise\SiemService;
use WPAccessPolicyManager\ImportExport\ImportExportService;
use WPAccessPolicyManager\Licensing\Edition;
use WPAccessPolicyManager\Licensing\LicenseService;
use WPAccessPolicyManager\Multisite\MultisiteService;
use WPAccessPolicyManager\Notifications\NotificationService;
use WPAccessPolicyManager\Application\Condition\BuiltInConditionFactory;
use WPAccessPolicyManager\Application\Condition\ConditionEnginePolicyMatchPort;
use WPAccessPolicyManager\Application\Condition\ConditionRegistry;
use WPAccessPolicyManager\Application\Condition\DefaultConditionEngine;
use WPAccessPolicyManager\Application\Condition\ScopeConditionSetFactory;
use WPAccessPolicyManager\Application\Decision\ConditionEngine;
use WPAccessPolicyManager\Application\Decision\DecisionEngine;
use WPAccessPolicyManager\Application\Decision\DefaultDecisionEngine;
use WPAccessPolicyManager\Application\Policy\DefaultPolicyEvaluator;
use WPAccessPolicyManager\Application\Policy\PolicyEvaluator;
use WPAccessPolicyManager\Application\Policy\PolicyMatchPort;
use WPAccessPolicyManager\Application\Policy\PolicyReenableService;
use WPAccessPolicyManager\Application\Policy\PolicySnapshotRepository;
use WPAccessPolicyManager\Application\Authentication\AuthenticationEvaluationPort;
use WPAccessPolicyManager\Application\Authentication\AuthenticationManager;
use WPAccessPolicyManager\Application\Authentication\AuthenticationManagerEvaluationAdapter;
use WPAccessPolicyManager\Application\Authentication\AuthenticationMethodRegistry;
use WPAccessPolicyManager\Application\Authentication\DefaultAuthenticationManager;
use WPAccessPolicyManager\Application\Authentication\PasskeyAuthenticationMethod;
use WPAccessPolicyManager\Application\Authentication\PasswordAuthenticationMethod;
use WPAccessPolicyManager\Application\Authentication\WordpressLoginAuthenticationMethod;
use WPAccessPolicyManager\Application\Authorization\AuthorizationEvaluationPort;
use WPAccessPolicyManager\Application\Authorization\AuthorizationIdentityFactory;
use WPAccessPolicyManager\Application\Authorization\AuthorizationManager;
use WPAccessPolicyManager\Application\Authorization\AuthorizationManagerEvaluationAdapter;
use WPAccessPolicyManager\Application\Authorization\AuthorizationRuleRegistry;
use WPAccessPolicyManager\Application\Authorization\BuiltInAuthorizationRuleFactory;
use WPAccessPolicyManager\Application\Authorization\DefaultAuthorizationManager;
use WPAccessPolicyManager\Application\Session\SessionVerificationPort;
use WPAccessPolicyManager\Application\Simulation\DefaultPolicySimulationService;
use WPAccessPolicyManager\Application\Simulation\PolicySimulationService;
use WPAccessPolicyManager\Application\Simulation\SimulationRuntimeContext;
use WPAccessPolicyManager\Application\Trace\EvaluationTraceContext;
use WPAccessPolicyManager\Application\Trace\EvaluationTraceDiagnosticsApi;
use WPAccessPolicyManager\Application\Trace\ExplainDecisionService;
use WPAccessPolicyManager\Application\Trace\TraceTimelineAdapter;
use WPAccessPolicyManager\Infrastructure\Trace\OptionsEvaluationTraceDiagnosticsApi;
use WPAccessPolicyManager\Application\Simulation\SimulationScenarioRepository;
use WPAccessPolicyManager\Application\Simulation\SimulationTimelineBuilder;
use WPAccessPolicyManager\Infrastructure\Authorization\WordpressAuthorizationResolvers;
use WPAccessPolicyManager\Infrastructure\Session\WordpressSessionVerificationAdapter;
use WPAccessPolicyManager\Infrastructure\Simulation\OptionsSimulationScenarioRepository;
use WPAccessPolicyManager\Infrastructure\Simulation\SimulationAwareSessionVerificationAdapter;
use WPAccessPolicyManager\Application\Challenge\BuiltInChallengeStrategyFactory;
use WPAccessPolicyManager\Application\Challenge\ChallengeManager;
use WPAccessPolicyManager\Application\Challenge\ChallengeManagerSelectionAdapter;
use WPAccessPolicyManager\Application\Challenge\ChallengePresentationAdapter;
use WPAccessPolicyManager\Application\Challenge\ChallengeSelectionPort;
use WPAccessPolicyManager\Application\Challenge\ChallengeStrategyRegistry;
use WPAccessPolicyManager\Application\Challenge\DefaultChallengeManager;
use WPAccessPolicyManager\Application\Feedback\DeactivationFeedbackService;
use WPAccessPolicyManager\Application\Feedback\ReviewPromptService;
use WPAccessPolicyManager\Infrastructure\Challenge\WordpressChallengePresentationAdapter;
use WPAccessPolicyManager\Infrastructure\Policy\ArrayPolicySnapshotRepository;
use WPAccessPolicyManager\Infrastructure\Policy\PolicySnapshotMapper;
use WPAccessPolicyManager\Infrastructure\WordPress\WordPressRequestContextFactory;
use WPAccessPolicyManager\Policy\ChallengeRenderer;
use WPAccessPolicyManager\Policy\PolicyAnalyzer;
use WPAccessPolicyManager\Policy\PolicyRepository;
use WPAccessPolicyManager\Policy\PolicySimulator;
use WPAccessPolicyManager\Policy\PolicyValidator;
use WPAccessPolicyManager\Policy\ScopeMatcher;
use WPAccessPolicyManager\Recovery\RecoveryService;
use WPAccessPolicyManager\Session\SessionService;
use WPAccessPolicyManager\Rest\Controllers\AccessGroupsController;
use WPAccessPolicyManager\Rest\Controllers\AuditRecoveryController;
use WPAccessPolicyManager\Rest\Controllers\AuthChallengeController;
use WPAccessPolicyManager\Rest\Controllers\DashboardController;
use WPAccessPolicyManager\Rest\Controllers\DeactivationFeedbackController;
use WPAccessPolicyManager\Rest\Controllers\DiagnosticsController;
use WPAccessPolicyManager\Rest\Controllers\ReviewPromptController;
use WPAccessPolicyManager\Rest\Controllers\EnterpriseController;
use WPAccessPolicyManager\Rest\Controllers\PasskeysController;
use WPAccessPolicyManager\Rest\Controllers\PasswordsController;
use WPAccessPolicyManager\Rest\Controllers\PoliciesController;
use WPAccessPolicyManager\Rest\Controllers\SettingsController;
use WPAccessPolicyManager\Rest\Controllers\SetupController;
use WPAccessPolicyManager\Rest\Controllers\SimulatorController;
use WPAccessPolicyManager\Rest\Controllers\UsersSessionsController;
use WPAccessPolicyManager\Support\AddonRegistry;
use WPAccessPolicyManager\Support\OutboundUrlValidator;
use WPAccessPolicyManager\Support\SettingsSanitizer;
use WPAccessPolicyManager\Support\StagingHostDetector;

final class Container implements ServiceLocator
{
    /** @var array<string, callable(self): mixed> */
    private array $factories = [];

    /** @var array<string, mixed> */
    private array $instances = [];

    public function __construct()
    {
        $this->registerDefaults();
        do_action('wpapm_container_registered', $this);
    }

    public function get(string $id): mixed
    {
        if (array_key_exists($id, $this->instances)) {
            return $this->instances[$id];
        }

        if (! isset($this->factories[$id])) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message is not HTML output
            throw new \InvalidArgumentException("Unknown service: {$id}");
        }

        $this->instances[$id] = ($this->factories[$id])($this);

        return $this->instances[$id];
    }

    /** @param callable(self): mixed $factory */
    public function set(string $id, callable $factory): void
    {
        $this->factories[$id] = $factory;
        unset($this->instances[$id]);
    }

    private function registerDefaults(): void
    {
        $this->set(OutboundUrlValidator::class, static fn () => new OutboundUrlValidator());
        $this->set(SettingsSanitizer::class, static fn () => new SettingsSanitizer());
        $this->set(StagingHostDetector::class, static fn () => new StagingHostDetector());
        $this->set(Support\SafeRedirect::class, static fn () => new Support\SafeRedirect());
        $this->set(AddonRegistry::class, static fn () => AddonRegistry::instance());
        $this->set(LicenseService::class, static fn () => new LicenseService());
        $this->set(Edition::class, static fn (self $c) => $c->get(LicenseService::class)->edition());
        $this->set(ScopeMatcher::class, static fn () => new ScopeMatcher());
        $this->set(PolicyRepository::class, static fn () => new PolicyRepository());
        $this->set(PolicyReenableService::class, static fn (self $c) => new PolicyReenableService(
            $c->get(PolicyRepository::class)
        ));
        $this->set(PolicySnapshotMapper::class, static fn () => new PolicySnapshotMapper());
        $this->set(WordPressRequestContextFactory::class, static fn () => new WordPressRequestContextFactory());
        $this->set(PolicySnapshotRepository::class, static fn (self $c) => new ArrayPolicySnapshotRepository(
            $c->get(PolicyRepository::class),
            $c->get(PolicySnapshotMapper::class),
        ));
        $this->set(ArrayPolicySnapshotRepository::class, static fn (self $c) => $c->get(PolicySnapshotRepository::class));
        $this->set(SimulationRuntimeContext::class, static fn () => new SimulationRuntimeContext());
        $this->set(EvaluationTraceContext::class, static fn () => new EvaluationTraceContext());
        $this->set(ExplainDecisionService::class, static fn () => new ExplainDecisionService());
        $this->set(TraceTimelineAdapter::class, static fn () => new TraceTimelineAdapter());
        $this->set(EvaluationTraceDiagnosticsApi::class, static fn (self $c) => new OptionsEvaluationTraceDiagnosticsApi(
            $c->get(ExplainDecisionService::class),
        ));
        $this->set(OptionsEvaluationTraceDiagnosticsApi::class, static fn (self $c) => $c->get(EvaluationTraceDiagnosticsApi::class));
        $this->set(SessionVerificationPort::class, static fn (self $c) => new SimulationAwareSessionVerificationAdapter(
            new WordpressSessionVerificationAdapter($c->get(SessionService::class)),
            $c->get(SimulationRuntimeContext::class),
        ));
        $this->set(ConditionRegistry::class, static fn () => new ConditionRegistry([
            new BuiltInConditionFactory(),
        ]));
        $this->set(ConditionEngine::class, static fn (self $c) => new DefaultConditionEngine(
            $c->get(ConditionRegistry::class),
            $c->get(EvaluationTraceContext::class),
        ));
        $this->set(DefaultConditionEngine::class, static fn (self $c) => $c->get(ConditionEngine::class));
        $this->set(ScopeConditionSetFactory::class, static fn () => new ScopeConditionSetFactory());
        $this->set(PolicyMatchPort::class, static fn (self $c) => new ConditionEnginePolicyMatchPort(
            $c->get(ConditionEngine::class),
            $c->get(ScopeConditionSetFactory::class),
            $c->get(EvaluationTraceContext::class),
        ));
        $this->set(AuthenticationMethodRegistry::class, static fn () => new AuthenticationMethodRegistry([
            new WordpressLoginAuthenticationMethod(),
            new PasswordAuthenticationMethod(),
            new PasskeyAuthenticationMethod(),
        ]));
        $this->set(AuthenticationManager::class, static fn (self $c) => new DefaultAuthenticationManager(
            $c->get(AuthenticationMethodRegistry::class),
            $c->get(SessionVerificationPort::class),
            $c->get(EvaluationTraceContext::class),
        ));
        $this->set(DefaultAuthenticationManager::class, static fn (self $c) => $c->get(AuthenticationManager::class));
        $this->set(AuthenticationEvaluationPort::class, static fn (self $c) => new AuthenticationManagerEvaluationAdapter(
            $c->get(AuthenticationManager::class),
        ));
        $this->set(WordpressAuthorizationResolvers::class, static fn (self $c) => new WordpressAuthorizationResolvers(
            $c->get(AuthorizationService::class),
            $c->get(AccessGroupService::class),
            $c->get(EmailDomainService::class),
            $c->get(SimulationRuntimeContext::class),
        ));
        $this->set(AuthorizationRuleRegistry::class, static fn (self $c) => (new BuiltInAuthorizationRuleFactory())->create(
            $c->get(WordpressAuthorizationResolvers::class),
            $c->get(WordpressAuthorizationResolvers::class),
        ));
        $this->set(AuthorizationManager::class, static fn (self $c) => new DefaultAuthorizationManager(
            $c->get(AuthorizationRuleRegistry::class),
            new AuthorizationIdentityFactory(),
            $c->get(WordpressAuthorizationResolvers::class),
            $c->get(WordpressAuthorizationResolvers::class),
            $c->get(WordpressAuthorizationResolvers::class),
            $c->get(WordpressAuthorizationResolvers::class),
            $c->get(EvaluationTraceContext::class),
        ));
        $this->set(DefaultAuthorizationManager::class, static fn (self $c) => $c->get(AuthorizationManager::class));
        $this->set(AuthorizationEvaluationPort::class, static fn (self $c) => new AuthorizationManagerEvaluationAdapter(
            $c->get(AuthorizationManager::class),
        ));
        $this->set(ChallengeStrategyRegistry::class, static fn () => (new BuiltInChallengeStrategyFactory())->create());
        $this->set(ChallengeManager::class, static fn (self $c) => new DefaultChallengeManager(
            $c->get(ChallengeStrategyRegistry::class),
            $c->get(EvaluationTraceContext::class),
        ));
        $this->set(DefaultChallengeManager::class, static fn (self $c) => $c->get(ChallengeManager::class));
        $this->set(ChallengeSelectionPort::class, static fn (self $c) => new ChallengeManagerSelectionAdapter(
            $c->get(ChallengeManager::class),
        ));
        $this->set(PolicyEvaluator::class, static fn (self $c) => new DefaultPolicyEvaluator(
            $c->get(PolicyMatchPort::class),
            $c->get(AuthenticationEvaluationPort::class),
            $c->get(AuthorizationEvaluationPort::class),
            $c->get(ChallengeSelectionPort::class),
        ));
        $this->set(DecisionEngine::class, static fn (self $c) => new DefaultDecisionEngine(
            $c->get(PolicySnapshotRepository::class),
            $c->get(PolicyEvaluator::class),
            $c->get(EvaluationTraceContext::class),
        ));
        $this->set(DefaultDecisionEngine::class, static fn (self $c) => $c->get(DecisionEngine::class));
        $this->set(RecoveryService::class, static fn () => new RecoveryService());
        $this->set(Auth\AuthModeTracker::class, static fn () => new Auth\AuthModeTracker());
        $this->set(PolicyValidator::class, static fn (self $c) => new PolicyValidator(
            $c->get(ScopeMatcher::class),
            $c->get(RecoveryService::class),
        ));
        $this->set(PolicySimulationService::class, static fn (self $c) => new DefaultPolicySimulationService(
            $c->get(DecisionEngine::class),
            $c->get(WordPressRequestContextFactory::class),
            $c->get(SimulationRuntimeContext::class),
            $c->get(EvaluationTraceContext::class),
            new SimulationTimelineBuilder(),
            $c->get(TraceTimelineAdapter::class),
            $c->get(ExplainDecisionService::class),
            $c->get(EvaluationTraceDiagnosticsApi::class),
        ));
        $this->set(DefaultPolicySimulationService::class, static fn (self $c) => $c->get(PolicySimulationService::class));
        $this->set(SimulationScenarioRepository::class, static fn () => new OptionsSimulationScenarioRepository());
        $this->set(OptionsSimulationScenarioRepository::class, static fn (self $c) => $c->get(SimulationScenarioRepository::class));
        $this->set(PolicySimulator::class, static fn (self $c) => new PolicySimulator(
            $c->get(PolicySimulationService::class),
        ));
        $this->set(PolicyAnalyzer::class, static fn (self $c) => new PolicyAnalyzer($c->get(PolicyRepository::class)));
        $this->set(ChallengeRenderer::class, static fn (self $c) => new ChallengeRenderer(
            $c->get(AppearanceService::class),
            $c->get(Support\SafeRedirect::class),
            $c->get(Auth\AuthModeTracker::class),
        ));
        $this->set(ChallengePresentationAdapter::class, static fn (self $c) => new WordpressChallengePresentationAdapter(
            $c->get(ChallengeRenderer::class),
        ));
        $this->set(WordpressChallengePresentationAdapter::class, static fn (self $c) => $c->get(ChallengePresentationAdapter::class));
        $this->set(PasswordService::class, static fn () => new PasswordService());
        $this->set(PasskeyService::class, static fn () => new PasskeyService());
        $this->set(ChallengeAuthenticationService::class, static fn (self $c) => new ChallengeAuthenticationService(
            $c->get(PolicyRepository::class),
            $c->get(PasswordService::class),
            $c->get(PasskeyService::class),
            $c->get(AuthorizationService::class),
            $c->get(SessionService::class),
            $c->get(AuditService::class),
            $c->get(NotificationService::class),
            $c->get(RecoveryService::class),
            $c->get(Authorization\VerifiedEmailService::class),
            $c->get(IdentityProviderRegistry::class),
            $c->get(Auth\AuthModeTracker::class),
            $c->get(Support\SafeRedirect::class),
        ));
        $this->set(AccessGroupService::class, static fn () => new AccessGroupService());
        $this->set(EmailDomainService::class, static fn () => new EmailDomainService());
        $this->set(AuthorizationService::class, static fn (self $c) => new AuthorizationService(
            static fn (): AuthorizationManager => $c->get(AuthorizationManager::class),
        ));
        $this->set(SessionService::class, static function (): SessionService {
            $sessions = new SessionService();
            $sessions->registerHooks();

            return $sessions;
        });
        $this->set(AuditService::class, static fn () => new AuditService());
        $this->set(AppearanceService::class, static fn () => new AppearanceService());
        $this->set(NotificationService::class, static fn (self $c) => new NotificationService(
            $c->get(OutboundUrlValidator::class),
        ));
        $this->set(ImportExportService::class, static fn (self $c) => new ImportExportService(
            $c->get(PolicyRepository::class),
            $c->get(PolicyValidator::class),
            $c->get(SettingsSanitizer::class),
            $c->get(NotificationService::class),
            $c->get(AccessGroupService::class),
            $c->get(EmailDomainService::class),
        ));
        $this->set(PolicyRepositoryMutationAdapter::class, static fn (self $c) => new PolicyRepositoryMutationAdapter(
            $c->get(PolicyRepository::class),
        ));
        $this->set(CriticalAlertService::class, static fn (self $c) => new CriticalAlertService(
            $c->get(PolicyAnalyzer::class),
            $c->get(PasskeyService::class),
            $c->get(PolicyRepositoryMutationAdapter::class),
            $c->get(StagingHostDetector::class),
            $c->get(AuditService::class),
            $c->get(RecoveryService::class),
        ));
        $this->set(DiagnosticsService::class, static fn (self $c) => new DiagnosticsService(
            $c->get(PolicyAnalyzer::class),
            $c->get(RecoveryService::class),
            $c->get(PasskeyService::class),
            $c->get(LicenseService::class),
            $c->get(StagingHostDetector::class),
            $c->get(CriticalAlertService::class),
        ));
        $this->set(DashboardService::class, static function (self $c): DashboardService {
            return new DashboardService(
                $c->get(PolicyRepository::class),
                $c->get(LicenseService::class),
                fn () => $c->get(SessionService::class)->listActive(),
                fn (int $limit) => $c->get(AuditService::class)->search(['limit' => $limit]),
                fn () => $c->get(CriticalAlertService::class)->list(),
                fn () => $c->get(PasskeyService::class)->isAvailable(),
                function () use ($c): int {
                    try {
                        return count($c->get(PasskeyService::class)->list());
                    } catch (\Throwable) {
                        return 0;
                    }
                },
                fn () => $c->get(RecoveryService::class)->readiness(),
                function () use ($c): int {
                    try {
                        return count($c->get(PasswordService::class)->list());
                    } catch (\Throwable) {
                        return 0;
                    }
                },
            );
        });
        $this->set(MultisiteService::class, static fn () => new MultisiteService());
        $this->set(Authorization\VerifiedEmailService::class, static fn () => new Authorization\VerifiedEmailService());
        $this->set(IdentityProviderRegistry::class, static fn (self $c) => new IdentityProviderRegistry(
            null,
            null,
            $c->get(Support\SafeRedirect::class),
        ));
        $this->set(ScimService::class, static fn () => new ScimService());
        $this->set(ComplianceService::class, static fn (self $c) => new ComplianceService(
            $c->get(PolicyRepository::class),
            $c->get(PasskeyService::class),
            $c->get(SessionService::class),
        ));
        $this->set(SiemService::class, static fn (self $c) => new SiemService(
            $c->get(OutboundUrlValidator::class),
        ));
        $this->set(CloudClient::class, static fn (self $c) => new CloudClient(
            $c->get(OutboundUrlValidator::class),
        ));
        $this->set(ReviewPromptService::class, static fn () => new ReviewPromptService());
        $this->set(Setup\SetupWizardService::class, static fn (self $c) => new Setup\SetupWizardService(
            $c->get(LicenseService::class),
            $c->get(PolicyRepository::class),
            $c->get(PasswordService::class),
            $c->get(AuthorizationService::class),
            $c->get(AccessGroupService::class),
            $c->get(EmailDomainService::class),
            $c->get(AuditService::class),
            $c->get(ReviewPromptService::class),
        ));

        $this->set(DashboardController::class, static fn (self $c) => new DashboardController($c));
        $this->set(DeactivationFeedbackController::class, static fn (self $c) => new DeactivationFeedbackController($c));
        $this->set(DeactivationFeedbackService::class, static fn () => new DeactivationFeedbackService());
        $this->set(ReviewPromptController::class, static fn (self $c) => new ReviewPromptController($c));
        $this->set(PoliciesController::class, static fn (self $c) => new PoliciesController($c));
        $this->set(SimulatorController::class, static fn (self $c) => new SimulatorController($c));
        $this->set(PasswordsController::class, static fn (self $c) => new PasswordsController($c));
        $this->set(PasskeysController::class, static fn (self $c) => new PasskeysController($c));
        $this->set(UsersSessionsController::class, static fn (self $c) => new UsersSessionsController($c));
        $this->set(AuditRecoveryController::class, static fn (self $c) => new AuditRecoveryController($c));
        $this->set(DiagnosticsController::class, static fn (self $c) => new DiagnosticsController($c));
        $this->set(SettingsController::class, static fn (self $c) => new SettingsController($c));
        $this->set(SetupController::class, static fn (self $c) => new SetupController($c));
        $this->set(AccessGroupsController::class, static fn (self $c) => new AccessGroupsController($c));
        $this->set(EnterpriseController::class, static fn (self $c) => new EnterpriseController($c));
        $this->set(AuthChallengeController::class, static fn (self $c) => new AuthChallengeController($c));
    }
}

function wpapm_container(): Container
{
    static $container = null;

    if ($container === null) {
        $container = new Container();
    }

    return $container;
}
