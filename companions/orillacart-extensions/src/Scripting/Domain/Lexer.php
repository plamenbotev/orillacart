<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Domain;

/**
 * Splits a script into tokens. Newlines are tokens, as they end statements; the parser drops them where a line
 * cannot end (inside brackets, after an operator or a comma). A `#` starts a comment to the end of the line.
 */
final class Lexer
{
    /** Longest first, so `<=` is not read as `<` then `=`. */
    private const array PUNCTUATION = [
        '...', '==', '!=', '<=', '>=', '??', '..', '//', '**',
        '(', ')', '[', ']', '{', '}', ',', ':', ';', '.', '=', '<', '>', '+', '-', '*', '/', '%', '~', '?', '|',
    ];

    private int $offset = 0;
    private int $line = 1;
    private int $lineStart = 0;

    /** How deep a string's `#{…}` may hold strings with `#{…}` of their own. */
    private const int MOST_NESTED = 8;

    /** @param int $nested how many `#{…}` this source stands inside */
    public function __construct(private readonly string $source, private readonly int $nested = 0) {}

    /**
     * @return list<Token>
     */
    public static function tokens(string $source): array
    {
        // None of the marks that make text read in another order than it is written (U+202A–202E, U+2066–2069):
        // the code a reviewer reads must be the code that runs.
        if (preg_match('/[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', $source, $mark, PREG_OFFSET_CAPTURE) === 1) {
            throw self::misplaced($source, $mark[0][1], 'A mark that changes the direction text is shown in stands here: write it as an escape ("\\u202e") if it is meant');
        }
        // A line ends with a line feed (after a carriage return or not), and with nothing else: an editor shows a
        // new line at a lone carriage return or a line or paragraph separator, where the script has none, and what
        // follows a comment there would look like code that runs.
        if (preg_match('/\r(?!\n)|[\x{2028}\x{2029}\x{0085}]/u', $source, $mark, PREG_OFFSET_CAPTURE) === 1) {
            throw self::misplaced($source, $mark[0][1], 'A line break other than a line feed stands here (a lone carriage return, or a line or paragraph separator): end lines with a line feed, and write it as an escape ("\\r") in a text if it is meant');
        }

        return new self($source)->all();
    }

    /** A syntax error at a byte of the source. */
    private static function misplaced(string $source, int $offset, string $message): SyntaxError
    {
        $before = substr($source, 0, $offset);
        $lineStart = strrpos($before, "\n");

        return new SyntaxError($message, substr_count($before, "\n") + 1, $offset - ($lineStart === false ? -1 : $lineStart));
    }

    /**
     * @return list<Token>
     */
    private function all(): array
    {
        $tokens = [];
        $length = \strlen($this->source);
        while ($this->offset < $length) {
            $char = $this->source[$this->offset];
            if ($char === "\n") {
                $tokens[] = $this->token(TokenKind::Newline, "\n");
                ++$this->offset;
                ++$this->line;
                $this->lineStart = $this->offset;
                continue;
            }
            if ($char === ' ' || $char === "\t" || $char === "\r") {
                ++$this->offset;
                continue;
            }
            // What an editor or a pasted page leaves behind: a non-breaking space is a space, a byte order mark nothing.
            if ($char === "\xC2" && ($this->source[$this->offset + 1] ?? '') === "\xA0") {
                $this->offset += 2;
                continue;
            }
            if ($this->offset === 0 && str_starts_with($this->source, "\xEF\xBB\xBF")) {
                $this->offset = 3;
                $this->lineStart = 3;
                continue;
            }
            if ($char === '#') {
                while ($this->offset < $length && $this->source[$this->offset] !== "\n") {
                    ++$this->offset;
                }
                continue;
            }
            if (ctype_alpha($char) || $char === '_') {
                $tokens[] = $this->word();
                continue;
            }
            if (ctype_digit($char)) {
                $tokens[] = $this->number();
                continue;
            }
            if ($char === '"' || $char === "'") {
                array_push($tokens, ...$this->string($char));
                continue;
            }
            $tokens[] = $this->punctuation();
        }
        $tokens[] = $this->token(TokenKind::End, '');

        return $tokens;
    }

    private function word(): Token
    {
        // Counted, not matched: a pattern gives up on a very long word, and a word of no letters would never end.
        $word = substr($this->source, $this->offset, strspn($this->source, 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789_', $this->offset));
        $token = $this->token(TokenKind::Word, $word);
        $this->offset += \strlen($word);

        return $token;
    }

    /** `12`, `1.5`, `1_000_000` (underscores between digits, for reading), `1e20`, `2.5E-3`. */
    private function number(): Token
    {
        $end = $this->digits($this->offset);
        if (($this->source[$end] ?? '') === '.' && ctype_digit($this->source[$end + 1] ?? '')) {
            $end = $this->digits($end + 1);
        }
        if (\in_array($this->source[$end] ?? '', ['e', 'E'], true)) {
            $exponent = $end + 1 + (\in_array($this->source[$end + 1] ?? '', ['+', '-'], true) ? 1 : 0);
            if (ctype_digit($this->source[$exponent] ?? '')) {
                $end = $exponent + strspn($this->source, '0123456789', $exponent);
            }
        }
        $number = substr($this->source, $this->offset, $end - $this->offset);
        $token = $this->token(TokenKind::Number, str_replace('_', '', $number));
        $this->offset += \strlen($number);

        return $token;
    }

    /** Where the digits that start at $from end: `1_000_000`, an underscore only between two digits. */
    private function digits(int $from): int
    {
        $end = $from + strspn($this->source, '0123456789', $from);
        while (($this->source[$end] ?? '') === '_' && ctype_digit($this->source[$end + 1] ?? '')) {
            $end += 1 + strspn($this->source, '0123456789', $end + 1);
        }

        return $end;
    }

    /**
     * A string's tokens. Single quotes take the text as it is. Double quotes take escapes (\n, \t, \r, \", \\, \#,
     * \uXXXX) and `#{expression}`, as Twig writes it: `"Hi #{name}"` is `("Hi " ~ (name))`, so the parser sees a
     * join. Three double quotes start a string of many lines, which ends at three more; when the closing quotes
     * stand on their own line, their indentation is taken off every line, and the line break after the opening
     * quotes and before the closing ones are not part of it.
     *
     * @return list<Token>
     */
    private function string(string $quote): array
    {
        $line = $this->line;
        $column = $this->column();
        if ($quote === "'") {
            $end = strpos($this->source, "'", $this->offset + 1);
            $newline = strpos($this->source, "\n", $this->offset + 1);
            if ($end === false || ($newline !== false && $newline < $end)) {
                throw new SyntaxError($end === false ? 'The string is not closed' : 'The string is not closed before the end of the line', $line, $column);
            }
            $value = substr($this->source, $this->offset + 1, $end - $this->offset - 1);
            $this->offset = $end + 1;

            return [new Token(TokenKind::Text, $value, $line, $column)];
        }
        $triple = substr_compare($this->source, '"""', $this->offset, 3) === 0;
        $opening = $triple ? 3 : 1;
        $close = $this->closing($this->offset + $opening, $triple, $line, $column);
        $raw = substr($this->source, $this->offset + $opening, $close - $this->offset - $opening);
        $this->advanceOver($close + $opening);
        if ($triple) {
            $raw = self::dedented($raw, $line, $column);
        }

        return $this->parts($raw, $line, $column + $opening);
    }

    /** Where the string that starts at $from ends: the offset of its closing quote(s), past escapes and `#{…}`. */
    private function closing(int $from, bool $triple, int $line, int $column): int
    {
        $length = \strlen($this->source);
        for ($at = $from; $at < $length; ++$at) {
            $char = $this->source[$at];
            if ($char === '\\') {
                ++$at;
                continue;
            }
            if ($char === "\n" && !$triple) {
                throw new SyntaxError('The string is not closed before the end of the line: write a string of many lines between """ and """', $line, $column);
            }
            if ($char === '#' && ($this->source[$at + 1] ?? '') === '{') {
                $at = self::interpolationEnd($this->source, $at + 2, $line, $column);
                continue;
            }
            if ($char === '"' && (!$triple || substr_compare($this->source, '"""', $at, 3) === 0)) {
                return $at;
            }
        }

        throw new SyntaxError('The string is not closed', $line, $column);
    }

    /** The offset of the `}` that closes a `#{` whose expression starts at $from: braces and strings inside skipped. */
    private static function interpolationEnd(string $source, int $from, int $line, int $column): int
    {
        $depth = 1;
        $length = \strlen($source);
        for ($at = $from; $at < $length; ++$at) {
            $char = $source[$at];
            if ($char === "\n") {
                break;
            }
            if ($char === '"' || $char === "'") {
                for (++$at; $at < $length && $source[$at] !== $char && $source[$at] !== "\n"; ++$at) {
                    if ($source[$at] === '\\' && $char === '"') {
                        ++$at;
                    }
                }
                continue;
            }
            if ($char === '{') {
                ++$depth;
            } elseif ($char === '}' && --$depth === 0) {
                return $at;
            }
        }

        throw new SyntaxError('"#{" is not closed by "}" on its line', $line, $column);
    }

    /** Moves past a string to $offset, counting the lines it spans. */
    private function advanceOver(int $offset): void
    {
        for ($at = $this->offset; $at < $offset; ++$at) {
            if ($this->source[$at] === "\n") {
                ++$this->line;
                $this->lineStart = $at + 1;
            }
        }
        $this->offset = $offset;
    }

    /** A string of many lines as meant: indented as the closing quotes are, without the first and last line breaks. */
    private static function dedented(string $raw, int $line, int $column): string
    {
        if (str_starts_with($raw, "\r\n")) {
            $raw = substr($raw, 2);
        } elseif (str_starts_with($raw, "\n")) {
            $raw = substr($raw, 1);
        }
        $lines = explode("\n", str_replace("\r\n", "\n", $raw));
        $last = $lines[\count($lines) - 1];
        if (\count($lines) === 1 || trim($last, " \t") !== '') {
            return implode("\n", $lines);
        }
        array_pop($lines);
        foreach ($lines as $index => $text) {
            if (str_starts_with($text, $last)) {
                $lines[$index] = substr($text, \strlen($last));
            } elseif (trim($text, " \t") === '') {
                $lines[$index] = '';
            } else {
                throw new SyntaxError(\sprintf('Line %d of the string is indented less than its closing """', $index + 1), $line + $index + 1, 1);
            }
        }

        return implode("\n", $lines);
    }

    /**
     * The tokens of a double-quoted string's text: one string, or a join of its texts and `#{…}` expressions.
     *
     * @return list<Token>
     */
    private function parts(string $raw, int $line, int $column): array
    {
        /** @var list<string|list<Token>> $parts */
        $parts = [];
        $buffer = '';
        $length = \strlen($raw);
        $lineOf = $line;
        $columnBase = $column;
        $lineStartAt = 0;
        for ($at = 0; $at < $length; ++$at) {
            $char = $raw[$at];
            if ($char === "\n") {
                ++$lineOf;
                $lineStartAt = $at + 1;
                $columnBase = 1;
            }
            if ($char === '#' && ($raw[$at + 1] ?? '') === '{') {
                $end = self::interpolationEnd($raw, $at + 2, $lineOf, $columnBase + $at - $lineStartAt);
                $inner = substr($raw, $at + 2, $end - $at - 2);
                if (trim($inner) === '') {
                    throw new SyntaxError('"#{}" holds no expression', $lineOf, $columnBase + $at - $lineStartAt);
                }
                $parts[] = $buffer;
                if ($this->nested >= self::MOST_NESTED) {
                    throw new SyntaxError(\sprintf('"#{…}" stands inside more than %d others: give the inner texts names with let', self::MOST_NESTED), $lineOf, $columnBase + $at - $lineStartAt);
                }
                try {
                    $within = new self($inner, $this->nested + 1)->all();
                } catch (SyntaxError $e) {
                    // Where it is in the file, not in the expression.
                    throw new SyntaxError($e->problem, $lineOf + $e->sourceLine - 1, $e->sourceLine === 1 ? $columnBase + $at - $lineStartAt + 2 + $e->sourceColumn - 1 : $e->sourceColumn);
                }
                $parts[] = self::shifted($within, $lineOf, $columnBase + $at - $lineStartAt + 2);
                $buffer = '';
                $at = $end;
                continue;
            }
            if ($char !== '\\') {
                $buffer .= $char;
                continue;
            }
            $next = $raw[$at + 1] ?? '';
            if ($next === 'u' && preg_match('/u([0-9A-Fa-f]{4})(?:\\\\u([0-9A-Fa-f]{4}))?/A', $raw, $match, 0, $at + 1) === 1) {
                $code = (int) hexdec($match[1]);
                $low = isset($match[2]) ? (int) hexdec($match[2]) : null;
                // A character past U+FFFF is written as JSON writes it, a pair of surrogates: "😀".
                if ($code >= 0xD800 && $code <= 0xDBFF && $low !== null && $low >= 0xDC00 && $low <= 0xDFFF) {
                    $buffer .= (string) mb_chr(0x10000 + (($code - 0xD800) << 10) + ($low - 0xDC00), 'UTF-8');
                    $at += 11;
                    continue;
                }
                if ($code >= 0xD800 && $code <= 0xDFFF) {
                    throw new SyntaxError(\sprintf('"\\u%s" is half of a pair of surrogates: write the pair, as "\\ud83d\\ude00"', $match[1]), $lineOf, $columnBase + $at - $lineStartAt);
                }
                $buffer .= (string) mb_chr($code, 'UTF-8');
                $at += 5;
                continue;
            }
            $buffer .= match ($next) {
                'n' => "\n",
                't' => "\t",
                'r' => "\r",
                '"' => '"',
                '\\' => '\\',
                '#' => '#',
                default => throw new SyntaxError(\sprintf('Unknown escape "\\%s" in the string', $next), $lineOf, $columnBase + $at - $lineStartAt),
            };
            ++$at;
        }
        if ($parts === []) {
            return [new Token(TokenKind::Text, $buffer, $line, $column - 1)];
        }
        $parts[] = $buffer;
        // ("text" ~ (expression) ~ "text" …): a string, whatever the expressions are.
        $tokens = [new Token(TokenKind::Punctuation, '(', $line, $column - 1)];
        foreach ($parts as $index => $part) {
            if ($index > 0) {
                $tokens[] = new Token(TokenKind::Punctuation, '~', $line, $column - 1);
            }
            if (\is_string($part)) {
                $tokens[] = new Token(TokenKind::Text, $part, $line, $column - 1);
                continue;
            }
            $tokens[] = new Token(TokenKind::Punctuation, '(', $part === [] ? $line : $part[0]->line, $part === [] ? $column : $part[0]->column);
            array_push($tokens, ...$part);
            $tokens[] = new Token(TokenKind::Punctuation, ')', $line, $column - 1);
        }
        $tokens[] = new Token(TokenKind::Punctuation, ')', $line, $column - 1);

        return $tokens;
    }

    /**
     * An expression's tokens placed where it stands in the source; its end dropped.
     *
     * @param list<Token> $tokens
     *
     * @return list<Token>
     */
    private static function shifted(array $tokens, int $line, int $column): array
    {
        $placed = [];
        foreach ($tokens as $token) {
            if ($token->kind === TokenKind::End || $token->kind === TokenKind::Newline) {
                continue;
            }
            $placed[] = new Token($token->kind, $token->value, $line + $token->line - 1, $token->line === 1 ? $column + $token->column - 1 : $token->column);
        }

        return $placed;
    }

    /** What other languages write and this one does not, with what to write instead. */
    private const array FOREIGN = [
        '===' => 'Write "==": there is no "==="',
        '!==' => 'Write "!=": there is no "!=="',
        '&&' => 'Write "and", not "&&"',
        '||' => 'Write "or", not "||"',
        '++' => 'There is no "++": write x = x + 1',
        '--' => 'There is no "--": write x = x - 1',
        '+=' => 'There is no "+=": write x = x + …',
        '-=' => 'There is no "-=": write x = x - …',
        '*=' => 'There is no "*=": write x = x * …',
        '/=' => 'There is no "/=": write x = x / …',
        '~=' => 'There is no "~=": write x = x ~ …',
        '/*' => 'A comment starts with "#" and ends with its line: there is no "/* … */"',
    ];

    private function punctuation(): Token
    {
        foreach (self::FOREIGN as $written => $instead) {
            if (substr_compare($this->source, $written, $this->offset, \strlen($written)) === 0) {
                throw new SyntaxError($instead, $this->line, $this->column());
            }
        }
        foreach (self::PUNCTUATION as $punctuation) {
            if (substr_compare($this->source, $punctuation, $this->offset, \strlen($punctuation)) === 0) {
                $token = $this->token(TokenKind::Punctuation, $punctuation);
                $this->offset += \strlen($punctuation);

                return $token;
            }
        }

        if ($this->source[$this->offset] === '!') {
            throw new SyntaxError('Write "not x", not "!x"', $this->line, $this->column());
        }
        // The whole character, not its first byte: half of one is no text, and no message could carry it.
        if (preg_match('/./Aus', $this->source, $match, 0, $this->offset) !== 1) {
            throw new SyntaxError(\sprintf('The script is not UTF-8 here (the byte 0x%02X)', \ord($this->source[$this->offset])), $this->line, $this->column());
        }
        $character = $match[0];
        if (\in_array($character, ['“', '”', '„', '‘', '’', '«', '»'], true)) {
            throw new SyntaxError(\sprintf('A string is written in straight quotes, "…" or \'…\', not %s', $character), $this->line, $this->column());
        }
        if (preg_match('/^\pL$/uD', $character) === 1) {
            throw new SyntaxError(\sprintf('A name is written in the letters a to z, digits and "_", not "%s"', $character), $this->line, $this->column());
        }

        throw new SyntaxError(\sprintf('Unexpected character "%s"', $character), $this->line, $this->column());
    }

    private function token(TokenKind $kind, string $value): Token
    {
        return new Token($kind, $value, $this->line, $this->column());
    }

    private function column(): int
    {
        return $this->offset - $this->lineStart + 1;
    }
}
