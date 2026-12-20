
<?php

require_once __DIR__ . '/../../app/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

function field(array $data, string $camel, string $snake = ''): string
{
    $value = $data[$camel] ?? ($snake !== '' ? ($data[$snake] ?? '') : '');
    return is_scalar($value) ? trim((string) $value) : '';
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(405, [
        'success' => false,
        'message' => 'Method not allowed.'
    ]);
}

/*
|--------------------------------------------------------------------------
| Read submitted data
|--------------------------------------------------------------------------
*/

$data = $_POST;

if (empty($data)) {
    $json = json_decode(file_get_contents('php://input'), true);

    if (is_array($json)) {
        $data = $json;
    }
}

/*
|--------------------------------------------------------------------------
| Resolve participants
|--------------------------------------------------------------------------
*/

$submittedParticipants = $data['participants'] ?? [];

if (is_string($submittedParticipants)) {
    $decoded = json_decode($submittedParticipants, true);
    $submittedParticipants = is_array($decoded) ? $decoded : [];
}

if (!is_array($submittedParticipants) || empty($submittedParticipants)) {
    $submittedParticipants = [$data];
}

$participants = [];

foreach ($submittedParticipants as $person) {
    if (!is_array($person)) {
        continue;
    }

    $participant = [
        'full_name' => field($person, 'fullName', 'full_name'),
        'phone' => field($person, 'phone'),
        'email' => strtolower(field($person, 'email')),
        'region' => field($person, 'region'),
        'organization' => field($person, 'organization'),
        'job_title' => field($person, 'jobTitle', 'job_title'),
        'letter_type' => field($person, 'letterType', 'letter_type'),
        'recipient_name' => field($person, 'recipientName', 'recipient_name'),
        'recipient_institution' => field($person, 'recipientInstitution', 'recipient_institution'),
        'recipient_po_box' => field($person, 'recipientPoBox', 'recipient_po_box'),
        'recipient_region' => field($person, 'recipientRegion', 'recipient_region'),
        'heard_from' => field($person, 'heardFrom', 'heard_from')
    ];

    if (
        $participant['full_name'] === '' ||
        $participant['phone'] === '' ||
        !filter_var($participant['email'], FILTER_VALIDATE_EMAIL)
    ) {
        respond(422, [
            'success' => false,
            'message' => 'Each participant must have a full name, phone number and valid email address.'
        ]);
    }

    if ($participant['letter_type'] === '') {
        $participant['letter_type'] = 'Not specified';
    }

    $participants[] = $participant;
}

if (empty($participants)) {
    respond(422, [
        'success' => false,
        'message' => 'At least one valid participant is required.'
    ]);
}

if (count($participants) > 100) {
    respond(422, [
        'success' => false,
        'message' => 'A registration cannot contain more than 100 participants.'
    ]);
}

/*
|--------------------------------------------------------------------------
| Registration details
|--------------------------------------------------------------------------
*/

$registrationType = strtolower(
    field($data, 'registrationType', 'registration_type')
);

if ($registrationType === '') {
    $registrationType = count($participants) > 1 ? 'group' : 'individual';
}

if (!in_array($registrationType, ['individual', 'group'], true)) {
    respond(422, [
        'success' => false,
        'message' => 'Invalid registration type.'
    ]);
}

if ($registrationType === 'individual' && count($participants) !== 1) {
    respond(422, [
        'success' => false,
        'message' => 'Individual registration must contain exactly one participant.'
    ]);
}

if ($registrationType === 'group' && count($participants) < 2) {
    respond(422, [
        'success' => false,
        'message' => 'Group registration must contain at least two participants.'
    ]);
}

$groupName = field($data, 'groupName', 'group_name');

$trainingId = filter_var(
    $data['trainingId'] ?? $data['training_id'] ?? null,
    FILTER_VALIDATE_INT
);

/*
|--------------------------------------------------------------------------
| Save registration, participants and invoice
|--------------------------------------------------------------------------
*/

try {
    $pdo = db();

    if (!$trainingId || $trainingId < 1) {
        $trainingStmt = $pdo->query(
            "SELECT id, title, fee, currency
             FROM trainings
             WHERE status = 'published'
             ORDER BY id DESC
             LIMIT 2"
        );

        $publishedTrainings = $trainingStmt->fetchAll();

        if (count($publishedTrainings) !== 1) {
            respond(422, [
                'success' => false,
                'message' => 'Please select a valid published training.'
            ]);
        }

        $training = $publishedTrainings[0];
    } else {
        $trainingStmt = $pdo->prepare(
            "SELECT id, title, fee, currency
             FROM trainings
             WHERE id = :id
               AND status = 'published'
             LIMIT 1"
        );

        $trainingStmt->execute(['id' => $trainingId]);
        $training = $trainingStmt->fetch();

        if (!$training) {
            respond(422, [
                'success' => false,
                'message' => 'The selected training is unavailable.'
            ]);
        }
    }

    if (strtoupper($training['currency']) !== 'TZS') {
        respond(422, [
            'success' => false,
            'message' => 'The selected training does not use TZS currency.'
        ]);
    }

    $unitFee = (float) $training['fee'];
    $totalAmount = $unitFee * count($participants);

    if ($unitFee <= 0 || $totalAmount <= 0) {
        respond(422, [
            'success' => false,
            'message' => 'The training fee is not configured correctly.'
        ]);
    }

    $registrationCode = 'PD-REG-' . strtoupper(bin2hex(random_bytes(5)));
    $invoiceNumber = 'PD-INV-' . strtoupper(bin2hex(random_bytes(5)));
    $paymentReference = 'PD-PAY-' . strtoupper(bin2hex(random_bytes(6)));

    $pdo->beginTransaction();

    $registrationStmt = $pdo->prepare(
        "INSERT INTO registrations
            (registration_code, training_id, registration_type,
             group_name, group_size, status)
         VALUES
            (:code, :training_id, :registration_type,
             :group_name, :group_size, 'pending_payment')"
    );

    $registrationStmt->execute([
        'code' => $registrationCode,
        'training_id' => (int) $training['id'],
        'registration_type' => $registrationType,
        'group_name' => $registrationType === 'group' ? $groupName : null,
        'group_size' => count($participants)
    ]);

    $registrationId = (int) $pdo->lastInsertId();

    $participantStmt = $pdo->prepare(
        "INSERT INTO participants
            (full_name, phone, email, region, organization, job_title)
         VALUES
            (:full_name, :phone, :email, :region, :organization, :job_title)"
    );

    $relationStmt = $pdo->prepare(
        "INSERT INTO registration_participants
            (registration_id, participant_id, is_primary,
             letter_type, recipient_name, recipient_institution,
             recipient_po_box, recipient_region, heard_from)
         VALUES
            (:registration_id, :participant_id, :is_primary,
             :letter_type, :recipient_name, :recipient_institution,
             :recipient_po_box, :recipient_region, :heard_from)"
    );

    foreach ($participants as $index => $person) {
        $participantStmt->execute([
            'full_name' => $person['full_name'],
            'phone' => $person['phone'],
            'email' => $person['email'],
            'region' => $person['region'] ?: null,
            'organization' => $person['organization'] ?: null,
            'job_title' => $person['job_title'] ?: null
        ]);

        $participantId = (int) $pdo->lastInsertId();

        $relationStmt->execute([
            'registration_id' => $registrationId,
            'participant_id' => $participantId,
            'is_primary' => $index === 0 ? 1 : 0,
            'letter_type' => $person['letter_type'],
            'recipient_name' => $person['recipient_name'] ?: null,
            'recipient_institution' => $person['recipient_institution'] ?: null,
            'recipient_po_box' => $person['recipient_po_box'] ?: null,
            'recipient_region' => $person['recipient_region'] ?: null,
            'heard_from' => $person['heard_from'] ?: null
        ]);
    }

    $invoiceStmt = $pdo->prepare(
        "INSERT INTO invoices
            (registration_id, invoice_number, payment_reference,
             amount, currency, status)
         VALUES
            (:registration_id, :invoice_number, :payment_reference,
             :amount, 'TZS', 'pending')"
    );

    $invoiceStmt->execute([
        'registration_id' => $registrationId,
        'invoice_number' => $invoiceNumber,
        'payment_reference' => $paymentReference,
        'amount' => $totalAmount
    ]);

    /*
     * Queue initial email and SMS notifications for the primary participant.
     * Actual delivery will be connected to the selected providers later.
     */

    $primary = $participants[0];

    $message = "Thank you for registering for {$training['title']}. "
        . "Registration: {$registrationCode}. "
        . "Invoice: {$invoiceNumber}. "
        . "Amount due: TZS " . number_format($totalAmount, 2) . ". "
        . "Payment reference: {$paymentReference}. "
        . "Your registration is pending payment confirmation.";

    $notificationStmt = $pdo->prepare(
        "INSERT INTO notifications
            (registration_id, participant_id, channel,
             notification_type, recipient, message, status)
         VALUES
            (:registration_id, :participant_id, :channel,
             'registration_received', :recipient, :message, 'queued')"
    );

    $primaryParticipantIdStmt = $pdo->prepare(
        "SELECT participant_id
         FROM registration_participants
         WHERE registration_id = :registration_id
           AND is_primary = 1
         LIMIT 1"
    );

    $primaryParticipantIdStmt->execute([
        'registration_id' => $registrationId
    ]);

    $primaryParticipantId = (int) $primaryParticipantIdStmt->fetchColumn();

    foreach ([
        'email' => $primary['email'],
        'sms' => $primary['phone']
    ] as $channel => $recipient) {
        $notificationStmt->execute([
            'registration_id' => $registrationId,
            'participant_id' => $primaryParticipantId,
            'channel' => $channel,
            'recipient' => $recipient,
            'message' => $message
        ]);
    }

    $pdo->commit();

    respond(201, [
        'success' => true,
        'message' => 'Registration received successfully. Payment is pending.',
        'registration' => [
            'id' => $registrationId,
            'code' => $registrationCode,
            'status' => 'pending_payment'
        ],
        'invoice' => [
            'number' => $invoiceNumber,
            'payment_reference' => $paymentReference,
            'amount' => number_format($totalAmount, 2, '.', ''),
            'currency' => 'TZS'
        ]
    ]);

} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Registration API error: ' . $e->getMessage());

    respond(500, [
        'success' => false,
        'message' => 'Registration could not be completed. Please try again.'
    ]);
}
