
<?php
require_once __DIR__ . '/../app/bootstrap.php';

$db = db();

$invoice = null;
$channels = [];
$error = '';

$invoiceNumber = trim($_GET['invoice'] ?? '');
$paymentReference = trim($_GET['reference'] ?? '');

if ($invoiceNumber !== '' && $paymentReference !== '') {
    $stmt = $db->prepare(
        "SELECT
            i.id,
            i.invoice_number,
            i.payment_reference,
            i.amount,
            i.currency,
            i.status,
            r.registration_code,
            r.status AS registration_status,
            t.title AS training_title,
            t.venue,
            t.start_date,
            t.end_date
         FROM invoices i
         INNER JOIN registrations r ON r.id = i.registration_id
         INNER JOIN trainings t ON t.id = r.training_id
         WHERE i.invoice_number = :invoice
           AND i.payment_reference = :reference
         LIMIT 1"
    );

    $stmt->execute([
        'invoice' => $invoiceNumber,
        'reference' => $paymentReference
    ]);

    $invoice = $stmt->fetch();

    if (!$invoice) {
        $error = 'Invoice could not be found. Please check your details.';
    }
}

if ($invoice) {
    $stmt = $db->query(
        "SELECT id, channel_name, channel_type, provider_name, instructions
         FROM payment_channels
         WHERE is_active = 1
         ORDER BY id ASC"
    );

    $channels = $stmt->fetchAll();
}

$payable = $invoice &&
    in_array($invoice['status'], ['pending', 'overdue'], true) &&
    in_array($invoice['registration_status'], ['pending_payment', 'payment_submitted'], true);

function paymentDate(?string $date): string
{
    return $date ? date('d M Y', strtotime($date)) : 'Not specified';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Payment Portal | PRIME DIPLOMATS</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">

    <style>
        :root {
            --navy: #0b2a5b;
            --blue: #2f7dc3;
            --blue-dark: #1f63a0;
            --soft: #f4f7fc;
            --ink: #182a42;
            --muted: #718096;
            --border: #e4eaf2;
            --white: #fff;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            padding: 35px 18px;
            background:
                radial-gradient(circle at top right, #e2effd 0, transparent 35%),
                var(--soft);
            color: var(--ink);
            font-family: Inter, sans-serif;
        }

        .page {
            width: 100%;
            max-width: 900px;
            margin: auto;
        }

        .brand {
            text-align: center;
            margin-bottom: 28px;
        }

        .brand-name {
            color: var(--navy);
            font-family: "Playfair Display", serif;
            font-size: 30px;
            font-weight: 700;
            letter-spacing: 1px;
        }

        .brand-subtitle {
            margin-top: 6px;
            color: var(--blue);
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 3px;
        }

        .intro {
            text-align: center;
            margin-bottom: 28px;
        }

        .intro h1 {
            margin: 0 0 9px;
            color: var(--navy);
            font-family: "Playfair Display", serif;
            font-size: clamp(27px, 5vw, 38px);
        }

        .intro p {
            color: var(--muted);
            font-size: 14px;
            line-height: 1.7;
        }

        .panel {
            padding: 30px;
            background: var(--white);
            border: 1px solid var(--border);
            border-radius: 16px;
            box-shadow: 0 15px 45px rgba(20, 50, 90, .07);
            margin-bottom: 20px;
        }

        .section-title {
            margin: 0 0 20px;
            color: var(--navy);
            font-size: 18px;
            font-weight: 800;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 17px;
        }

        .field.full {
            grid-column: 1 / -1;
        }

        label {
            display: block;
            margin-bottom: 8px;
            font-size: 13px;
            font-weight: 700;
        }

        input, select {
            width: 100%;
            min-height: 47px;
            padding: 12px 13px;
            border: 1px solid #dce4ee;
            border-radius: 8px;
            background: white;
            color: var(--ink);
            font: inherit;
            font-size: 13px;
        }

        input:focus, select:focus {
            outline: none;
            border-color: var(--blue);
            box-shadow: 0 0 0 3px rgba(47, 125, 195, .12);
        }

        input[type="file"] {
            padding: 10px;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            min-height: 49px;
            border: 0;
            border-radius: 8px;
            background: linear-gradient(135deg, var(--blue), var(--blue-dark));
            color: white;
            font-size: 14px;
            font-weight: 800;
            cursor: pointer;
            transition: .25s;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 9px 20px rgba(47, 125, 195, .23);
        }

        .btn:disabled {
            opacity: .65;
            cursor: wait;
            transform: none;
        }

        .invoice-summary {
            border: 1px solid var(--border);
            border-radius: 12px;
            overflow: hidden;
        }

        .invoice-heading {
            padding: 18px 20px;
            background: var(--navy);
            color: white;
        }

        .invoice-heading span {
            display: block;
            margin-bottom: 6px;
            color: #c6d8ed;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 1px;
            text-transform: uppercase;
        }

        .invoice-heading strong {
            font-size: 17px;
        }

        .invoice-body {
            padding: 20px;
        }

        .invoice-row {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            padding: 12px 0;
            border-bottom: 1px solid #edf0f5;
            font-size: 13px;
        }

        .invoice-row:last-child {
            border: 0;
        }

        .invoice-row span {
            color: var(--muted);
        }

        .invoice-row strong {
            text-align: right;
        }

        .amount {
            margin-top: 15px;
            padding: 19px;
            border-radius: 10px;
            background: #edf5fd;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
        }

        .amount span {
            color: var(--navy);
            font-size: 13px;
            font-weight: 700;
        }

        .amount strong {
            color: var(--blue-dark);
            font-size: 24px;
            font-weight: 800;
        }

        .channel-info {
            display: none;
            margin-top: 15px;
            padding: 15px;
            border: 1px solid #dceaf8;
            border-radius: 9px;
            background: #f5f9fe;
            font-size: 13px;
            line-height: 1.7;
            white-space: pre-line;
        }

        .channel-info strong {
            color: var(--navy);
        }

        .alert {
            margin-bottom: 18px;
            padding: 14px 16px;
            border-radius: 9px;
            font-size: 13px;
            line-height: 1.6;
        }

        .error {
            background: #fff0f0;
            color: #a52a2a;
        }

        .success {
            background: #e9f8ef;
            color: #176b39;
        }

        .status-note {
            padding: 15px;
            border-radius: 9px;
            background: #fff8e8;
            color: #795817;
            font-size: 13px;
            line-height: 1.7;
        }

        .footer {
            margin-top: 28px;
            text-align: center;
            color: var(--muted);
            font-size: 12px;
            line-height: 1.8;
        }

        .footer strong {
            color: var(--navy);
        }

        @media(max-width: 600px) {
            body {
                padding: 24px 13px;
            }

            .panel {
                padding: 20px 16px;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .field.full {
                grid-column: auto;
            }

            .amount strong {
                font-size: 19px;
            }
        }
    </style>
</head>

<body>

<div class="page">

    <header class="brand">
        <div class="brand-name">PRIME DIPLOMATS</div>
        <div class="brand-subtitle">EXECUTIVE PROTOCOL &amp; LEADERSHIP</div>
    </header>

    <div class="intro">
        <h1>Secure Payment Portal</h1>
        <p>
            Complete your training registration payment using the
            official payment instructions provided below.
        </p>
    </div>

    <section class="panel">
        <h2 class="section-title">Find Your Invoice</h2>

        <?php if ($error): ?>
            <div class="alert error"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="GET" action="">
            <div class="form-grid">

                <div class="field">
                    <label>Invoice Number</label>
                    <input
                        type="text"
                        name="invoice"
                        placeholder="Enter invoice number"
                        value="<?= e($invoiceNumber) ?>"
                        required
                    >
                </div>

                <div class="field">
                    <label>Payment Reference</label>
                    <input
                        type="text"
                        name="reference"
                        placeholder="Enter payment reference"
                        value="<?= e($paymentReference) ?>"
                        required
                    >
                </div>

                <div class="field full">
                    <button class="btn" type="submit">
                        Retrieve Invoice
                    </button>
                </div>

            </div>
        </form>
    </section>

    <?php if ($invoice): ?>

        <section class="panel">
            <h2 class="section-title">Invoice Summary</h2>

            <div class="invoice-summary">

                <div class="invoice-heading">
                    <span>Invoice Number</span>
                    <strong><?= e($invoice['invoice_number']) ?></strong>
                </div>

                <div class="invoice-body">

                    <div class="invoice-row">
                        <span>Registration Code</span>
                        <strong><?= e($invoice['registration_code']) ?></strong>
                    </div>

                    <div class="invoice-row">
                        <span>Training Programme</span>
                        <strong><?= e($invoice['training_title']) ?></strong>
                    </div>

                    <div class="invoice-row">
                        <span>Venue</span>
                        <strong><?= e($invoice['venue']) ?></strong>
                    </div>

                    <div class="invoice-row">
                        <span>Training Dates</span>
                        <strong>
                            <?= paymentDate($invoice['start_date']) ?>
                            – <?= paymentDate($invoice['end_date']) ?>
                        </strong>
                    </div>

                    <div class="invoice-row">
                        <span>Payment Reference</span>
                        <strong><?= e($invoice['payment_reference']) ?></strong>
                    </div>

                    <div class="amount">
                        <span>AMOUNT DUE</span>
                        <strong>
                            <?= e($invoice['currency']) ?>
                            <?= number_format((float) $invoice['amount'], 2) ?>
                        </strong>
                    </div>

                </div>
            </div>
        </section>

        <?php if ($payable): ?>

            <?php if ($channels): ?>

                <section class="panel">
                    <h2 class="section-title">Submit Your Payment</h2>

                    <div id="paymentMessage"></div>

                    <form
                        id="paymentForm"
                        method="POST"
                        enctype="multipart/form-data"
                    >

                        <input type="hidden" name="csrf_token"
                               value="<?= e(csrf_token()) ?>">

                        <input type="hidden" name="invoice_number"
                               value="<?= e($invoice['invoice_number']) ?>">

                        <input type="hidden" name="payment_reference"
                               value="<?= e($invoice['payment_reference']) ?>">

                        <div class="form-grid">

                            <div class="field full">
                                <label>Select Payment Channel</label>

                                <select
                                    name="payment_channel_id"
                                    id="paymentChannel"
                                    required
                                >
                                    <option value="">Choose payment method</option>

                                    <?php foreach ($channels as $channel): ?>
                                        <option
                                            value="<?= (int) $channel['id'] ?>"
                                            data-name="<?= e($channel['channel_name']) ?>"
                                            data-provider="<?= e($channel['provider_name'] ?? '') ?>"
                                            data-instructions="<?= e($channel['instructions'] ?? '') ?>"
                                        >
                                            <?= e($channel['channel_name']) ?>
                                            — <?= e(channelTypeLabel($channel['channel_type'])) ?>
                                        </option>
                                    <?php endforeach; ?>

                                </select>

                                <div class="channel-info" id="channelInfo">
                                    <strong id="channelName"></strong>
                                    <div id="channelInstructions"></div>
                                </div>
                            </div>

                            <div class="field full">
                                <label>Transaction Reference</label>
                                <input
                                    type="text"
                                    name="transaction_reference"
                                    placeholder="Enter transaction ID or bank reference"
                                    maxlength="150"
                                    required
                                >
                            </div>

                            <div class="field full">
                                <label>Upload Payment Receipt</label>
                                <input
                                    type="file"
                                    name="payment_proof"
                                    accept=".pdf,.jpg,.jpeg,.png,.webp"
                                    required
                                >
                                <small class="muted">
                                    Accepted formats: PDF, JPG, PNG, WEBP. Maximum 5 MB.
                                </small>
                            </div>

                            <div class="field full">
                                <button type="submit" class="btn" id="submitPayment">
                                    Submit Payment for Verification
                                </button>
                            </div>

                        </div>
                    </form>
                </section>

            <?php else: ?>

                <div class="alert error">
                    No payment channels are currently available.
                    Please contact PRIME DIPLOMATS.
                </div>

            <?php endif; ?>

        <?php else: ?>

            <div class="status-note">
                <?php if ($invoice['status'] === 'paid'): ?>
                    This invoice has already been paid.
                <?php elseif ($invoice['status'] === 'cancelled'): ?>
                    This invoice has been cancelled.
                <?php elseif ($invoice['registration_status'] === 'invitation_sent'): ?>
                    Your invitation has already been issued.
                <?php else: ?>
                    This invoice is not currently available for payment.
                    Please contact the administration office.
                <?php endif; ?>
            </div>

        <?php endif; ?>

    <?php endif; ?>

    <footer class="footer">
        <strong>PRIME DIPLOMATS</strong><br>
        Represent with Excellence, Lead with Confidence.<br>
        For assistance: info@primediplomats.co.tz
    </footer>

</div>

<script>
const channelSelect = document.getElementById('paymentChannel');

if (channelSelect) {
    channelSelect.addEventListener('change', function () {
        const option = this.options[this.selectedIndex];
        const info = document.getElementById('channelInfo');

        if (!this.value) {
            info.style.display = 'none';
            return;
        }

        const provider = option.dataset.provider || '';
        const instructions = option.dataset.instructions || '';

        document.getElementById('channelName').textContent =
            option.dataset.name + (provider ? ' — ' + provider : '');

        document.getElementById('channelInstructions').textContent =
            instructions || 'Please follow the official payment instructions.';

        info.style.display = 'block';
    });
}

const paymentForm = document.getElementById('paymentForm');

if (paymentForm) {
    paymentForm.addEventListener('submit', async function (event) {
        event.preventDefault();

        const button = document.getElementById('submitPayment');
        const message = document.getElementById('paymentMessage');

        button.disabled = true;
        button.textContent = 'Submitting...';
        message.innerHTML = '';

        try {
            const response = await fetch(
                '../api/payments/submit.php',
                {
                    method: 'POST',
                    body: new FormData(paymentForm),
                    credentials: 'same-origin'
                }
            );

            const result = await response.json();

            if (!response.ok || !result.success) {
                throw new Error(result.message || 'Payment submission failed.');
            }

            message.innerHTML = '';

            const alert = document.createElement('div');
            alert.className = 'alert success';
            alert.textContent =
                result.message + ' Payment ID: ' + result.payment_id;

            message.appendChild(alert);

            paymentForm.reset();
            paymentForm.style.display = 'none';

        } catch (error) {
            const alert = document.createElement('div');
            alert.className = 'alert error';
            alert.textContent = error.message;

            message.appendChild(alert);

            button.disabled = false;
            button.textContent = 'Submit Payment for Verification';
        }
    });
}
</script>

</body>
</html>
