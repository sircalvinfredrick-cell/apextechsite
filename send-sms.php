<?php
session_start();
$c = require __DIR__ . '/sms-config.php';
$_SESSION['token'] ??= bin2hex(random_bytes(16));
$note = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $msg = trim($_POST['message'] ?? '');
    $nums = [];
    foreach (preg_split('/[,;\r\n]+/', $_POST['numbers'] ?? '') as $n) {
        $n = preg_replace('/\D/', '', $n);
        if (preg_match('/^(?:256|0)?(7\d{8})$/', $n, $m)) $nums['256' . $m[1]] = true;
    }
    if (!hash_equals($_SESSION['token'], $_POST['token'] ?? '')) $note = 'Session expired. Try again.';
    elseif (!hash_equals($c['password'], $_POST['password'] ?? '')) { sleep(2); $note = 'Wrong password.'; }
    elseif (!$nums || $msg === '') $note = 'Add a message and at least one valid number.';
    else {
        if (count($nums) > 100) $note = 'Send at most 100 numbers at a time.';
        else {
            set_time_limit(0);
            $sent = 0;
            foreach (array_keys($nums) as $n) {
                $ch = curl_init('https://ugatext.com/api/v1/sms/send');
                curl_setopt_array($ch, [
                    CURLOPT_POST => true,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT => 30,
                    CURLOPT_HTTPHEADER => [
                        'Content-Type: application/json',
                        'Client-ID: ' . $c['client_id'],
                        'Client-Secret: ' . $c['client_secret'],
                        // Same form + number + message is only sent once
                        'Idempotency-Key: ' . hash('sha256', $_SESSION['token'] . $n . $msg),
                    ],
                    CURLOPT_POSTFIELDS => json_encode(['to' => '+' . $n, 'sender_id' => $c['sender_id'], 'message' => $msg]),
                ]);
                $res = curl_exec($ch);
                $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                if ($code === 200) { $sent++; continue; }
                $note .= "Stopped at +$n: HTTP $code " . ($res ?: curl_error($ch)) . "\n";
                break;
            }
            $note .= "Accepted: $sent of " . count($nums);
            if ($sent === count($nums)) $_SESSION['token'] = bin2hex(random_bytes(16)); // allow a new send
        }
    }
}
$h = fn($s) => htmlspecialchars($s, ENT_QUOTES);
?><!doctype html>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>Apex Bulk SMS</title>
<style>body{font-family:sans-serif;max-width:32rem;margin:2rem auto;padding:0 1rem}input,textarea,button{width:100%;box-sizing:border-box;padding:.6rem;margin:.3rem 0 1rem}pre{white-space:pre-wrap}</style>
<h1>Send bulk SMS</h1>
<pre><?= $h($note) ?></pre>
<form method="post">
<input type="hidden" name="token" value="<?= $h($_SESSION['token']) ?>">
<label>Admin password<input type="password" name="password" required></label>
<label>Numbers (one per line or comma separated)<textarea name="numbers" rows="6" required></textarea></label>
<label>Message (160 characters = 1 SMS)<textarea name="message" rows="4" required></textarea></label>
<button>Send</button>
</form>
