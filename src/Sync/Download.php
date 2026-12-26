<?php
declare(strict_types=1);

namespace MusicLibrary\Sync;

/** The agent as a file to download: the folder agent/ with the address of this website and its token inside. */
final class Download
{
    public const NAME = 'apple-music-library-panel-agent.zip';

    private const FOLDER = 'Apple Music Library Panel Agent';

    /** The version of the agent, which only changes when the agent does. */
    public static function version(): string
    {
        $settings = (string) file_get_contents(dirname(__DIR__, 2) . '/agent/settings.py');
        return preg_match('/^VERSION = "([\d.]+)"/m', $settings, $match) ? $match[1] : '';
    }

    /**
     * @param string $address of the website
     * @param array<string, string> $texts of the menu, by the name they have in it
     */
    public static function make(string $address, string $token, array $texts, int $now): string
    {
        $source = dirname(__DIR__, 2) . '/agent';
        $files = [];
        foreach (glob("$source/start/*.command") ?: [] as $file) {
            $files[self::FOLDER . '/' . basename($file)] = [(string) file_get_contents($file), 0755];
        }
        foreach ([...glob("$source/*.py") ?: [], "$source/requirements.txt"] as $file) {
            $files[self::FOLDER . '/program/' . basename($file)] = [(string) file_get_contents($file), 0644];
        }
        $config = json_encode(['address' => $address, 'token' => $token], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $files[self::FOLDER . '/program/config.json'] = ["$config\n", 0600];
        $lines = '';
        foreach ($texts as $name => $text) {
            $lines .= "T_$name='" . str_replace("'", "'\\''", $text) . "'\n";
        }
        $files[self::FOLDER . '/program/texts.sh'] = [$lines, 0644];
        return self::zip($files, $now);
    }

    /**
     * A ZIP file. The extension zip is not in every hosting, and the menu has to keep its permission to run.
     *
     * @param array<string, array{string, int}> $files content and permissions by name
     */
    private static function zip(array $files, int $now): string
    {
        $t = getdate($now);
        $time = $t['hours'] << 11 | $t['minutes'] << 5 | $t['seconds'] >> 1;
        $date = $t['year'] - 1980 << 9 | $t['mon'] << 5 | $t['mday'];
        $body = $index = '';
        foreach ($files as $name => [$content, $mode]) {
            $packed = (string) gzdeflate($content, 9);
            // Version, names in UTF-8, deflate, time, date, checksum, sizes and length of the name.
            $about = pack('vvvvvVVVvv', 20, 0x0800, 8, $time, $date, crc32($content), strlen($packed), strlen($content), strlen($name), 0);
            // Made in Unix, whose permissions go in the upper half of the attributes.
            $index .= "PK\x01\x02" . pack('v', 3 << 8 | 20) . $about
                . pack('vvvVV', 0, 0, 0, (0100000 | $mode) << 16, strlen($body)) . $name;
            $body .= "PK\x03\x04" . $about . $name . $packed;
        }
        return $body . $index . "PK\x05\x06"
            . pack('vvvvVVv', 0, 0, count($files), count($files), strlen($index), strlen($body), 0);
    }
}
