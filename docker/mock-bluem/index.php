<?php

declare(strict_types=1);

$contentType = $_SERVER['HTTP_CONTENT_TYPE'] ?? '';
$requestBody = file_get_contents('php://input') ?: '';

if (!str_contains($contentType, 'type=')) {
    http_response_code(400);
    echo '<Error>Missing Bluem transaction type</Error>';
    exit;
}

$transactionType = strtoupper((string) preg_replace('/.*type=([^; ]+).*/', '$1', $contentType));
$isPaymentStatusRequest = $transactionType === 'PSX';
$isMandateRequest = $transactionType === 'TRX';
$isMandateStatusRequest = $transactionType === 'SRX';
$isIdentityRequest = $transactionType === 'ITX';
$isIdentityStatusRequest = $transactionType === 'ISX';
$isStatusRequest = $isPaymentStatusRequest || $isMandateStatusRequest || $isIdentityStatusRequest;

// Dedicated local fixture for an ambiguous HTTP 200 eMandate response.
if ($isMandateRequest && parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) === '/empty-mandate-response') {
    http_response_code(200);
    header('Content-Type: application/xml; charset=UTF-8');
    exit;
}
$transactionId = 'ACCEPTANCETX1';
$entranceCode = 'ACCEPTANCEENTRANCE1';
$debtorReference = 'ACCEPTANCEORDER1';
$mandateId = 'ACCEPTANCEMANDATE1';

if (($isPaymentStatusRequest || $isIdentityStatusRequest) && preg_match('/<TransactionID>([^<]+)<\/TransactionID>/', $requestBody, $matches) === 1) {
    $transactionId = (string) $matches[1];
}

if (($isMandateRequest || $isMandateStatusRequest) && preg_match('/<MandateID>([^<]+)<\/MandateID>/', $requestBody, $matches) === 1) {
    $mandateId = (string) $matches[1];
}

if ($isMandateRequest) {
    $transactionId = 'ACCEPTANCEMANDATETX1';
    $entranceCode = 'ACCEPTANCEMANDATEENTRANCE1';
}

if ($isIdentityRequest) {
    $transactionId = bin2hex(random_bytes(16));
    $entranceCode = bin2hex(random_bytes(12));
    $request = simplexml_load_string(substr($requestBody, strlen('xmlRequest=')))->IdentityTransactionRequest;
    $debtorReference = htmlspecialchars((string) $request->DebtorReference, ENT_XML1);
    $return = (string) $request->DebtorReturnURL;
    if (parse_url($return, PHP_URL_HOST) !== 'localhost') {
        http_response_code(400);
        exit;
    }
    $categories = $request->RequestCategory;
    $age = $categories->AgeCheckRequest;
    $portal = getenv('BLUEM_TEST_PORTAL') ?: 'https://mock-bluem.invalid';
    file_put_contents("/tmp/identity-$transactionId.json", json_encode([
        'return' => $return,
        'age' => (string) $age['action'] === 'request' ? (int) $age['ageOrOlder'] : null,
        'birth' => (string) $categories->BirthDateRequest['action'] === 'request',
        'customer' => (string) $categories->CustomerIDRequest['action'] === 'request',
        'name' => (string) $categories->NameRequest['action'] === 'request',
        'outcome' => 'Open',
        'provider' => 'INGBNL2A',
        'entrance' => $entranceCode,
    ]));
}

header('Content-Type: application/xml; charset=UTF-8');

if ($isPaymentStatusRequest) {
    $status = $transactionId === 'ACCEPTANCEPENDING1' ? 'Pending' : 'Success';
    echo <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<EPaymentInterface createDateTime="2026-08-03T00:00:00Z" messageCount="1" mode="direct" senderID="acceptance" type="StatusUpdate" version="1.0">
    <PaymentStatusUpdate entranceCode="{$entranceCode}">
        <CreationDateTime>2026-08-03T00:00:00Z</CreationDateTime>
        <PaymentReference>ACCEPTANCE-PAYMENT-1</PaymentReference>
        <DebtorReference>{$debtorReference}</DebtorReference>
        <TransactionID>{$transactionId}</TransactionID>
        <Status>{$status}</Status>
        <Amount>12.34</Amount>
        <AmountPaid>12.34</AmountPaid>
        <Currency>EUR</Currency>
        <PaymentMethod>IDEAL</PaymentMethod>
    </PaymentStatusUpdate>
</EPaymentInterface>
XML;
    exit;
}

if ($isMandateStatusRequest) {
    echo <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<EMandateInterface createDateTime="2026-08-03T00:00:00Z" messageCount="1" mode="direct" senderID="acceptance" type="StatusUpdate" version="1.0">
    <EMandateStatusUpdate entranceCode="ACCEPTANCEMANDATEENTRANCE1">
        <EMandateStatus>
            <Status>Success</Status>
            <MandateID>{$mandateId}</MandateID>
            <PurchaseID>ACCEPTANCEPURCHASE1</PurchaseID>
            <AcceptanceReport>
                <DebtorIBAN>NL66ABNA4097012428</DebtorIBAN>
                <DebtorBankID>ABNANL2A</DebtorBankID>
                <DebtorAccountName>Bluem Acceptance</DebtorAccountName>
                <MaxAmount>250.00</MaxAmount>
            </AcceptanceReport>
        </EMandateStatus>
    </EMandateStatusUpdate>
</EMandateInterface>
XML;
    exit;
}

if ($isIdentityStatusRequest) {
    if (!preg_match('/^[a-f0-9]{32}$/D', $transactionId) || !is_file("/tmp/identity-$transactionId.json")) {
        http_response_code(404);
        exit;
    }
    $fixture = json_decode(file_get_contents("/tmp/identity-$transactionId.json"), true);
    $outcome = $fixture['outcome'];
    if ($outcome === 'Malformed') {
        exit('<IdentityInterface>');
    }
    $status = in_array($outcome, ['Underage', 'Missing', 'Mismatch'], true) ? 'Success' : $outcome;
    $entranceCode = $fixture['entrance'];
    $authority = $fixture['provider'];
    $now = gmdate('Y-m-d\TH:i:s.000\Z');
    $report = '';
    if ($status === 'Success' && $outcome !== 'Missing') {
        $report = "<IdentityReport><DateTime>$now</DateTime>";
        if ($fixture['customer']) {
            $report .= '<CustomerIDResponse>TestCustomer</CustomerIDResponse>';
        }
        if ($fixture['name']) {
            $report .= '<NameResponse><LegalLastName>Example</LegalLastName></NameResponse>';
        }
        if ($fixture['birth']) {
            $birth = $outcome === 'Underage' ? gmdate('Y-m-d') : '1980-01-01';
            $report .= "<BirthDateResponse>$birth</BirthDateResponse>";
        }
        if ($fixture['age']) {
            $passed = $outcome === 'Underage' ? 'false' : 'true';
            $report .= sprintf('<AgeCheckResponse ageOrOlder="%d">%s</AgeCheckResponse>', $fixture['age'], $passed);
        }
        $report .= '</IdentityReport>';
    }
    if ($outcome === 'Mismatch') {
        $transactionId = 'OtherTransaction';
    }
    echo <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<IdentityInterface createDateTime="{$now}" messageCount="1" mode="direct" senderID="S0001" type="StatusUpdate" version="1.0">
    <IdentityStatusUpdate entranceCode="{$entranceCode}">
        <CreationDateTime>{$now}</CreationDateTime>
        <TransactionID>{$transactionId}</TransactionID>
        <Status>{$status}</Status>
        <AuthenticationAuthorityID>{$authority}</AuthenticationAuthorityID>
        {$report}
    </IdentityStatusUpdate>
</IdentityInterface>
XML;
    exit;
}

if ($isMandateRequest) {
    echo <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<EMandateInterface createDateTime="2026-08-03T00:00:00Z" messageCount="1" mode="direct" senderID="acceptance" type="TransactionRequest" version="1.0">
    <EMandateTransactionResponse entranceCode="{$entranceCode}">
        <TransactionURL>https://mock-bluem.invalid/mandate/transaction/{$transactionId}</TransactionURL>
        <TransactionID>{$transactionId}</TransactionID>
        <MandateID>{$mandateId}</MandateID>
    </EMandateTransactionResponse>
</EMandateInterface>
XML;
    exit;
}

if ($isIdentityRequest) {
    echo <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<IdentityInterface createDateTime="2026-08-03T00:00:00.000Z" messageCount="1" mode="direct" senderID="S0001" type="TransactionResponse" version="1.0">
    <IdentityTransactionResponse entranceCode="{$entranceCode}">
        <DebtorReference>{$debtorReference}</DebtorReference>
        <TransactionID>{$transactionId}</TransactionID>
        <TransactionURL>{$portal}/identity.php?id={$transactionId}</TransactionURL>
    </IdentityTransactionResponse>
</IdentityInterface>
XML;
    exit;
}

echo <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<EPaymentInterface createDateTime="2026-08-03T00:00:00Z" messageCount="1" mode="direct" senderID="acceptance" type="TransactionRequest" version="1.0">
    <PaymentTransactionResponse entranceCode="{$entranceCode}">
        <TransactionURL>https://mock-bluem.invalid/payment/transaction/{$transactionId}</TransactionURL>
        <TransactionID>{$transactionId}</TransactionID>
        <DebtorReference>{$debtorReference}</DebtorReference>
        <PaymentReference>ACCEPTANCE-PAYMENT-1</PaymentReference>
    </PaymentTransactionResponse>
</EPaymentInterface>
XML;
