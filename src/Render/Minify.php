<?php
declare(strict_types=1);

namespace MusicLibrary\Render;

/**
 * Takes out of the styles, the scripts and the pages what only people who read the source need: comments, and the
 * spaces that change nothing. It renames nothing and rewrites nothing, so what is sent does the same as its source.
 */
final class Minify
{
    /** Elements that start and end a line: the spaces beside their tags are never seen. */
    private const BLOCKS = 'html|head|body|title|meta|link|header|footer|main|nav|section|article|aside|div|p|h[1-6]|ul|ol|li'
        . '|dl|dt|dd|table|thead|tbody|tr|th|td|form|fieldset|legend|blockquote|figure|figcaption|details|option|pre|caption|search|summary';

    /** Elements whose spaces count, or that are not text. */
    private const WHOLE = ['pre', 'textarea', 'script', 'style'];

    /** After one of these words, a bar starts a regular expression and does not divide. */
    private const WORDS = ['return', 'typeof', 'case', 'in', 'of', 'void', 'delete', 'throw', 'new', 'else', 'do', 'await', 'yield'];

    public static function css(string $css): string
    {
        $parts = preg_split('~("(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'|/\*.*?\*/)~s', $css, -1, PREG_SPLIT_DELIM_CAPTURE);
        $text = '';
        $strings = [];
        foreach ($parts as $i => $part) {
            if ($i % 2 === 0) {
                $text .= $part;
            } elseif ($part[0] !== '/') {
                // The strings wait outside while the spaces go.
                $text .= "\x01" . count($strings) . "\x02";
                $strings[] = $part;
            }
        }
        $text = preg_replace(
            ['/\s+/', '/ ?([{};,>~]) ?/', '/: /', '/ !important/', '/;+\}/'],
            [' ', '$1', ':', '!important', '}'],
            $text
        );
        return preg_replace_callback('/\x01(\d+)\x02/', static fn (array $m): string => $strings[(int) $m[1]], trim($text));
    }

    /** Lines stay where the end of a line can end a sentence, because the sources do not always write its semicolon. */
    public static function js(string $js): string
    {
        $out = '';
        $length = strlen($js);
        // Braces open inside each template that has a ${...} open.
        $templates = [];
        for ($i = 0; $i < $length;) {
            $c = $js[$i];
            if (ctype_space($c)) {
                $space = strspn($js, " \t\r\n", $i);
                $out .= str_contains(substr($js, $i, $space), "\n") ? "\n" : ' ';
                $i += $space;
            } elseif ($c === '/' && ($js[$i + 1] ?? '') === '/') {
                $i += strcspn($js, "\n", $i);
            } elseif ($c === '/' && ($js[$i + 1] ?? '') === '*') {
                $end = strpos($js, '*/', $i + 2);
                $end = $end === false ? $length : $end + 2;
                $out .= str_contains(substr($js, $i, $end - $i), "\n") ? "\n" : ' ';
                $i = $end;
            } elseif ($c === '"' || $c === "'") {
                preg_match("/\\G$c(?:[^$c\\\\]|\\\\.)*$c/s", $js, $match, 0, $i);
                $out .= self::keep($match[0]);
                $i += strlen($match[0]);
            } elseif ($c === '`' || ($c === '}' && end($templates) === 0)) {
                if ($c === '}') {
                    array_pop($templates);
                }
                preg_match('/\G[`}](?:[^`\\\\$]|\\\\.|\$(?!\{))*(`|\$\{)/s', $js, $match, 0, $i);
                if ($match[1] === '${') {
                    $templates[] = 0;
                }
                $out .= self::keep($match[0]);
                $i += strlen($match[0]);
            } elseif ($c === '/' && self::startsExpression($out)) {
                preg_match('~\G/(?:[^/\\\\\[\n]|\\\\.|\[(?:[^\]\\\\\n]|\\\\.)*\])+/[a-z]*~', $js, $match, 0, $i);
                $out .= self::keep($match[0]);
                $i += strlen($match[0]);
            } else {
                if ($templates && ($c === '{' || $c === '}')) {
                    $templates[array_key_last($templates)] += $c === '{' ? 1 : -1;
                }
                $out .= $c;
                $i++;
            }
        }
        $out = preg_replace([
            '/ ?\n[ \n]*/', '/  +/',
            // Where a sentence cannot end.
            '/(?<=[{(\[,;:?=&|<>*%])\n/', '/\n(?=[})\],.:?=&|<>*%])/',
            '/ ?([{}()\[\],;:?=&|<>*%!]) ?/',
        ], ["\n", ' ', '', '', '$1'], $out);
        // What keep() hid comes back.
        return trim(preg_replace_callback('/\x01([0-9a-f]*)\x02/', static fn (array $m): string => (string) hex2bin($m[1]), $out));
    }

    public static function html(string $html): string
    {
        // Tags and comments stay as they are, and so does what is inside the elements whose spaces count.
        $whole = implode('|', array_map(static fn (string $name): string => "<$name\b.*?</$name>", self::WHOLE));
        $parts = preg_split("~($whole|<!--.*?-->|<(?:\"[^\"]*\"|'[^']*'|[^>\"'])*>)~is", $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        $out = '';
        $isEdge = true;
        for ($i = 0, $count = count($parts); $i < $count; $i += 2) {
            $text = preg_replace('/[ \t\r\n]+/', ' ', $parts[$i]);
            $tag = $parts[$i + 1] ?? '';
            $isBlock = $tag === '' || preg_match('~^<(!doctype|/?(' . self::BLOCKS . ')\b)~i', $tag) === 1;
            $text = $isEdge ? ltrim($text, ' ') : $text;
            $out .= ($isBlock ? rtrim($text, ' ') : $text) . $tag;
            $isEdge = $isBlock || ($isEdge && $text === '' && str_starts_with($tag, '<!--'));
        }
        return $out;
    }

    private static function keep(string $text): string
    {
        return "\x01" . bin2hex($text) . "\x02";
    }

    /** Whether a bar after this code starts a regular expression. */
    private static function startsExpression(string $before): bool
    {
        $before = rtrim($before);
        return $before === '' || str_contains('(,=:[!&|?{};+-*%~^<>', $before[-1])
            || (preg_match('/(?<![\w$.])([a-z]+)$/', $before, $match) === 1 && in_array($match[1], self::WORDS, true));
    }
}
