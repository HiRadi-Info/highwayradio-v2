<?php
declare(strict_types=1);

/**
 * HighwayRadio V2 front controller.
 * docroot は public/ 。すべてのリクエストはここから App に入る。
 */

require dirname(__DIR__) . '/backend/src/bootstrap.php';

\App\App::run();
