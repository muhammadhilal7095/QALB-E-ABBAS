<?php
/* GET /api/form-token.php — signed, time-stamped token that public forms send back as "_ft" (see qa_guard_form). */
declare(strict_types=1);
require __DIR__ . '/_lib.php';

header('Cache-Control: no-store');
qa_rate_limit('form-token', 60, 600);
qa_json(200, ['ok' => true, 't' => qa_form_token()]);
