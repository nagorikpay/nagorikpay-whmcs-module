<?php

if (!defined("WHMCS")) {
    die("This file cannot be accessed directly");
}

function nagorikpay_MetaData()
{
    return array(
        'DisplayName' => 'NagorikPay',
        'APIVersion' => '1.1',
        'DisableLocalCreditCardInput' => true,
        'TokenisedStorage' => false,
    );
}

function nagorikpay_config()
{
    return array(
        'FriendlyName' => array(
            'Type' => 'System',
            'Value' => 'NagorikPay',
        ),
        'apiKey' => array(
            'FriendlyName' => 'API Key',
            'Type' => 'password',
            'Size' => '60',
            'Default' => '',
            'Description' => 'Enter your NagorikPay brand API key',
        ),
        'webhookSecret' => array(
            'FriendlyName' => 'Webhook Secret',
            'Type' => 'password',
            'Size' => '60',
            'Default' => '',
            'Description' => 'Optional. If you generated a Webhook Secret in the NagorikPay merchant panel (Brands > Webhook Secret), enter it here so webhook signatures can be verified.',
        ),
        'currency_rate' => array(
            'FriendlyName' => 'Currency Rate',
            'Type' => 'text',
            'Size' => '20',
            'Default' => '85',
            'Description' => 'USD to BDT rate. Used only when the invoice currency is USD.',
        ),
    );
}

function nagorikpay_link($params)
{
    if (isset($_POST['nagorikpay_pay'])) {
        $result = nagorikpay_create_payment($params);

        if (!empty($result['payment_url'])) {
            header('Location: ' . $result['payment_url']);
            exit;
        }

        $message = isset($result['message']) && $result['message'] !== ''
            ? $result['message']
            : 'Unable to create the NagorikPay payment. Please try again.';

        return '<div class="alert alert-danger">' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</div>'
            . nagorikpay_pay_button($params);
    }

    return nagorikpay_pay_button($params);
}

function nagorikpay_pay_button($params)
{
    $label = isset($params['langpaynow']) && $params['langpaynow'] !== ''
        ? $params['langpaynow']
        : 'Pay Now';

    return '<form method="post" action="">'
        . '<input type="submit" name="nagorikpay_pay" class="btn btn-primary" value="'
        . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '" />'
        . '</form>';
}

function nagorikpay_create_payment($params)
{
    $apiKey = isset($params['apiKey']) ? trim($params['apiKey']) : '';
    if ($apiKey === '') {
        return array('message' => 'NagorikPay API key is not configured.');
    }

    $invoiceId = (int) $params['invoiceid'];
    $invoiceAmount = (float) $params['amount'];
    $invoiceCurrency = isset($params['currency']) ? strtoupper($params['currency']) : 'BDT';
    $currencyRate = isset($params['currency_rate']) ? (float) $params['currency_rate'] : 0;

    if ($invoiceCurrency === 'USD') {
        if ($currencyRate <= 0) {
            return array('message' => 'NagorikPay currency rate is not configured.');
        }
        $amountBdt = round($invoiceAmount * $currencyRate, 2);
    } else {
        // NagorikPay settles in BDT. For any other invoice currency the
        // invoice amount is sent as-is, matching the original module.
        $amountBdt = round($invoiceAmount, 2);
    }

    $systemUrl = rtrim($params['systemurl'], '/');
    $invoiceUrl = $systemUrl . '/viewinvoice.php?id=' . $invoiceId;

    $data = array(
        'cus_name' => trim($params['clientdetails']['firstname'] . ' ' . $params['clientdetails']['lastname']),
        'cus_email' => $params['clientdetails']['email'],
        'amount' => $amountBdt,
        // The API key is deliberately NOT placed in the webhook URL.
        // The callback reads it from the WHMCS gateway settings instead.
        'webhook_url' => $systemUrl . '/modules/gateways/callback/nagorikpay.php?invoice=' . $invoiceId,
        'success_url' => $invoiceUrl,
        'cancel_url' => $invoiceUrl,
        // Bind this payment to the invoice so the callback can verify
        // that the transaction, invoice and amount all match.
        'metadata' => array(
            'invoice_id' => $invoiceId,
            'invoice_amount' => $invoiceAmount,
            'invoice_currency' => $invoiceCurrency,
            'amount_bdt' => $amountBdt,
        ),
    );

    $curl = curl_init('https://secure-pay.nagorikpay.com/api/payment/create');
    curl_setopt_array($curl, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($data),
        CURLOPT_HTTPHEADER => array(
            'Content-Type: application/json',
            'API-KEY: ' . $apiKey,
        ),
        CURLOPT_TIMEOUT => 30,
    ));

    $response = curl_exec($curl);
    $curlError = curl_error($curl);
    curl_close($curl);

    if ($response === false) {
        return array('message' => 'Could not connect to NagorikPay: ' . $curlError);
    }

    $result = json_decode($response, true);
    if (!is_array($result)) {
        return array('message' => 'Invalid response from NagorikPay.');
    }

    if (empty($result['status']) || empty($result['payment_url'])) {
        return array(
            'message' => isset($result['message']) ? $result['message'] : 'NagorikPay could not create the payment.',
        );
    }

    return array('payment_url' => $result['payment_url']);
}
