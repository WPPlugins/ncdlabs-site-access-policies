<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Licensing;

enum Edition: string
{
    case Free = 'free';
    case Pro = 'pro';
    case Agency = 'agency';
    case Enterprise = 'enterprise';

    public function atLeast(self $required): bool
    {
        $rank = [
            self::Free->value => 0,
            self::Pro->value => 1,
            self::Agency->value => 2,
            self::Enterprise->value => 3,
        ];

        return ($rank[$this->value] ?? 0) >= ($rank[$required->value] ?? 0);
    }
}
