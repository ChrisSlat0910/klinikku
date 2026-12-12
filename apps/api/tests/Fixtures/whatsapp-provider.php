<?php

header('Content-Type: application/json');

$payload = $_POST ?: json_decode((string) file_get_contents('php://input'), true);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_SERVER['REQUEST_URI'] === '/send'
    && ($_SERVER['HTTP_AUTHORIZATION'] ?? '') === 'ci-fixture'
    && ($payload['message'] ?? '') === 'Worker smoke fixture') {
    echo '{"status":true}';
} else {
    http_response_code(422);
    echo '{"status":false}';
}
