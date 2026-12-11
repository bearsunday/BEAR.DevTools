<?php

declare(strict_types=1);

match ($_SERVER['REQUEST_URI']) {
    '/warning' => trigger_error('a warning', E_USER_WARNING),
    '/deprecated' => trigger_error('a deprecation', E_USER_DEPRECATED),
    '/uncaught' => throw new RuntimeException('uncaught'),
    default => true,
};

echo 'ok';
