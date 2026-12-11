<?php

declare(strict_types=1);

match ($_SERVER['REQUEST_URI']) {
    '/warning' => trigger_error('a warning', E_USER_WARNING),
    '/deprecated' => trigger_error('a deprecation', E_USER_DEPRECATED),
    '/uncaught' => throw new RuntimeException('uncaught'),
    '/bracket' => trigger_error("first\n[context] detail", E_USER_WARNING),
    '/large' => trigger_error('large' . str_repeat('x', 1_100_000), E_USER_WARNING),
    default => true,
};

echo 'ok';
