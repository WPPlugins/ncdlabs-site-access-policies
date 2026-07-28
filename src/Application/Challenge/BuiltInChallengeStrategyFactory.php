<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Challenge;

use WPAccessPolicyManager\Application\Challenge\Strategies\DeniedChallengeStrategy;
use WPAccessPolicyManager\Application\Challenge\Strategies\MultiMethodChallengeStrategy;
use WPAccessPolicyManager\Application\Challenge\Strategies\NoneChallengeStrategy;
use WPAccessPolicyManager\Application\Challenge\Strategies\PasskeyChallengeStrategy;
use WPAccessPolicyManager\Application\Challenge\Strategies\PasswordChallengeStrategy;
use WPAccessPolicyManager\Application\Challenge\Strategies\WordpressLoginChallengeStrategy;

/** Builds the production ChallengeStrategyRegistry. */
final class BuiltInChallengeStrategyFactory
{
    public function create(): ChallengeStrategyRegistry
    {
        // Selection order (first supporting wins):
        // 1) None (allow / observe)
        // 2) Denied
        // 3) Password / Passkey / WordpressLogin (single-method)
        // 4) MultiMethod (catch-all)
        return new ChallengeStrategyRegistry([
            new NoneChallengeStrategy(),
            new DeniedChallengeStrategy(),
            new PasswordChallengeStrategy(),
            new PasskeyChallengeStrategy(),
            new WordpressLoginChallengeStrategy(),
            new MultiMethodChallengeStrategy(),
        ]);
    }
}
