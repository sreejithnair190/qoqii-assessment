<?php

declare(strict_types=1);

// Send all requests through the front controller; never expose project files.
require __DIR__ . '/public/index.php';
