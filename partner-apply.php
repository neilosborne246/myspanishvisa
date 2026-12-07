<?php
/* My Spanish Visa: partner application -> e-mail (owner 7 Dec 2026).
   The recipient is NOT in this file (the repository is public). It is read from a private config file
   outside the web root:  <domain dir>/msv-private/partner-form.php  which returns
   ['to' => '...', 'from' => 'no-reply@myspanishvisa.com']
   Responses are JSON: {"ok":true} or {"ok":false,"error":"..."}; the recipient is never echoed. */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

function out($code, $arr) { http_response_code($code); echo json_encode($arr); exit; }

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') out(405, ['ok' => false, 'error' => 'method']);

$origin = $_SERVER['HTTP_ORIGIN'] ?? ($_SERVER['HTTP_REFERER'] ?? '');
if (!preg_match('~^https://(www\.)?myspanishvisa\.com(/|$)~', $origin)) out(403, ['ok' => false, 'error' => 'origin']);

$raw = file_get_contents('php://input', false, null, 0, 20000);
$d = json_decode($raw, true);
if (!is_array($d)) out(400, ['ok' => false, 'error' => 'format']);

function f($d, $k, $max) {
  $v = isset($d[$k]) && is_string($d[$k]) ? trim($d[$k]) : '';
  $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v);
  return function_exists('mb_substr') ? mb_substr($v, 0, $max, 'UTF-8') : substr($v, 0, $max);
}
$name = f($d, 'name', 120); $email = f($d, 'email', 160); $biz = f($d, 'business', 160); $web = f($d, 'website', 300);
$country = f($d, 'country', 80); $cat = f($d, 'category', 80); $vol = f($d, 'volume', 40); $aud = f($d, 'audience', 3000);
$lang = f($d, 'lang', 10); $page = f($d, 'page', 200); $hp = f($d, 'hp', 200); $elapsed = (int)($d['elapsed'] ?? 0);

// spam: honeypot or instant submit -> pretend success, send nothing
if ($hp !== '' || $elapsed < 3000) out(200, ['ok' => true]);

$CATS = ['Influencer or content creator', 'Community organiser', 'Estate agent', 'Insurance agent or company',
         'Relocation or moving company', 'Tax adviser', 'Other business'];
$VOLS = ['', 'Not sure yet', '1–2 a month', '3–5 a month', '6–10 a month', 'More than 10 a month'];
$bad = [];
if (strlen($name) < 2) $bad[] = 'name';
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $email)) $bad[] = 'email';
if (strlen($country) < 2) $bad[] = 'country';
if (!in_array($cat, $CATS, true)) $bad[] = 'category';
if (!in_array($vol, $VOLS, true)) $bad[] = 'volume';
if (strlen($aud) < 5) $bad[] = 'audience';
if ($bad) out(422, ['ok' => false, 'error' => 'fields', 'fields' => $bad]);

// rate limit: 5 applications per IP per hour
$ip = $_SERVER['REMOTE_ADDR'] ?? '0';
$rl = sys_get_temp_dir() . '/msvp_' . hash('sha256', $ip . '|msv-partner');
$now = time(); $hits = [];
if (is_file($rl)) { $hits = array_filter(array_map('intval', explode(',', (string)@file_get_contents($rl))), function ($t) use ($now) { return $t > $now - 3600; }); }
if (count($hits) >= 5) out(429, ['ok' => false, 'error' => 'rate']);
$hits[] = $now; @file_put_contents($rl, implode(',', $hits), LOCK_EX);

$cfgFile = dirname(__DIR__) . '/msv-private/partner-form.php';
$cfg = is_file($cfgFile) ? include $cfgFile : null;
if (!is_array($cfg) || empty($cfg['to']) || !filter_var($cfg['to'], FILTER_VALIDATE_EMAIL)) out(500, ['ok' => false, 'error' => 'config']);
$from = (!empty($cfg['from']) && filter_var($cfg['from'], FILTER_VALIDATE_EMAIL)) ? $cfg['from'] : 'no-reply@myspanishvisa.com';

$ng = function ($v) { return $v === '' ? 'Not given' : $v; };
$body = "New partner application from myspanishvisa.com\n\n"
      . "Full name: $name\nEmail address: $email\nBusiness name: " . $ng($biz) . "\nWebsite or social profile: " . $ng($web)
      . "\nCountry: $country\nPartner category: $cat\nEstimated referrals per month: " . $ng($vol)
      . "\nPage language: " . $ng($lang) . "\nPage: " . $ng($page) . "\nSent: " . gmdate('Y-m-d H:i') . " UTC\n\n"
      . "Audience or clients:\n$aud\n";
$subject = '=?UTF-8?B?' . base64_encode('Partner application: ' . $name) . '?=';
$headers = "From: My Spanish Visa website <$from>\r\nReply-To: $email\r\nMIME-Version: 1.0\r\n"
         . "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\nX-Mailer: msv-partner-form";
$sent = @mail($cfg['to'], $subject, $body, $headers, '-f' . $from);
if (!$sent) out(502, ['ok' => false, 'error' => 'send']);
out(200, ['ok' => true]);
