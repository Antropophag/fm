<?php
declare(strict_types=1);
require_once __DIR__.'/UserAccessFixture.php';

// Synthetic v25 history predating removal of the submission and review endpoints.
function seedFeedbackHistory(UserAccessFixture $f): void
{
    $f->db->query("INSERT INTO {$f->p}fm2_feedback
        (id, request_id, request_fingerprint, actor_user_id, description, page_path, object_id, app_version, created_at)
        VALUES (71, 'f0000000-0000-4000-8000-000000000001', REPEAT('a',64), 9401, 'Архивное обращение',
                '/pilot/objects/1450', 1450, '2.0', '2026-09-09 10:00:00.123456')");
    $f->db->query("INSERT INTO {$f->p}fm2_feedback_results
        (id, feedback_id, request_id, request_fingerprint, actor_user_id, result, created_at)
        VALUES (87, 71, 'f0000000-0000-4000-8000-000000000002', REPEAT('b',64), 9101,
                'Архивный результат', '2026-09-09 11:00:00.654321')");
}

function feedbackFacts(UserAccessFixture $f): array
{
    return [$f->rows('fm2_feedback'), $f->rows('fm2_feedback_results')];
}
