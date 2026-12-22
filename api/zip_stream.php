<?php

// Archive ZIP envoyee au fur et a mesure (pas de fichier temporaire, pas besoin de l'extension zip).
// Fichiers "stockes" sans compression (les photos JPEG ne se compressent pas) ; ZIP64 au-dela de 4 Go.

final class ZipStream
{
  private int $offset = 0;
  private array $entries = [];
  private bool $zip64;

  // $totalBytes : taille cumulee des fichiers, pour choisir le format ZIP64 si besoin
  public function __construct(int $totalBytes, int $fileCount)
  {
    $this->zip64 = $totalBytes + $fileCount * 200 >= 0xFFFFFFFF || $fileCount >= 0xFFFF;
  }

  public static function sendHeaders(string $filename): void
  {
    header('Content-Type: application/zip');
    $safe = str_replace(['"', "\r", "\n"], '', $filename);
    header('Content-Disposition: attachment; filename="' . $safe . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
    header('X-Accel-Buffering: no');
    header('Content-Transfer-Encoding: binary');
  }

  private function write(string $bytes): void
  {
    echo $bytes;
    $this->offset += strlen($bytes);
  }

  private static function dosTime(int $timestamp): array
  {
    $date = getdate($timestamp);
    $year = max(1980, $date['year']);
    return [
      ($date['hours'] << 11) | ($date['minutes'] << 5) | intdiv($date['seconds'], 2),
      (($year - 1980) << 9) | ($date['mon'] << 5) | $date['mday']
    ];
  }

  public function addFile(string $path, string $name): void
  {
    $size = filesize($path);
    $crc = (int) hexdec(hash_file('crc32b', $path));
    [$time, $date] = self::dosTime((int) filemtime($path));
    $localOffset = $this->offset;
    $version = $this->zip64 ? 45 : 20;
    $flags = 0x0800; // noms en UTF-8

    $extra = $this->zip64 ? pack('vvPP', 0x0001, 16, $size, $size) : '';
    $this->write(
      pack('VvvvvvVVVvv', 0x04034b50, $version, $flags, 0, $time, $date, $crc, $this->zip64 ? 0xFFFFFFFF : $size, $this->zip64 ? 0xFFFFFFFF : $size, strlen($name), strlen($extra))
      . $name . $extra
    );

    $handle = fopen($path, 'rb');
    while (!feof($handle)) {
      $chunk = fread($handle, 1024 * 1024);
      if ($chunk === false || $chunk === '') {
        break;
      }
      $this->write($chunk);
      flush();
    }
    fclose($handle);

    $this->entries[] = compact('name', 'size', 'crc', 'time', 'date', 'localOffset');
  }

  public function finish(): void
  {
    $centralStart = $this->offset;
    $version = $this->zip64 ? 45 : 20;
    foreach ($this->entries as $entry) {
      $extra = $this->zip64 ? pack('vvPPP', 0x0001, 24, $entry['size'], $entry['size'], $entry['localOffset']) : '';
      $this->write(
        pack(
          'VvvvvvvVVVvvvvvVV',
          0x02014b50,
          $version,
          $version,
          0x0800,
          0,
          $entry['time'],
          $entry['date'],
          $entry['crc'],
          $this->zip64 ? 0xFFFFFFFF : $entry['size'],
          $this->zip64 ? 0xFFFFFFFF : $entry['size'],
          strlen($entry['name']),
          strlen($extra),
          0,
          0,
          0,
          0,
          $this->zip64 ? 0xFFFFFFFF : $entry['localOffset']
        ) . $entry['name'] . $extra
      );
    }
    $centralSize = $this->offset - $centralStart;
    $count = count($this->entries);

    if ($this->zip64) {
      $zip64EndOffset = $this->offset;
      $this->write(pack('VPvvVVPPPP', 0x06064b50, 44, 45, 45, 0, 0, $count, $count, $centralSize, $centralStart));
      $this->write(pack('VVPV', 0x07064b50, 0, $zip64EndOffset, 1));
      $this->write(pack('VvvvvVVv', 0x06054b50, 0, 0, 0xFFFF, 0xFFFF, 0xFFFFFFFF, 0xFFFFFFFF, 0));
    } else {
      $this->write(pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, $centralSize, $centralStart, 0));
    }
    flush();
  }

  // Taille exacte de l'archive (en-tete Content-Length : barre de progression du navigateur)
  public static function predictSize(array $files, bool $zip64): int
  {
    $total = 22 + ($zip64 ? 56 + 20 : 0);
    foreach ($files as [$path, $name]) {
      $nameLength = strlen($name);
      $total += 30 + $nameLength + ($zip64 ? 20 : 0) + filesize($path);
      $total += 46 + $nameLength + ($zip64 ? 28 : 0);
    }
    return $total;
  }

  public function isZip64(): bool
  {
    return $this->zip64;
  }
}
