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

use Exception;
use phpDocumentor\Guides\Nodes\Inline\InlineNodeInterface;
use phpDocumentor\Guides\Nodes\Inline\PlainTextInlineNode;
use phpDocumentor\Guides\Nodes\Inline\SmartPunctuationInlineNode;
use phpDocumentor\Guides\Nodes\InlineCompoundNode;
use phpDocumentor\Guides\RestructuredText\Parser\Productions\InlineRules\CachableInlineRule;
use phpDocumentor\Guides\RestructuredText\Parser\Productions\InlineRules\InlineRule;

use function array_filter;
use function usort;

/** @internal */
class InlineParser
{
    /** @var InlineRule[] */
    private array $rules;

    /** @var array<InlineLexer::*, CachableInlineRule> */
    private array $cache = [];

    /** @param iterable<InlineRule> $inlineRules */
    public function __construct(
        iterable $inlineRules,
        private readonly bool $disableLegacyTilde = false,
        private readonly bool $disableLegacySplitByCharacter = false,
        private readonly bool $smartPunctuation = false,
    ) {
        $this->rules = array_filter([...$inlineRules], static fn ($rule) => $rule instanceof CachableInlineRule === false);
        usort($this->rules, static fn (InlineRule $a, InlineRule $b): int => $a->getPriority() > $b->getPriority() ? -1 : 1);
        foreach ($inlineRules as $rule) {
            if (!($rule instanceof CachableInlineRule)) {
                continue;
            }

            $this->cache[$rule->getToken()] = $rule;
        }
    }

    public function parse(string $content, BlockContext $blockContext): InlineCompoundNode
    {
        $lexer = new InlineLexer(
            $this->disableLegacyTilde,
            $this->disableLegacySplitByCharacter,
            $this->smartPunctuation,
        );
        $lexer->setInput($content);
        $lexer->moveNext();
        $lexer->moveNext();
        $nodes = [];
        $previous = null;
        while ($lexer->token !== null) {
            $cachedRule = $this->cache[$lexer->token->type ?? -1] ?? null;
            foreach ($this->rules as $inlineRule) {
                $node = null;
                if ($lexer->token?->type === InlineLexer::PUNCTUATION) {
                    $node = self::punctuationNode($lexer->token->value);
                    $lexer->moveNext();
                } elseif ($cachedRule !== null) {
                    $node = $cachedRule->apply($blockContext, $lexer);
                } elseif ($inlineRule->applies($lexer)) {
                    $node = $inlineRule->apply($blockContext, $lexer);
                }

                if ($node === null) {
                    continue;
                }

                if ($previous instanceof PlainTextInlineNode && $node instanceof PlainTextInlineNode) {
                    $previous->append($node);
                } else {
                    $nodes[] = $node;
                    $previous = $node;
                }

                continue 2;
            }

            throw new Exception('No inline token rule applied.');
        }

        return new InlineCompoundNode($nodes);
    }

    /** @return list<InlineNodeInterface>|null */
    public static function parseDelimitedText(
        InlineLexer $lexer,
        int $delimiter,
        bool $escapeAll,
    ): array|null {
        $nodes = [];
        $text = '';
        $lexer->moveNext();
        while ($lexer->token !== null) {
            $token = $lexer->token;
            if ($token->type === $delimiter) {
                if ($nodes === [] && $text === '') {
                    return null;
                }

                if ($text !== '') {
                    $nodes[] = new PlainTextInlineNode($text);
                }

                $lexer->moveNext();

                return $nodes;
            }

            if (
                $token->type === InlineLexer::BACKSLASH
                && ($escapeAll || $lexer->lookahead?->type === InlineLexer::PUNCTUATION)
            ) {
                $lexer->moveNext();
                $text .= $lexer->token?->value;
            } elseif ($token->type === InlineLexer::PUNCTUATION) {
                if ($text !== '') {
                    $nodes[] = new PlainTextInlineNode($text);
                    $text = '';
                }

                $nodes[] = self::punctuationNode($token->value);
            } else {
                $text .= $token->value;
            }

            $lexer->moveNext();
        }

        return null;
    }

    private static function punctuationNode(string $value): SmartPunctuationInlineNode
    {
        return new SmartPunctuationInlineNode(match ($value) {
            '--' => '–',
            '---' => '—',
            '...' => '…',
            default => $value,
        });
    }
}
