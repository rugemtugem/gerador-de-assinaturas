<?php
/**
 * API: Delete endpoint
 * POST {files: ["file1.jpg", "file2.png"]}
 */
require_once __DIR__ . '/../helpers.php';
auth_check(true);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['error' => 'Método não permitido'], 405);
}
csrf_check();

$input = json_decode(file_get_contents('php://input'), true);
$files = $input['files'] ?? [];

if (empty($files) || !is_array($files)) {
    json_response(['error' => 'Nenhum arquivo especificado'], 400);
}

$deleted = [];
$errors = [];

foreach ($files as $filename) {
    if (!is_string($filename)) {
        continue;
    }
    $result = safe_delete($filename);
    if ($result['success']) {
        $deleted[] = $filename;
    } else {
        $errors[] = ['file' => $filename, 'error' => $result['error']];
    }
}

// Recalculate stats after deletion
update_stats();

json_response([
    'deleted' => $deleted,
    'errors' => $errors,
    'total_deleted' => count($deleted)
]);
