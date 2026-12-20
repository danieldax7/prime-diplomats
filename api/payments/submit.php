
<?php

require_once __DIR__ . '/../../app/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

function paymentResponse(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    paymentResponse(405, [
        'success' => false,
        'message' => 'Method not allowed.'
    ]);
}

if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
    paymentResponse(419, [
        'success' => false,
        'message' => 'Your session has expired. Please refresh and try again.'
    ]);
}

$invoiceNumber = trim($_POST['invoice_number'] ?? '');
$paymentReference = trim($_POST['payment_reference'] ?? '');
$transactionReference = trim($_POST['transaction_reference'] ?? '');
$channelId = (int) ($_POST['payment_channel_id'] ?? 0);

if (
    $invoiceNumber === '' ||
    $paymentReference === '' ||
    $transactionReference === '' ||
    $channelId < 1
) {
    paymentResponse(422, [
        'success' => false,
        'message' => 'Please complete all required payment details.'
    ]);
}

if (strlen($transactionReference) > 150) {
    paymentResponse(422, [
        'success' => false,
        'message' => 'Transaction reference is too long.'
    ]);
}

/*
|--------------------------------------------------------------------------
| Validate payment proof
|--------------------------------------------------------------------------
*/

if (
    !isset($_FILES['payment_proof']) ||
    $_FILES['payment_proof']['error'] !== UPLOAD_ERR_OK
) {
    paymentResponse(422, [
        'success' => false,
        'message' => 'Please upload your payment receipt.'
    ]);
}

$file = $_FILES['payment_proof'];

if ($file['size'] < 1 || $file['size'] > 5 * 1024 * 1024) {
    paymentResponse(422, [
        'success' => false,
        'message' => 'Payment receipt must not exceed 5 MB.'
    ]);
}

$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mimeType = finfo_file($finfo, $file['tmp_name']);
finfo_close($finfo);

$allowedMimeTypes = [
    'application/pdf' => 'pdf',
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp'
];

if (!isset($allowedMimeTypes[$mimeType])) {
    paymentResponse(422, [
        'success' => false,
        'message' => 'Only PDF, JPG, PNG and WEBP receipts are accepted.'
    ]);
}

/*
|--------------------------------------------------------------------------
| Prepare secure storage
|--------------------------------------------------------------------------
*/

$uploadDirectory = __DIR__ . '/../../storage/uploads/payments';

if (
    !is_dir($uploadDirectory) &&
    !mkdir($uploadDirectory, 0750, true) &&
    !is_dir($uploadDirectory)
) {
    paymentResponse(500, [
        'success' => false,
        'message' => 'Unable to prepare payment receipt storage.'
    ]);
}

$fileName = bin2hex(random_bytes(24)) . '.' . $allowedMimeTypes[$mimeType];

$absoluteFilePath = $uploadDirectory . DIRECTORY_SEPARATOR . $fileName;
$relativeFilePath = 'storage/uploads/payments/' . $fileName;

if (!move_uploaded_file($file['tmp_name'], $absoluteFilePath)) {
    paymentResponse(500, [
        'success' => false,
        'message' => 'Unable to save payment receipt.'
    ]);
}

$db = db();

try {
    $db->beginTransaction();

    /*
    |--------------------------------------------------------------------------
    | Lock and validate invoice
    |--------------------------------------------------------------------------
    */

    $stmt = $db->prepare(
        "SELECT
            i.id AS invoice_id,
            i.registration_id,
            i.invoice_number,
            i.payment_reference,
            i.amount,
            i.currency,
            i.status AS invoice_status,
            r.status AS registration_status
         FROM invoices i
         INNER JOIN registrations r
            ON r.id = i.registration_id
         WHERE i.invoice_number = :invoice_number
           AND i.payment_reference = :payment_reference
         LIMIT 1
         FOR UPDATE"
    );

    $stmt->execute([
        'invoice_number' => $invoiceNumber,
        'payment_reference' => $paymentReference
    ]);

    $invoice = $stmt->fetch();

    if (!$invoice) {
        throw new RuntimeException('Invoice details could not be verified.');
    }

    if (!in_array($invoice['invoice_status'], ['pending', 'overdue'], true)) {
        throw new RuntimeException('This invoice cannot receive another payment.');
    }

    if (!in_array(
        $invoice['registration_status'],
        ['pending_payment', 'payment_submitted'],
        true
    )) {
        throw new RuntimeException('This registration cannot receive another payment.');
    }

    /*
    |--------------------------------------------------------------------------
    | Validate active payment channel
    |--------------------------------------------------------------------------
    */

    $stmt = $db->prepare(
        "SELECT id
         FROM payment_channels
         WHERE id = :id
           AND is_active = 1
         LIMIT 1"
    );

    $stmt->execute(['id' => $channelId]);

    if (!$stmt->fetch()) {
        throw new RuntimeException('The selected payment channel is unavailable.');
    }

    /*
    |--------------------------------------------------------------------------
    | Prevent duplicate transaction references
    |--------------------------------------------------------------------------
    */

    $stmt = $db->prepare(
        "SELECT id
         FROM payments
         WHERE transaction_reference = :reference
         LIMIT 1"
    );

    $stmt->execute([
        'reference' => $transactionReference
    ]);

    if ($stmt->fetch()) {
        throw new RuntimeException('This transaction reference has already been submitted.');
    }

    /*
    |--------------------------------------------------------------------------
    | Prevent multiple active submissions for one invoice
    |--------------------------------------------------------------------------
    */

    $stmt = $db->prepare(
        "SELECT id
         FROM payments
         WHERE invoice_id = :invoice_id
           AND status IN ('pending', 'confirmed')
         LIMIT 1"
    );

    $stmt->execute([
        'invoice_id' => $invoice['invoice_id']
    ]);

    if ($stmt->fetch()) {
        throw new RuntimeException(
            'A payment for this invoice is already awaiting verification or has been confirmed.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Save payment as pending
    |--------------------------------------------------------------------------
    */

    $stmt = $db->prepare(
        "INSERT INTO payments (
            invoice_id,
            payment_channel_id,
            transaction_reference,
            proof_file_path,
            amount,
            currency,
            status
        ) VALUES (
            :invoice_id,
            :channel_id,
            :transaction_reference,
            :proof_file_path,
            :amount,
            :currency,
            'pending'
        )"
    );

    $stmt->execute([
        'invoice_id' => $invoice['invoice_id'],
        'channel_id' => $channelId,
        'transaction_reference' => $transactionReference,
        'proof_file_path' => $relativeFilePath,
        'amount' => $invoice['amount'],
        'currency' => $invoice['currency']
    ]);

    $paymentId = (int) $db->lastInsertId();

    /*
    |--------------------------------------------------------------------------
    | Create manual verification record
    |--------------------------------------------------------------------------
    */

    $stmt = $db->prepare(
        "INSERT INTO payment_verifications (
            payment_id,
            verification_method,
            decision,
            notes
        ) VALUES (
            :payment_id,
            'manual',
            'pending',
            :notes
        )"
    );

    $stmt->execute([
        'payment_id' => $paymentId,
        'notes' => 'Awaiting Finance verification.'
    ]);

    /*
    |--------------------------------------------------------------------------
    | Update registration status
    |--------------------------------------------------------------------------
    */

    $stmt = $db->prepare(
        "UPDATE registrations
         SET status = 'payment_submitted'
         WHERE id = :registration_id"
    );

    $stmt->execute([
        'registration_id' => $invoice['registration_id']
    ]);

    $db->commit();

    paymentResponse(200, [
        'success' => true,
        'message' => 'Payment submitted successfully. It is awaiting verification.',
        'payment_id' => $paymentId,
        'invoice_number' => $invoice['invoice_number'],
        'status' => 'pending'
    ]);

} catch (Throwable $e) {

    if ($db->inTransaction()) {
        $db->rollBack();
    }

    if (is_file($absoluteFilePath)) {
        unlink($absoluteFilePath);
    }

    if ($e instanceof RuntimeException) {
        paymentResponse(422, [
            'success' => false,
            'message' => $e->getMessage()
        ]);
    }

    error_log('Payment submission error: ' . $e->getMessage());

    paymentResponse(500, [
        'success' => false,
        'message' => 'An unexpected error occurred while submitting payment.'
    ]);
}
