<?php

require_once __DIR__ . '/../../../init.php';
require_once __DIR__ . '/../../../includes/gatewayfunctions.php';
require_once __DIR__ . '/../../../includes/invoicefunctions.php';

$gatewayModuleName = 'nagorikpay';
$gatewayParams = getGatewayVariables($gatewayModuleName);

if (!$gatewayParams['type']) {
    http_response_code(403);
    die('Module Not Activated');
}

$invoiceId = isset($_GET['invoice']) ? (int) $_GET['invoice'] : 0;
$transactionId = isset($_REQUEST['transactionId']) ? trim($_REQUEST['transactionId']) : '';

if ($invoiceId <= 0 || $transactionId === '') {
    http_response_code(400);
    die('Missing invoice or transaction ID');
}

// If a Webhook Secret is configured in WHMCS, verify the HMAC-SHA256
// signature NagorikPay sends with every webhook delivery.
// Signed message: timestamp + "." + raw request body.
$webhookSecret = isset($gatewayParams['webhookSecret']) ? trim($gatewayParams['webhookSecret']) : '';
if ($webhookSecret !== '') {
    $timestamp = isset($_SERVER['HTTP_X_NAGORIKPAY_TIMESTAMP']) ? $_SERVER['HTTP_X_NAGORIKPAY_TIMESTAMP'] : '';
    $signature = isset($_SERVER['HTTP_X_NAGORIKPAY_SIGNATURE']) ? $_SERVER['HTTP_X_NAGORIKPAY_SIGNATURE'] : '';
    $rawBody = file_get_contents('php://input');

    if ($timestamp === '' || abs(time() - (int) $timestamp) > 300 || $signature === '') {
        logTransaction($gatewayModuleName, $_REQUEST, 'Webhook signature missing or stale');
        http_response_code(401);
        die('Invalid webhook signature');
    }

    $expected = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $rawBody, $webhookSecret);
    if (!hash_equals($expected, $signature)) {
        logTransaction($gatewayModuleName, $_REQUEST, 'Webhook signature mismatch');
        http_response_code(401);
        die('Invalid webhook signature');
    }
}

// Never trust amounts sent to this callback. Always confirm the payment
// server-to-server with NagorikPay using the API key from WHMCS settings.
$apiKey = isset($gatewayParams['apiKey']) ? trim($gatewayParams['apiKey']) : '';
if ($apiKey === '') {
    http_response_code(500);
    die('Gateway not configured');
}

$curl = curl_init('https://secure-pay.nagorikpay.com/api/transaction/verify');
curl_setopt_array($curl, array(
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode(array('transaction_id' => $transactionId)),
    CURLOPT_HTTPHEADER => array(
        'Content-Type: application/json',
        'API-KEY: ' . $apiKey,
    ),
    CURLOPT_TIMEOUT => 30,
));

$response = curl_exec($curl);
curl_close($curl);

$result = json_decode($response, true);
$data = (is_array($result) && isset($result['data']) && is_array($result['data']))
    ? $result['data']
    : array();

$verified = isset($result['status']) && $result['status'] === 'success'
    && isset($data['status']) && strtolower($data['status']) === 'completed'
    && isset($data['transaction_id']) && (string) $data['transaction_id'] === $transactionId;

if (!$verified) {
    logTransaction($gatewayModuleName, $result, 'Payment not verified as completed');
    http_response_code(200);
    die('Payment not completed');
}

// The payment must have been created for this exact invoice, and the
// verified BDT amount must cover the amount that was requested for it.
// This stops a small completed payment being replayed against a
// larger invoice.
$metadata = (isset($data['metadata']) && is_array($data['metadata'])) ? $data['metadata'] : array();

if (!isset($metadata['invoice_id']) || (int) $metadata['invoice_id'] !== $invoiceId
    || !isset($metadata['invoice_amount']) || !isset($metadata['amount_bdt'])) {
    logTransaction($gatewayModuleName, $result, 'Invoice metadata mismatch');
    http_response_code(200);
    die('Invoice mismatch');
}

$paidAmountBdt = isset($data['amount']) ? (float) $data['amount'] : 0;
$expectedAmountBdt = (float) $metadata['amount_bdt'];

if ($paidAmountBdt + 0.01 < $expectedAmountBdt) {
    logTransaction($gatewayModuleName, $result, 'Paid amount is less than the invoice amount');
    http_response_code(200);
    die('Amount mismatch');
}

$invoiceId = checkCbInvoiceID($invoiceId, $gatewayModuleName);
checkCbTransID($transactionId);

// Apply the payment in the invoice currency, not in BDT.
$paymentAmount = (float) $metadata['invoice_amount'];
$paymentFeeBdt = isset($data['fee']) ? (float) $data['fee'] : 0;
$paymentFee = $paymentFeeBdt;

$invoiceCurrency = isset($metadata['invoice_currency']) ? strtoupper($metadata['invoice_currency']) : 'BDT';
$currencyRate = isset($gatewayParams['currency_rate']) ? (float) $gatewayParams['currency_rate'] : 0;
if ($invoiceCurrency === 'USD' && $currencyRate > 0) {
    $paymentFee = round($paymentFeeBdt / $currencyRate, 2);
}

addInvoicePayment(
    $invoiceId,
    $transactionId,
    $paymentAmount,
    $paymentFee,
    $gatewayModuleName
);

logTransaction($gatewayModuleName, $result, 'Successful');

http_response_code(200);
echo 'OK';
