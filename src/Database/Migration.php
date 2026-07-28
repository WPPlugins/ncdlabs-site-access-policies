<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Database;

interface Migration
{
    public function up(): void;
}
