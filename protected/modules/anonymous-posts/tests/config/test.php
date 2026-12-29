<?php

return [
    'humhub_root' => getenv('HUMHUB_PATH') ?: dirname(__DIR__, 5),
    'modules' => ['anonymous-posts'],
    'fixtures' => ['default'],
];
