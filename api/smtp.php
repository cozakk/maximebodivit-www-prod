<?php

function smtp_send(array $config, string $to, string $subject, string $body, string $replyTo): bool
{
  $host = (string) ($config['SMTP_HOST'] ?? '');
  $port = (int) ($config['SMTP_PORT'] ?? 0);
  $secure = (string) ($config['SMTP_SECURE'] ?? '');
  $user = (string) ($config['SMTP_USER'] ?? '');
  $pass = (string) ($config['SMTP_PASS'] ?? '');
  $from = (string) ($config['CONTACT_FROM'] ?? $user);

  if ($host === '' || $port === 0 || $user === '' || $pass === '') {
    throw new RuntimeException('SMTP configuration incomplete.');
  }

  $socketHost = $secure === 'ssl' ? 'ssl://' . $host : $host;
  $fp = fsockopen($socketHost, $port, $errno, $errstr, 10);
  if (!$fp) {
    throw new RuntimeException('SMTP connect failed: ' . $errstr);
  }

  $read = static function () use ($fp): string {
    $data = '';
    while (!feof($fp)) {
      $line = fgets($fp, 515);
      if ($line === false) {
        break;
      }
      $data .= $line;
      if (strlen($line) < 4 || $line[3] !== '-') {
        break;
      }
    }
    return trim($data);
  };

  $expect = static function (array $codes) use ($read): void {
    $resp = $read();
    $code = (int) substr($resp, 0, 3);
    if (!in_array($code, $codes, true)) {
      throw new RuntimeException('SMTP error: ' . $resp);
    }
  };

  $cmd = static function (string $line) use ($fp): void {
    fwrite($fp, $line . "\r\n");
  };

  $expect([220]);
  $cmd('EHLO ' . ($_SERVER['SERVER_NAME'] ?? 'localhost'));
  $expect([250]);

  if ($secure === 'tls') {
    $cmd('STARTTLS');
    $expect([220]);
    if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
      throw new RuntimeException('STARTTLS failed.');
    }
    $cmd('EHLO ' . ($_SERVER['SERVER_NAME'] ?? 'localhost'));
    $expect([250]);
  }

  $cmd('AUTH LOGIN');
  $expect([334]);
  $cmd(base64_encode($user));
  $expect([334]);
  $cmd(base64_encode($pass));
  $expect([235]);

  $cmd('MAIL FROM:<' . $from . '>');
  $expect([250]);
  $cmd('RCPT TO:<' . $to . '>');
  $expect([250, 251]);
  $cmd('DATA');
  $expect([354]);

  $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
  $headers = [
    'From: ' . $from,
    'Reply-To: ' . $replyTo,
    'To: ' . $to,
    'Subject: ' . $encodedSubject,
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=utf-8',
    'Content-Transfer-Encoding: 8bit'
  ];

  $message = implode("\r\n", $headers) . "\r\n\r\n" . $body;
  $lines = preg_split('/\r\n|\n|\r/', $message);
  foreach ($lines as $line) {
    $safe = $line;
    if (str_starts_with($safe, '.')) {
      $safe = '.' . $safe;
    }
    fwrite($fp, $safe . "\r\n");
  }
  fwrite($fp, "\r\n.\r\n");
  $expect([250]);
  $cmd('QUIT');
  fclose($fp);

  return true;
}
