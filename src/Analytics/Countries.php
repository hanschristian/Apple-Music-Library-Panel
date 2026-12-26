<?php
declare(strict_types=1);

namespace MusicLibrary\Analytics;

use UnexpectedValueException;

/**
 * Country of an IP address, from a file in the MaxMind DB format (https://maxmind.github.io/MaxMind-DB/).
 * The file is DB-IP Lite, which is free with a link to its website. No address is sent anywhere.
 */
final class Countries
{
    private const ADDRESS = 'https://download.db-ip.com/free/dbip-country-lite-%s.mmdb.gz';
    private const MARK = "\xAB\xCD\xEFMaxMind.com";

    // Types of the values.
    private const POINTER = 1;
    private const TEXT = 2;
    private const DOUBLE = 3;
    private const MAP = 7;
    private const LIST = 11;
    private const BOOLEAN = 14;
    private const FLOAT = 15;

    private readonly string $data;
    private readonly int $nodes;
    private readonly int $bits;
    private readonly int $version;
    /** Where the values start. */
    private readonly int $values;

    public function __construct(string $file)
    {
        $this->data = (string) file_get_contents($file);
        $mark = strrpos($this->data, self::MARK);
        if ($mark === false) {
            throw new UnexpectedValueException('The file of countries is not in the MaxMind DB format.');
        }
        $start = $mark + strlen(self::MARK);
        $about = $this->value($start, $start)[0];
        $this->nodes = $about['node_count'];
        $this->bits = $about['record_size'];
        $this->version = $about['ip_version'];
        // 16 empty bytes separate the tree from the values.
        $this->values = intdiv($this->nodes * $this->bits, 4) + 16;
    }

    /** Two letters, or null when it is not known. */
    public function find(string $address): ?string
    {
        $bytes = @inet_pton($address);
        if ($bytes === false || (strlen($bytes) === 16 && $this->version === 4)) {
            return null;
        }
        if (strlen($bytes) === 4 && $this->version === 6) {
            $bytes = str_repeat("\0", 12) . $bytes;
        }
        $node = 0;
        for ($i = 0, $most = strlen($bytes) * 8; $i < $most && $node < $this->nodes; $i++) {
            $node = $this->child($node, ord($bytes[$i >> 3]) >> (7 - ($i & 7)) & 1);
        }
        if ($node <= $this->nodes) {
            return null;
        }
        $found = $this->value($this->values + $node - $this->nodes - 16, $this->values)[0];
        return $found['country']['iso_code'] ?? null;
    }

    /** Each node has two records: where to go on with a 0, and with a 1. */
    private function child(int $node, int $side): int
    {
        $size = intdiv($this->bits, 4);
        $at = $node * $size;
        if ($this->bits === 28) {
            $middle = ord($this->data[$at + 3]);
            return $side === 0
                ? ($middle >> 4) << 24 | $this->number($at, 3)
                : ($middle & 15) << 24 | $this->number($at + 4, 3);
        }
        return $this->number($at + $side * intdiv($size, 2), intdiv($size, 2));
    }

    private function number(int $at, int $length): int
    {
        $number = 0;
        for ($i = 0; $i < $length; $i++) {
            $number = $number << 8 | ord($this->data[$at + $i]);
        }
        return $number;
    }

    /**
     * @param int $base where the pointers count from
     * @return array{mixed, int} the value and where the next one starts
     */
    private function value(int $at, int $base): array
    {
        $control = ord($this->data[$at++]);
        $type = $control >> 5;
        if ($type === self::POINTER) {
            $length = ($control >> 3 & 3) + 1;
            $to = $this->number($at, $length);
            $to += match ($length) {
                1 => ($control & 7) << 8,
                2 => (($control & 7) << 16) + 2048,
                3 => (($control & 7) << 24) + 526336,
                4 => 0,
            };
            return [$this->value($base + $to, $base)[0], $at + $length];
        }
        if ($type === 0) {
            $type = 7 + ord($this->data[$at++]);
        }
        $size = $control & 31;
        if ($size > 28) {
            $more = $size - 28;
            $size = [1 => 29, 2 => 285, 3 => 65821][$more] + $this->number($at, $more);
            $at += $more;
        }
        if ($type === self::MAP || $type === self::LIST) {
            $values = [];
            for ($i = 0; $i < $size; $i++) {
                $key = $i;
                if ($type === self::MAP) {
                    [$key, $at] = $this->value($at, $base);
                }
                [$values[$key], $at] = $this->value($at, $base);
            }
            return [$values, $at];
        }
        if ($type === self::BOOLEAN) {
            return [$size === 1, $at];
        }
        $value = match ($type) {
            self::TEXT => substr($this->data, $at, $size),
            self::DOUBLE => unpack('E', $this->data, $at)[1],
            self::FLOAT => unpack('G', $this->data, $at)[1],
            // Whole numbers. The ones of more than 8 bytes are not used here.
            default => $this->number($at, $size),
        };
        return [$value, $at + $size];
    }

    /** Brings the file of this month, or of the previous one when it is not out yet. */
    public static function download(string $file, int $now): bool
    {
        $month = strtotime(gmdate('Y-m-01', $now) . ' UTC');
        foreach ([$month, $month - 86400] as $time) {
            $request = curl_init(sprintf(self::ADDRESS, gmdate('Y-m', $time)));
            curl_setopt_array($request, [
                CURLOPT_RETURNTRANSFER => true, CURLOPT_FAILONERROR => true, CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_TIMEOUT => 120, CURLOPT_USERAGENT => 'AppleMusicLibraryPanel',
            ]);
            $answer = curl_exec($request);
            $data = is_string($answer) ? @gzdecode($answer) : false;
            if ($data !== false && str_contains($data, self::MARK)) {
                return file_put_contents("$file.new", $data) === strlen($data) && rename("$file.new", $file);
            }
        }
        return false;
    }
}
