
<?php

require_once __DIR__ . '/../../app/middleware/AuthMiddleware.php';

require_admin_login();
require_permission('payments.verify');

require_once __DIR__ . '/../../app/config/database.php';

/**
 * PRIME DIPLOMATS
 * Secure Payment Receipt Viewer
 *
 * Access:
 * - Authenticated administrators with payments.verify permission.
 * - Supports PDF, JPG, JPEG, PNG and WEBP.
 * - Receipt files are served from private storage.
 */

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit('Method not allowed.');
}

/*
|--------------------------------------------------------------------------
| Validate payment ID
|--------------------------------------------------------------------------
*/

$paymentId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$paymentId || $paymentId < 1) {
    http_response_code(400);
    exit('Invalid payment reference.');
}

/*
|--------------------------------------------------------------------------
| Retrieve receipt record
|--------------------------------------------------------------------------
*/

try {
    $stmt = db()->prepare("
        SELECT
            id,
            proof_file_path
        FROM payments
        WHERE id = :payment_id
        LIMIT 1
    ");

    $stmt->execute([
        'payment_id' => $paymentId
    ]);

    $payment = $stmt->fetch(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    error_log(
        'Payment receipt database error: ' . $e->getMessage()
    );

    http_response_code(500);
    exit('Unable to retrieve receipt.');
}

if (!$payment || empty($payment['proof_file_path'])) {
    http_response_code(404);
    exit('Receipt not found.');
}

/*
|--------------------------------------------------------------------------
| Validate stored relative path
|--------------------------------------------------------------------------
*/

$relativePath = str_replace(
    '\\',
    '/',
    trim($payment['proof_file_path'])
);

$expectedPrefix = 'storage/uploads/payments/';

if (
    strpos($relativePath, $expectedPrefix) !== 0 ||
    strpos($relativePath, '..') !== false ||
    strpos($relativePath, "\0") !== false
) {
    http_response_code(403);
    exit('Access denied.');
}

/*
|--------------------------------------------------------------------------
| Resolve and validate physical file path
|--------------------------------------------------------------------------
*/

$projectRoot = realpath(__DIR__ . '/../..');

$uploadDirectory = realpath(
    __DIR__ . '/../../storage/uploads/payments'
);

if (!$projectRoot || !$uploadDirectory) {
    http_response_code(404);
    exit('Receipt storage is unavailable.');
}

$filePath = realpath(
    $projectRoot . DIRECTORY_SEPARATOR .
    str_replace('/', DIRECTORY_SEPARATOR, $relativePath)
);

$uploadPrefix = rtrim(
    $uploadDirectory,
    DIRECTORY_SEPARATOR
) . DIRECTORY_SEPARATOR;

if (
    !$filePath ||
    !is_file($filePath) ||
    strpos($filePath, $uploadPrefix) !== 0
) {
    http_response_code(404);
    exit('Receipt file is unavailable.');
}

/*
|--------------------------------------------------------------------------
| Validate file extension
|--------------------------------------------------------------------------
*/

$mimeTypes = [
    'pdf'  => 'application/pdf',
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
    'webp' => 'image/webp',
];

$extension = strtolower(
    pathinfo($filePath, PATHINFO_EXTENSION)
);

if (!isset($mimeTypes[$extension])) {
    http_response_code(403);
    exit('Unsupported receipt format.');
}

/*
|--------------------------------------------------------------------------
| Validate actual file MIME type
|--------------------------------------------------------------------------
*/

if (!class_exists('finfo')) {
    error_log('PHP Fileinfo extension is not available.');

    http_response_code(500);
    exit('Receipt validation is unavailable.');
}

try {

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $actualMime = $finfo->file($filePath);

} catch (Throwable $e) {

    error_log(
        'Receipt MIME validation failed: ' . $e->getMessage()
    );

    http_response_code(500);
    exit('Unable to validate receipt.');
}

if ($actualMime !== $mimeTypes[$extension]) {
    http_response_code(403);
    exit('Invalid receipt file.');
}

/*
|--------------------------------------------------------------------------
| Validate readability and file size
|--------------------------------------------------------------------------
*/

if (!is_readable($filePath)) {
    http_response_code(403);
    exit('Receipt is not readable.');
}

$fileSize = filesize($filePath);

if ($fileSize === false || $fileSize <= 0) {
    http_response_code(404);
    exit('Receipt file is empty or unavailable.');
}

/*
|--------------------------------------------------------------------------
| Prevent accidental output before file delivery
|--------------------------------------------------------------------------
*/

if (headers_sent()) {
    http_response_code(500);
    exit('Unable to display receipt.');
}

/*
|--------------------------------------------------------------------------
| Secure response headers
|--------------------------------------------------------------------------
*/

$downloadName = 'payment-receipt-' .
    (int) $paymentId . '.' . $extension;

header('Content-Type: ' . $mimeTypes[$extension]);

header(
    'Content-Disposition: inline; filename="' .
    $downloadName . '"'
);

header('Content-Length: ' . $fileSize);

header('X-Content-Type-Options: nosniff');

header('X-Frame-Options: SAMEORIGIN');

header('Referrer-Policy: no-referrer');

header('Cross-Origin-Resource-Policy: same-origin');

header('Cache-Control: private, no-store, no-cache, must-revalidate');

header('Pragma: no-cache');

header('Expires: 0');

/*
|--------------------------------------------------------------------------
| Deliver receipt
|--------------------------------------------------------------------------
*/

$handle = fopen($filePath, 'rb');

if ($handle === false) {
    http_response_code(500);
    exit('Unable to open receipt.');
}

while (!feof($handle)) {

    $chunk = fread($handle, 8192);

    if ($chunk === false) {
        break;
    }

    echo $chunk;
}

fclose($handle);

exit;
