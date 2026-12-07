<?php

use App\Kernel;

// Symfony Runtime sets umask 0 in debug mode, so dev folders such as var/cache would be world-writable; the app
// restores the caller's umask.
$umask = umask();

require_once dirname(__DIR__).'/vendor/autoload_runtime.php';

return static function (array $context) use ($umask): Kernel {
    umask($umask);
    $result = new Kernel($context['APP_ENV'], (bool) $context['APP_DEBUG']);

    return $result;
};
