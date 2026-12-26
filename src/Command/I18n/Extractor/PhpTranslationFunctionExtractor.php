<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright     Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link          https://cakephp.org CakePHP(tm) Project
 * @since         5.5.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Command\I18n\Extractor;

use Cake\Command\I18n\MessageCatalog;

/**
 * Extracts messages passed as string literals to the `__()` family of functions in PHP files.
 */
class PhpTranslationFunctionExtractor implements ExtractorInterface
{
    /**
     * Tokens of the file being processed, without whitespace and inline HTML.
     *
     * @var list<array{0: int, 1: string, 2: int}|string>
     */
    protected array $tokens = [];

    /**
     * Constructor
     *
     * @param array<string, list<string>> $functions The translation functions and the meaning of their arguments.
     */
    public function __construct(
        protected array $functions = MessageCatalog::TRANSLATION_FUNCTIONS,
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getFilePatterns(): array
    {
        return ['*.php'];
    }

    /**
     * @inheritDoc
     */
    public function extract(string $file, string $code, MessageCatalog $catalog): void
    {
        $pattern = '/(' . implode('|', array_map('preg_quote', array_keys($this->functions))) . ')\s*\(/';
        if (preg_match($pattern, $code) !== 1) {
            return;
        }

        $this->tokens = [];
        foreach (token_get_all($code) as $token) {
            if (!is_array($token) || ($token[0] !== T_WHITESPACE && $token[0] !== T_INLINE_HTML)) {
                $this->tokens[] = $token;
            }
        }

        foreach (array_keys($this->functions) as $functionName) {
            $this->parse($file, $functionName, $catalog);
        }
        $this->tokens = [];
    }

    /**
     * Find the calls of a translation function and add their messages to the catalog.
     *
     * @param string $file The file being processed.
     * @param string $functionName The translation function name.
     * @param \Cake\Command\I18n\MessageCatalog $catalog The catalog.
     */
    protected function parse(string $file, string $functionName, MessageCatalog $catalog): void
    {
        $count = 0;
        $tokenCount = count($this->tokens);

        while ($tokenCount - $count > 1) {
            $countToken = $this->tokens[$count];
            $firstParenthesis = $this->tokens[$count + 1];
            if (!is_array($countToken)) {
                $count++;
                continue;
            }

            [$type, $string, $line] = $countToken;
            if (($type === T_STRING) && ($string === $functionName) && ($firstParenthesis === '(')) {
                $position = $count;
                $depth = 0;

                while (!$depth) {
                    if ($this->tokens[$position] === '(') {
                        $depth++;
                    } elseif ($this->tokens[$position] === ')') {
                        $depth--;
                    }
                    $position++;
                }

                $mapCount = count($this->functions[$functionName]);
                $strings = $this->getStrings($position, $mapCount);

                if ($mapCount === count($strings)) {
                    $catalog->addFromFunction($functionName, $strings, $file, $line, $this->functions);
                } else {
                    $catalog->addError($functionName, $file, $line, $this->getCallContent($count));
                }
            }
            $count++;
        }
    }

    /**
     * Get the string literal arguments from the position forward.
     *
     * @param int $position Position in the tokens list.
     * @param int $target Number of strings to extract.
     * @return list<string>
     */
    protected function getStrings(int &$position, int $target): array
    {
        $strings = [];
        $count = 0;
        while (
            $count < $target
            && (
                $this->tokens[$position] === ','
                || $this->tokens[$position][0] === T_CONSTANT_ENCAPSED_STRING
                || $this->tokens[$position][0] === T_LNUMBER
            )
        ) {
            $count = count($strings);
            if ($this->tokens[$position][0] === T_CONSTANT_ENCAPSED_STRING && $this->tokens[$position + 1] === '.') {
                $string = '';
                while (
                    $this->tokens[$position][0] === T_CONSTANT_ENCAPSED_STRING
                    || $this->tokens[$position] === '.'
                ) {
                    if ($this->tokens[$position][0] === T_CONSTANT_ENCAPSED_STRING) {
                        $string .= $this->formatString($this->tokens[$position][1]);
                    }
                    $position++;
                }
                $strings[] = $string;
            } elseif ($this->tokens[$position][0] === T_CONSTANT_ENCAPSED_STRING) {
                $strings[] = $this->formatString($this->tokens[$position][1]);
            } elseif ($this->tokens[$position][0] === T_LNUMBER) {
                $strings[] = $this->tokens[$position][1];
            }
            $position++;
        }

        return $strings;
    }

    /**
     * Convert a PHP string literal into its unescaped value.
     *
     * @param string $string The string literal, including quotes.
     */
    protected function formatString(string $string): string
    {
        $quote = substr($string, 0, 1);
        $string = substr($string, 1, -1);
        if ($quote === '"') {
            $string = $this->unescapeDoubleQuoted($string);
        } else {
            $string = strtr($string, ["\\'" => "'", '\\\\' => '\\']);
        }

        return str_replace("\r\n", "\n", $string);
    }

    /**
     * Resolve the escape sequences of a double quoted PHP string.
     *
     * Unlike stripcslashes() this supports `\u{...}`, and keeps the backslash of
     * sequences that PHP doesn't recognize, such as `\'`.
     *
     * @param string $string The contents of the string literal, without quotes.
     */
    protected function unescapeDoubleQuoted(string $string): string
    {
        $escapes = ['n' => "\n", 'r' => "\r", 't' => "\t", 'v' => "\v", 'e' => "\e", 'f' => "\f"];

        return (string)preg_replace_callback(
            '/\\\\(?:([nrtvef\\\\$"])|([0-7]{1,3})|[xX]([0-9a-fA-F]{1,2})|u\{([0-9a-fA-F]+)\})/',
            fn(array $matches): string => match (true) {
                isset($matches[4]) => mb_chr((int)hexdec($matches[4]), 'UTF-8'),
                isset($matches[3]) => chr((int)hexdec($matches[3])),
                isset($matches[2]) => chr((int)octdec($matches[2]) & 0xFF),
                default => $escapes[$matches[1]] ?? $matches[1],
            },
            $string,
        );
    }

    /**
     * Get the source of the arguments of the function call starting at the given position.
     *
     * @param int $position Position of the function name in the tokens list.
     */
    protected function getCallContent(int $position): string
    {
        $position += 2;
        $tokenCount = count($this->tokens);
        $parenthesis = 1;
        $content = '';

        while ($tokenCount - $position > 0) {
            $token = $this->tokens[$position];
            if ($token === '(') {
                $parenthesis++;
            } elseif ($token === ')') {
                $parenthesis--;
                if ($parenthesis === 0) {
                    break;
                }
            }
            $content .= is_array($token) ? $token[1] : $token;
            $position++;
        }

        return $content;
    }
}
