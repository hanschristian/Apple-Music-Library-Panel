<?php
declare(strict_types=1);

namespace MusicLibrary\Panel;

/** Leaves in a text only the elements of the editor. Everything else becomes plain text or is dropped. */
final class HtmlCleaner
{
    private const NAMES = ['b' => 'strong', 'i' => 'em', 'div' => 'p', 'h1' => 'h2', 'h4' => 'h3', 'h5' => 'h3', 'h6' => 'h3'];

    private const BLOCKS = ['p', 'h2', 'h3', 'ul', 'ol', 'blockquote'];

    /** Blocks that have only text inside. */
    private const LINES = ['p', 'h2', 'h3'];

    private const ELEMENTS = ['p', 'h2', 'h3', 'blockquote', 'br', 'strong', 'em', 'a', 'ul', 'ol', 'li'];

    public static function clean(string $html): string
    {
        $html = (string) preg_replace('~<(script|style|template|svg|math)\b.*?(</\1\s*>|$)|<!--.*?(-->|$)~is', '', $html);
        $open = [];
        $clean = '';
        $close = static function (string $name) use (&$open, &$clean): void {
            while (in_array($name, $open, true)) {
                $last = array_pop($open);
                $clean .= "</$last>";
                if ($last === $name) {
                    break;
                }
            }
        };
        $parts = preg_split('~(</?[a-z][^<>]*>)~i', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        foreach ($parts as $i => $part) {
            if ($i % 2 === 0) {
                $text = html_entity_decode($part, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $clean .= htmlspecialchars(str_replace("\u{A0}", ' ', $text), ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
                continue;
            }
            preg_match('~^<(/?)([a-z][a-z0-9]*)~i', $part, $match);
            $name = self::NAMES[strtolower($match[2])] ?? strtolower($match[2]);
            if (!in_array($name, self::ELEMENTS, true)) {
                continue;
            }
            if ($match[1] === '/') {
                $close($name);
            } elseif ($name === 'br') {
                $clean .= '<br>';
            } elseif ($name !== 'li' || array_intersect($open, ['ul', 'ol'])) {
                // A line cannot have blocks inside, a link has no links and an item ends where the next one of its list starts.
                $lists = array_intersect($open, ['ul', 'ol', 'li']);
                $before = match (true) {
                    in_array($name, self::BLOCKS, true) => self::LINES,
                    $name === 'a', $name === 'li' && end($lists) === 'li' => [$name],
                    default => [],
                };
                foreach ($before as $ended) {
                    $close($ended);
                }
                $element = $name === 'a' ? self::link($part) : "<$name>";
                if ($element !== '') {
                    $clean .= $element;
                    $open[] = $name;
                }
            }
        }
        foreach (array_reverse($open) as $name) {
            $clean .= "</$name>";
        }
        $clean = (string) preg_replace('~<(p|h2|h3|strong|em|li|a|blockquote)\b[^>]*>(\s|<br>)*</\1>~', '', $clean);
        return trim($clean);
    }

    /** Puts in paragraphs the text that is outside every block, as when it is written without the editor. */
    public static function paragraphs(string $clean): string
    {
        $blocks = implode('|', self::BLOCKS);
        $parts = preg_split("~(<(?:$blocks)>(?:[^<]++|<(?!/?(?:$blocks)>)|(?1))*+</(?:$blocks)>)~", $clean, -1, PREG_SPLIT_DELIM_CAPTURE)
            ?: ['', $clean];
        foreach ($parts as $i => $part) {
            if ($i % 2 === 0) {
                $lines = array_filter(array_map(trim(...), preg_split('/\n\s*\n/', $part) ?: []), static fn (string $l): bool => $l !== '');
                $parts[$i] = implode('', array_map(static fn (string $l): string => '<p>' . str_replace("\n", '<br>', $l) . '</p>', $lines));
            }
        }
        return implode('', $parts);
    }

    private static function link(string $tag): string
    {
        $value = static fn (string $name): string => preg_match(
            '~\s' . $name . '\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))~i',
            $tag,
            $match
        ) ? trim(html_entity_decode(end($match), ENT_QUOTES | ENT_HTML5, 'UTF-8')) : '';
        $address = (string) preg_replace('/[\x00-\x20]+/', '', $value('href'));
        // A relative address, or one of these kinds.
        if ($address === '' || (preg_match('~^[^/?#]*:~', $address) && !preg_match('~^(https?|mailto):~i', $address))) {
            return '';
        }
        $quote = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $title = $value('title');
        return '<a href="' . $quote($address) . '"' . ($title === '' ? '' : ' title="' . $quote($title) . '"')
            . (preg_match('~^(https?:)?//~i', $address) ? ' rel="noopener"' : '') . '>';
    }
}
