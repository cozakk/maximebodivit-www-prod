<?php

$config = require __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../smtp.php';

apply_security_headers();
apply_cors($config, false);
handle_options(['POST']);
require_method('POST');

$body = get_json_body();
$name = trim((string) ($body['name'] ?? ''));
$email = trim((string) ($body['email'] ?? ''));
$message = trim((string) ($body['message'] ?? ''));
$project = trim((string) ($body['project'] ?? ''));
$honeypot = trim((string) ($body['website'] ?? ''));
$phone = trim((string) ($body['phone'] ?? ''));
$date = trim((string) ($body['date'] ?? ''));
$location = trim((string) ($body['location'] ?? ''));
$guests = trim((string) ($body['guests'] ?? ''));
$budget = trim((string) ($body['budget'] ?? ''));
$drone = trim((string) ($body['drone'] ?? ''));

if ($honeypot !== '') {
  send_json(['ok' => true]);
  exit;
}

if ($name === '' || $email === '') {
  send_json(['error' => 'invalid_payload'], 400);
  exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
  send_json(['error' => 'invalid_email'], 400);
  exit;
}

$lines = [
  "Nom: {$name}",
  "Email: {$email}",
  "Projet: {$project}"
];

if ($phone !== '') {
  $lines[] = "Telephone: {$phone}";
}
if ($date !== '') {
  $lines[] = "Date: {$date}";
}
if ($location !== '') {
  $lines[] = "Lieu: {$location}";
}
if ($guests !== '') {
  $lines[] = "Invités: {$guests}";
}
if ($budget !== '') {
  $lines[] = "Budget: {$budget}";
}
if ($drone !== '') {
  $lines[] = "Option drone: {$drone}";
}

$lines[] = "";
$lines[] = "Message:";
$lines[] = $message !== '' ? $message : '—';

$subject = match (true) {
  str_starts_with($project, 'Carte cadeau') => 'Demande de carte cadeau',
  str_starts_with($project, 'Boutique') => 'Demande de la boutique',
  default => 'Nouveau message via le site'
};
$bodyText = implode("\n", $lines) . "\n";

$env = $config['APP_ENV'] ?? 'prod';
if ($env !== 'prod') {
  $logDir = __DIR__ . '/../logs';
  if (!is_dir($logDir)) {
    @mkdir($logDir, 0775, true);
  }
  $logEntry = sprintf(
    "[%s] %s\n%s\n---\n",
    date('c'),
    $subject,
    $bodyText
  );
  @file_put_contents($logDir . '/contact.log', $logEntry, FILE_APPEND);
  // Vrai envoi seulement si config.local.php le demande ; les essais automatiques (@exemple.fr) ne partent jamais
  if (empty($config['MAIL_IN_DEV']) || str_ends_with(strtolower($email), '@exemple.fr')) {
    send_json(['ok' => true, 'dev' => true]);
    exit;
  }
}

try {
  $hasSmtp = !empty($config['SMTP_HOST']) && !empty($config['SMTP_USER']) && !empty($config['SMTP_PASS']);
  if ($hasSmtp) {
    smtp_send($config, $config['CONTACT_TO'], $subject, $bodyText, $email);
  } else {
    $headers = [
      'From: ' . $config['CONTACT_FROM'],
      'Reply-To: ' . $email,
      'Content-Type: text/plain; charset=utf-8'
    ];
    $sent = mail($config['CONTACT_TO'], $subject, $bodyText, implode("\r\n", $headers));
    if (!$sent) {
      throw new RuntimeException('mail_failed');
    }
  }
} catch (Throwable $e) {
  $env = $config['APP_ENV'] ?? 'prod';
  $payload = ['error' => 'mail_failed'];
  if ($env !== 'prod') {
    $payload['detail'] = $e->getMessage();
  }
  send_json($payload, 500);
  exit;
}

send_json(['ok' => true]);

