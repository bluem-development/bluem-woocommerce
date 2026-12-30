<?php

declare(strict_types=1);

// Local test portal. Only the opaque transaction ID crosses the browser boundary.
$transactionId = $_GET['id'] ?? '';
if (!is_string($transactionId) || !preg_match('/^[a-f0-9]{32}$/D', $transactionId)) {
    http_response_code(400);
    exit;
}
$file = "/tmp/identity-$transactionId.json";
if (!is_file($file)) {
    http_response_code(404);
    exit;
}
$fixture = json_decode(file_get_contents($file), true);
$providers = ['INGBNL2A' => 'iDIN (ING)', 'BMIDBEBB' => 'itsme'];
$outcomes = ['Success', 'Underage', 'Cancelled', 'Expired', 'Open', 'Pending', 'Failure', 'Malformed', 'Missing', 'Mismatch'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $outcome = $_POST['outcome'] ?? '';
    $provider = $_POST['provider'] ?? '';
    if (!isset($providers[$provider]) || !in_array($outcome, $outcomes, true)) {
        http_response_code(400);
        exit;
    }
    $fixture['provider'] = $provider;
    $fixture['outcome'] = $outcome;
    file_put_contents($file, json_encode($fixture), LOCK_EX);
    header('Location: ' . $fixture['return'], true, 303);
    exit;
}
?>
<!doctype html>
<html lang="nl"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Lokale identiteitscontrole</title>
<style>body{font:18px/1.6 system-ui;color:#153257;background:#eef5fa}main{max-width:28em;margin:8vh auto;background:white;padding:2em;border-radius:1em}select,button{display:block;font:inherit;width:100%;margin:4px 0 1em;padding:.6em;border-radius:.4em}button{background:#154f85;color:white;border:0}</style>
<main><strong>BLUEM · LOKALE SIMULATIE</strong><h1>Identiteitscontrole</h1>
<p>Alleen fictieve gegevens. Er wordt geen bank of app benaderd.</p>
<form method="post"><label>Methode<select name="provider">
<?php foreach ($providers as $bic => $label) : ?>
<option value="<?= $bic ?>"><?= $label ?></option>
<?php endforeach; ?>
</select></label><label>Testresultaat<select name="outcome">
<?php foreach ($outcomes as $outcome) : ?>
<option><?= $outcome ?></option>
<?php endforeach; ?>
</select></label><button>Terug naar de winkel</button></form></main></html>
