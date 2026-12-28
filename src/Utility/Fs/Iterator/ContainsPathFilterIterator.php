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
 * @since         5.4.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Utility\Fs\Iterator;

use Cake\Utility\Fs\Path;
use RecursiveFilterIterator;
use RecursiveIterator;

/**
 * Filters files based on whether their path contains or matches specific patterns.
 *
 * Supports two types of patterns:
 * - String patterns: Uses substring matching (str_contains) for simple strings
 * - Regex patterns: Uses preg_match for patterns starting with /, #, or ~
 *
 * Uses OR logic: accepts if any pattern matches.
 * When directory pruning is enabled, directories whose path contains a
 * string exclusion pattern are excluded together with their contents.
 * Regex patterns are evaluated per file because a match on a directory
 * does not imply a match on its descendants.
 *
 * Can be used to include or exclude files based on the $negate parameter:
 * - When $negate is false (default): includes files matching patterns
 * - When $negate is true: excludes files matching patterns
 */
final class ContainsPathFilterIterator extends RecursiveFilterIterator
{
    /**
     * String patterns (substring matching, as passed in)
     *
     * Kept in their raw form so that child filters can be built without
     * re-classifying a pattern such as `\sub` as a regex once it has
     * been normalized to `/sub`.
     *
     * @var array<string>
     */
    protected array $stringPatterns;

    /**
     * Normalized string patterns used for matching
     *
     * @var array<string>
     */
    protected array $normalizedStringPatterns;

    /**
     * Regex patterns (pattern matching, normalized)
     *
     * @var array<string>
     */
    protected array $regexPatterns;

    /**
     * @param \RecursiveIterator<string, \SplFileInfo> $iterator The iterator to filter
     * @param array<string> $patterns Path patterns to match (string or regex)
     * @param bool $negate When true, inverts the filter (excludes matching paths)
     * @param bool $pruneDirectories When true, matching directories are excluded
     *  together with their contents instead of being passed through for traversal
     */
    public function __construct(
        RecursiveIterator $iterator,
        array $patterns,
        protected readonly bool $negate = false,
        protected readonly bool $pruneDirectories = false,
    ) {
        parent::__construct($iterator);

        $regexPatterns = [];
        $stringPatterns = [];

        foreach ($patterns as $pattern) {
            if (preg_match('/^[\/#~]/', $pattern)) {
                $regexPatterns[] = $pattern;
            } else {
                $stringPatterns[] = $pattern;
            }
        }

        $this->stringPatterns = $stringPatterns;
        $this->normalizedStringPatterns = array_map(fn(string $p) => Path::normalize($p), $stringPatterns);

        $this->regexPatterns = $regexPatterns;
    }

    /**
     * @inheritDoc
     */
    public function accept(): bool
    {
        $current = $this->current();

        // If no patterns at all, accept everything (no-op)
        if ($this->stringPatterns === [] && $this->regexPatterns === []) {
            return true;
        }

        if ($current->isDir()) {
            if (!$this->negate || !$this->pruneDirectories) {
                return true;
            }

            return !$this->matchesStringPath(Path::normalize($current->getPathname()));
        }

        $matches = $this->matchesPath(Path::normalize($current->getPathname()));

        return $this->negate ? !$matches : $matches;
    }

    /**
     * Checks a normalized path against the string and regex patterns.
     *
     * @param string $path Normalized path to check
     * @return bool Whether any pattern matches
     */
    protected function matchesPath(string $path): bool
    {
        if ($this->matchesStringPath($path)) {
            return true;
        }

        foreach ($this->regexPatterns as $pattern) {
            if (preg_match($pattern, $path) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Checks a normalized path against the string patterns.
     *
     * @param string $path Normalized path to check
     * @return bool Whether any string pattern contains-matches
     */
    protected function matchesStringPath(string $path): bool
    {
        foreach ($this->normalizedStringPatterns as $pattern) {
            if (str_contains($path, $pattern)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @inheritDoc
     */
    public function getChildren(): self
    {
        /** @var \RecursiveIterator<string, \SplFileInfo> $inner */
        $inner = $this->getInnerIterator();

        return self::createChild(
            $inner->getChildren(),
            $this->stringPatterns,
            $this->normalizedStringPatterns,
            $this->regexPatterns,
            $this->negate,
            $this->pruneDirectories,
        );
    }

    /**
     * Build a child filter from already-separated patterns.
     *
     * Avoids re-classifying and re-normalizing the patterns for every
     * directory traversed.
     *
     * @param \RecursiveIterator<string, \SplFileInfo> $iterator The iterator to filter
     * @param array<string> $stringPatterns String patterns, as passed in
     * @param array<string> $normalizedStringPatterns Normalized string patterns
     * @param array<string> $regexPatterns Regex patterns
     * @param bool $negate When true, inverts the filter (excludes matching paths)
     * @param bool $pruneDirectories When true, matching directories are excluded
     *  together with their contents instead of being passed through for traversal
     * @return self
     */
    private static function createChild(
        RecursiveIterator $iterator,
        array $stringPatterns,
        array $normalizedStringPatterns,
        array $regexPatterns,
        bool $negate,
        bool $pruneDirectories,
    ): self {
        $child = new self($iterator, [], $negate, $pruneDirectories);
        $child->stringPatterns = $stringPatterns;
        $child->normalizedStringPatterns = $normalizedStringPatterns;
        $child->regexPatterns = $regexPatterns;

        return $child;
    }
}
