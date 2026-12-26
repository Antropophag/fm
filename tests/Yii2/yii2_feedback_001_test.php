<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require __DIR__.'/FeedbackFixture.php';

$f = new UserAccessFixture(dirname(__DIR__, 2));
try {
    seedFeedbackHistory($f);
    require __DIR__.'/feedback_schema_matrix.php';
    require __DIR__.'/feedback_http_matrix.php';
    echo "PASS: historical feedback schema and rows preserved, Yii routes removed\n";
} finally {
    $f->close();
}
