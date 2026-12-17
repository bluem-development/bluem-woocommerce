<?php

declare(strict_types=1);

use Bluem\BluemPHP\Bluem;
use Bluem\BluemPHP\Validators\WebhookSignatureValidation;
use RobRichards\XMLSecLibs\XMLSecurityDSig;
use RobRichards\XMLSecLibs\XMLSecurityKey;

require dirname(__DIR__) . '/vendor/autoload.php';

[, $outputDir, $transactionId, $entranceCode] = $argv;
foreach ([$transactionId, $entranceCode] as $identifier) {
    if (!preg_match('/\A[A-Z0-9]+\z/', $identifier)) {
        throw new RuntimeException('Unexpected acceptance fixture identifier.');
    }
}

$privateKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
if ($privateKey === false || !openssl_pkey_export($privateKey, $privatePem)) {
    throw new RuntimeException('Could not generate the disposable webhook signing key.');
}
$csr = openssl_csr_new(['commonName' => 'bluem-webhook-acceptance.invalid'], $privateKey);
$certificate = $csr === false ? false : openssl_csr_sign($csr, null, $privateKey, 1);
if ($certificate === false || !openssl_x509_export($certificate, $certificatePem)) {
    throw new RuntimeException('Could not generate the disposable webhook certificate.');
}

// Loading the SDK entry class defines its environment constants.
class_exists(Bluem::class);
// Use the SDK's own TEST certificate selection, including any date cutover.
$certificatePath = new ReflectionMethod(WebhookSignatureValidation::class, 'getPublicKeyFilePath');
$certificateName = basename($certificatePath->invoke(new WebhookSignatureValidation(BLUEM_ENVIRONMENT_TESTING)));

$xml = new DOMDocument('1.0', 'UTF-8');
$xml->loadXML(<<<XML
<Bluem>
  <EPaymentInterface senderID="S0001" type="StatusUpdate" messageCount="1">
    <PaymentStatusUpdate entranceCode="$entranceCode">
      <TransactionID>$transactionId</TransactionID>
      <Status>Success</Status>
    </PaymentStatusUpdate>
  </EPaymentInterface>
</Bluem>
XML);
$signature = new XMLSecurityDSig('');
$signature->setCanonicalMethod(XMLSecurityDSig::EXC_C14N);
$signature->addReference(
    $xml,
    XMLSecurityDSig::SHA256,
    ['http://www.w3.org/2000/09/xmldsig#enveloped-signature', XMLSecurityDSig::EXC_C14N],
    ['force_uri' => true]
);
$key = new XMLSecurityKey(XMLSecurityKey::RSA_SHA256, ['type' => 'private']);
$key->loadKey($privatePem);
$signature->sign($key);
$keyInfo = $signature->createNewSignNode('KeyInfo');
$keyInfo->appendChild($signature->createNewSignNode('KeyName', 'bluem-webhook-acceptance'));
$signature->sigNode->appendChild($keyInfo);
$signature->appendSignature($xml->documentElement);

// Only the public certificate and synthetic XML leave this process.
if (file_put_contents("$outputDir/certificate.pem", $certificatePem) === false
    || $xml->save("$outputDir/webhook.xml") === false
) {
    throw new RuntimeException('Could not write the acceptance webhook fixture.');
}
echo $certificateName, PHP_EOL;
