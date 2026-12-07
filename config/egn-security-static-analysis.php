<?php

return array(
    'scope' =>
    array(
        'mode' => 'full',
        'base' => 'HEAD',
    ),
    'default_level' => 'standard',
    'stages' =>
    array(
        'local' =>
        array(
            'backend' =>
            array(
                'enabled' => true,
                'checks' =>
                array(
                    'plumbline' =>
                    array(
                        'enabled' => true,
                    ),
                    'laravel-config' =>
                    array(
                        'enabled' => true,
                    ),
                    'private-storage' =>
                    array(
                        'enabled' => true,
                    ),
                    'password-policy' =>
                    array(
                        'enabled' => false,
                    ),
                    'sanctum-tokens' =>
                    array(
                        'enabled' => false,
                    ),
                ),
            ),
            'frontend' =>
            array(
                'enabled' => true,
                'vue' =>
                array(
                    'enabled' => true,
                ),
                'blade' =>
                array(
                    'enabled' => true,
                ),
                'checks' =>
                array(
                    'regexp' =>
                    array(
                        'enabled' => true,
                    ),
                ),
            ),
            'general' =>
            array(
                'enabled' => true,
                'shopify' =>
                array(
                    'enabled' => false,
                ),
                'standard' =>
                array(
                    'enabled' => true,
                ),
            ),
        ),
        'deploy' =>
        array(
            'extends' => 'local',
            'enabled' => true,
            'default_level' => 'standard',
            'report' =>
            array(
                'enabled' => false,
            ),
            'general' =>
            array(
                'shopify' =>
                array(
                    'enabled' => false,
                ),
            ),
            'policy' =>
            array(
                'required_checks' =>
                array(
                    0 => 'laravel-config',
                ),
                'block_on_skipped' => false,
            ),
        ),
        'schedule' =>
        array(
            'extends' => 'local',
            'enabled' => true,
            'default_level' => 'maximum',
            'report' =>
            array(
                'enabled' => true,
            ),
        ),
    ),
    'levels' =>
    array(
        'minimal' =>
        array(
            'description' => 'Dependency advisories and redacted secret scanning. No deep source analysis or test server.',
            'checks' =>
            array(
                'composer-audit' => true,
                'npm-audit' => true,
                'eslint' => false,
                'psalm' => false,
                'semgrep-php' => false,
                'semgrep-js' => false,
                'retire-js' => false,
                'gitleaks' => true,
                'security-tests' => false,
                'shopify-security' => false,
                'pnpm-audit' => true,
                'yarn-audit' => true,
                'blade-unescaped-output' => false,
                'blade-javascript' => false,
                'blade-attributes' => false,
                'blade-urls' => false,
                'regexp' => false,
                'plumbline' => false,
                'laravel-config' => false,
                'private-storage' => false,
                'password-policy' => false,
                'sanctum-tokens' => false,
            ),
        ),
        'standard' =>
        array(
            'extends' => 'minimal',
            'description' => 'Adds targeted PHP/JS security rules and active Vue/Blade checks. Recommended daily default.',
            'checks' =>
            array(
                'semgrep-php' => true,
                'semgrep-js' => true,
                'eslint' => true,
                'blade-unescaped-output' => true,
                'blade-javascript' => true,
                'blade-attributes' => true,
                'blade-urls' => true,
                'regexp' => true,
                'plumbline' => false,
                'laravel-config' => true,
                'private-storage' => true,
                'password-policy' => true,
                'sanctum-tokens' => true,
            ),
        ),
        'maximum' =>
        array(
            'extends' => 'standard',
            'description' => 'Adds full PHP taint analysis, JS file inventory and Shopify review. PHPUnit security tests run when configured and enabled.',
            'checks' =>
            array(
                'psalm' => true,
                'retire-js' => true,
                'shopify-security' => true,
                'security-tests' => true,
                'regexp' => true,
                'plumbline' => true,
                'laravel-config' => true,
                'private-storage' => true,
                'password-policy' => true,
                'sanctum-tokens' => true,
            ),
        ),
    ),
    'policy' =>
    array(
        'required_checks' =>
        array(
        ),
        'block_on_skipped' => false,
    ),
    'notifications' =>
    array(
        'slack' =>
        array(
            'enabled' => false,
            'channel' => 'security-static-analysis',
            'logging' =>
            array(
                'driver' => 'slack',
                'url' => null,
                'username' => 'Security Static Analysis',
                'emoji' => ':shield:',
                'level' => 'info',
                'context' => false,
                'replace_placeholders' => true,
            ),
            'environments' =>
            array(
                0 => 'production',
                1 => 'staging',
            ),
            'stages' =>
            array(
                0 => 'schedule',
            ),
            'only_on_problems' => true,
        ),
    ),
    'tool_decisions' =>
    array(
        'composer-audit' => true,
        'npm-audit' => true,
        'eslint' => true,
        'psalm' => true,
        'semgrep-php' => true,
        'semgrep-js' => true,
        'retire-js' => true,
        'gitleaks' => true,
        'security-tests' => true,
        'shopify-security' => true,
        'pnpm-audit' => true,
        'yarn-audit' => true,
        'blade-unescaped-output' => true,
        'example-backend' => true,
        'example-frontend' => true,
        'example-general' => true,
        'blade-javascript' => true,
        'blade-attributes' => true,
        'blade-urls' => true,
        'regexp' => true,
        'plumbline' => true,
        'laravel-config' => true,
        'private-storage' => true,
        'password-policy' => true,
        'sanctum-tokens' => true,
    ),
    'checks' =>
    array(
        'composer-audit' =>
        array(
            'cache_ttl' => 0,
        ),
        'npm-audit' =>
        array(
            'cache_ttl' => 0,
        ),
    ),
    'report' =>
    array(
        'directory' => 'storage/app/security-verification',
    ),
);
