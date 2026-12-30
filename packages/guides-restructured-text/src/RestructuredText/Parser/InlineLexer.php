<?php

declare(strict_types=1);

/**
 * This file is part of phpDocumentor.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 *
 * @link https://phpdoc.org
 */

namespace phpDocumentor\Guides\RestructuredText\Parser;

use Doctrine\Common\Lexer\AbstractLexer;
use Doctrine\Deprecations\Deprecation;
use phpDocumentor\Guides\ReferenceResolvers\ExternalReferenceResolver;

use function ctype_alnum;
use function ctype_space;
use function parse_url;
use function preg_match;
use function str_ends_with;
use function str_replace;
use function strlen;
use function substr;

use const PHP_URL_SCHEME;

/** @extends AbstractLexer<int, string> */
final class InlineLexer extends AbstractLexer
{
    public function __construct(
        private readonly bool $disableLegacyTilde = false,
        private readonly bool $disableLegacySplitByCharacter = false,
        private readonly bool $smartPunctuation = true,
    ) {
    }

    public const WORD = 1;
    public const UNDERSCORE = 2;
    public const ANONYMOUS_END = 3;
    public const LITERAL = 5;
    public const BACKTICK = 6;
    public const NAMED_REFERENCE = 11;
    public const ANONYMOUSE_REFERENCE = 12;
    public const COLON = 13;
    public const OCTOTHORPE = 14;
    public const WHITESPACE = 15;
    public const ANNOTATION_START = 16;
    public const ANNOTATION_END = 17;
    public const DOUBLE_BACKTICK = 18;
    public const HYPERLINK = 19;
    public const EMAIL = 20;
    public const EMPHASIS_DELIMITER = 21;
    public const STRONG_DELIMITER = 22;
    public const NBSP = 23;
    public const VARIABLE_DELIMITER = 24;
    public const BACKSLASH = 25;
    public const PUNCTUATION = 26;

    /** @return string[] */
    protected function getCatchablePatterns(): array
    {
        return [
            '\\\\', // Escaping hell... needs escaped slash in regex, but also in php.
            '[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\\.[a-zA-Z]{2,}',
            '(?<=^|\s)[a-z0-9-]+_{2}', //Inline href.
            '(?<=^|\s)[a-z0-9-]+_{1}(?=[\s\.+]|$)', //Inline href.
            '``(?s:.+?)``(?!`)',
            '_{2}',
            '_',
            '`',
            ':',
            '\\|',
            '\\*\\*',
            '\\*',
            '\b(?<!:)[a-z0-9\\.\-+]{2,}:\\/\\/[-a-zA-Z0-9@:%_\\+.~#?&\\/=]*[-a-zA-Z0-9@%_\\+~#&\\/=]', // standalone hyperlinks
            ...($this->smartPunctuation ? ['(?<!-)-{2,3}(?!-)', '(?<!\.)\.{3}(?!\.)'] : []),
            // getType() only detects these as single characters
            '\\s',
            '#',
            '\\[',
            '\\]',
            '~',
        ];
    }

    /** @return string[] */
    protected function getNonCatchablePatterns(): array
    {
        // An empty list makes the lexer regex end with an empty branch, which splits the input at every character
        if ($this->disableLegacySplitByCharacter) {
            return ['(?!)'];
        }

        Deprecation::trigger(
            'phpdocumentor/guide-restructured-text',
            'https://github.com/phpDocumentor/guides/issues/1435',
            'The behavior of splitting by character is deprecated because of the performance impact and will be removed in a future version.',
        );

        return [];
    }

    protected function getType(string &$value): int
    {
        $type = match ($value) {
            '`' => self::BACKTICK,
            '``' => self::DOUBLE_BACKTICK,
            '**' => self::STRONG_DELIMITER,
            '*' => self::EMPHASIS_DELIMITER,
            '|' => self::VARIABLE_DELIMITER,
            '_' => self::UNDERSCORE,
            '__' => self::ANONYMOUS_END,
            ':' => self::COLON,
            '#' => self::OCTOTHORPE,
            '[' => self::ANNOTATION_START,
            ']' => self::ANNOTATION_END,
            '~' => $this->disableLegacyTilde ? null : self::NBSP,
            '--', '---', '...' => $this->smartPunctuation ? self::PUNCTUATION : null,
            '\\' => self::BACKSLASH,
            default => null,
        };

        if ($type !== null) {
            return $type;
        }

        // $value is already a tokenized part. Therefore, we have to match against the complete String here.
        if (str_ends_with($value, '__') && ctype_alnum(str_replace('-', '', substr($value, 0, -2)))) {
            return self::ANONYMOUSE_REFERENCE;
        }

        if (str_ends_with($value, '_') && ctype_alnum(str_replace('-', '', substr($value, 0, -1)))) {
            return self::NAMED_REFERENCE;
        }

        if (strlen($value) === 1 && ctype_space($value)) {
            return self::WHITESPACE;
        }

        if (preg_match('/^``.+``(?!`)$/is', $value)) {
            return self::LITERAL;
        }

        if (preg_match('/' . ExternalReferenceResolver::SUPPORTED_SCHEMAS . ':[-a-zA-Z0-9()@:%_\\+.~#?&\\/=]*[-a-zA-Z0-9()@%_\\+~#&\\/=]/', $value) && parse_url($value, PHP_URL_SCHEME) !== null) {
            return self::HYPERLINK;
        }

        if (preg_match('/^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\\.[a-zA-Z]{2,}$/i', $value)) {
            return self::EMAIL;
        }

        return self::WORD;
    }

    public function proseTokenValue(): string
    {
        $value = $this->token->value ?? '';

        if ($this->token?->type !== self::PUNCTUATION) {
            return $value;
        }

        return match ($value) {
            '--' => '–',
            '---' => '—',
            '...' => '…',
            default => $value,
        };
    }

    /**
     * Moves to the next token in the input string.
     *
     * @phpstan-impure
     * @phpstan-assert-if-true !null $this->lookahead
     */
    public function moveNext(): bool
    {
        return parent::moveNext();
    }
}
