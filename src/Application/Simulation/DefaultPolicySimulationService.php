<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Simulation;

use WPAccessPolicyManager\Application\Decision\DecisionEngine;
use WPAccessPolicyManager\Application\Trace\EvaluationTraceContext;
use WPAccessPolicyManager\Application\Trace\EvaluationTraceDiagnosticsApi;
use WPAccessPolicyManager\Application\Trace\ExplainDecisionService;
use WPAccessPolicyManager\Application\Trace\TraceTimelineAdapter;
use WPAccessPolicyManager\Domain\Decision\AccessDecision;
use WPAccessPolicyManager\Domain\Request\AuthenticationState;
use WPAccessPolicyManager\Domain\Request\RequestContext;
use WPAccessPolicyManager\Domain\Request\SessionState;
use WPAccessPolicyManager\Domain\Request\UserIdentity;
use WPAccessPolicyManager\Domain\Simulation\SimulationReport;
use WPAccessPolicyManager\Domain\Simulation\SimulationRequest;
use WPAccessPolicyManager\Domain\Trace\TraceRedactor;
use WPAccessPolicyManager\Infrastructure\WordPress\WordPressRequestContextFactory;

/**
 * Production-parity simulator: builds synthetic RequestContext → DecisionEngine::decide().
 * Always records an EvaluationTrace (same engine as live when enabled).
 * Never authenticates users, writes cookies, or mutates policies.
 */
final class DefaultPolicySimulationService implements PolicySimulationService
{
    public function __construct(
        private readonly DecisionEngine $decisionEngine,
        private readonly WordPressRequestContextFactory $contexts,
        private readonly SimulationRuntimeContext $overrides,
        private readonly EvaluationTraceContext $trace,
        private readonly SimulationTimelineBuilder $timelineFallback = new SimulationTimelineBuilder(),
        private readonly TraceTimelineAdapter $timelineFromTrace = new TraceTimelineAdapter(),
        private readonly ExplainDecisionService $explain = new ExplainDecisionService(),
        private readonly ?EvaluationTraceDiagnosticsApi $diagnosticsApi = null,
    ) {
    }

    public function simulate(RequestContext $context): AccessDecision
    {
        return $this->decisionEngine->decide($context);
    }

    public function run(SimulationRequest $request): SimulationReport
    {
        $started = hrtime(true);

        $overrideSessionId = null;
        if ($request->passwordSession || $request->passkeySession) {
            $overrideSessionId = $request->sessionPolicyId ?? 0;
        }

        $this->overrides->begin(
            $overrideSessionId,
            $request->accessGroupIds,
            $request->emailDomainOk,
            $request->authorizedUserRecord,
        );
        $this->trace->begin();

        try {
            $context = $this->buildContext($request);
            $decision = $this->decisionEngine->decide($context);
            $elapsedMs = (hrtime(true) - $started) / 1e6;

            $trace = $this->trace->finish(
                $decision->outcome->value,
                $decision->reasonCode->value,
                ['source' => 'simulator', 'duration_ms' => round($elapsedMs, 3)],
            );

            if ($trace !== null && $this->diagnosticsApi !== null) {
                $this->diagnosticsApi->remember($trace);
            }

            return $this->toReport($decision, $request, $elapsedMs, $trace);
        } finally {
            $this->trace->clear();
            $this->overrides->end();
        }
    }

    /**
     * @param array<string, mixed> $input
     */
    public function runFromArray(array $input): SimulationReport
    {
        return $this->run(SimulationRequest::fromArray($input));
    }

    private function buildContext(SimulationRequest $request): RequestContext
    {
        $user = UserIdentity::guest();
        if ($request->loggedIn && ($request->wordpressUserId ?? 0) > 0) {
            $user = new UserIdentity(
                true,
                $request->wordpressUserId,
                $request->email,
                $request->emailDomain,
                $request->roles,
                $request->capabilities,
            );
        }

        $hasSession = $request->passwordSession || $request->passkeySession;
        $authState = new AuthenticationState(
            $hasSession,
            $request->sessionPolicyId,
            $hasSession ? ($request->passwordSession ? 'credential' : 'passkey') : '',
            $request->satisfiedAuthMethods,
            $request->passwordSession || in_array('password', $request->satisfiedAuthMethods, true),
            $request->passkeySession || in_array('passkey', $request->satisfiedAuthMethods, true),
            false,
        );

        $session = $hasSession
            ? new SessionState(true, true, $request->sessionPolicyId, $authState->sessionType)
            : SessionState::empty();

        return $this->contexts->fromNormalized(
            $request->hostname,
            $request->path,
            $request->method,
            $user,
            query: $request->query,
            headers: $request->headers,
            cookies: $request->cookies,
            ip: $request->ip,
            globalObserve: $request->globalObserve,
            authentication: $authState,
            session: $session,
        );
    }

    private function toReport(
        AccessDecision $decision,
        SimulationRequest $request,
        float $elapsedMs,
        ?\WPAccessPolicyManager\Domain\Trace\EvaluationTrace $trace,
    ): SimulationReport {
        $timeline = $trace !== null && $trace->events !== []
            ? $this->timelineFromTrace->toTimeline($trace)
            : $this->timelineFallback->build($decision, $request);

        $evaluated = is_array($decision->diagnostics['evaluated'] ?? null)
            ? $decision->diagnostics['evaluated']
            : [];

        $safeDiagnostics = TraceRedactor::redact(array_merge($decision->diagnostics, [
            'authentication_status' => $decision->authentication->status->value ?? null,
            'authentication_reason' => $decision->authentication->authenticationReasonCode->value
                ?? $decision->authentication->reasonCode->value,
            'authorization_reason' => $decision->authorization->reasonCode->value,
            'authorization_detail' => $decision->authorization->detail,
            'challenge_diagnostics' => $decision->challenge->diagnostics,
            'path' => $decision->diagnostics['path'] ?? null,
        ]));

        $explanation = $trace !== null ? $this->explain->explain($trace) : '';

        return new SimulationReport(
            $decision->outcome->value,
            $decision->reasonCode->value,
            $decision->match->policyId !== null && $decision->match->policyId > 0
                ? $decision->match->policyId
                : null,
            $decision->match->policyName,
            $decision->observeMode,
            $decision->challenge->type->value,
            $decision->challenge->strategyId->value,
            $decision->authentication->required,
            $decision->authentication->satisfied || $decision->authentication->sessionUsed || $decision->authentication->publicAllow,
            $decision->authorization->allowed,
            $timeline,
            $evaluated,
            $safeDiagnostics,
            [
                'duration_ms' => round($elapsedMs, 3),
                'policy_count' => count($evaluated),
                'authentication_methods_configured' => count($decision->authentication->requiredMethods),
                'challenge_strategy' => $decision->challenge->strategyId->value,
                'trace_event_count' => $trace?->statistics->eventCount ?? 0,
            ],
            $request,
            $trace,
            $explanation,
            $decision->traceId ?? $trace?->id,
            authenticationMethods: array_map(
                static fn ($method): string => $method->value,
                $decision->authentication->requiredMethods,
            ),
        );
    }
}
