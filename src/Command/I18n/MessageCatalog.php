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
namespace Cake\Command\I18n;

use InvalidArgumentException;

/**
 * Collects the translatable messages, marker errors and warnings of an extraction run.
 *
 * Messages are deduplicated by domain, msgid and context. Strings are stored unescaped.
 *
 * @phpstan-type MarkerError array{marker: string, file: string, line: int, content: string}
 */
class MessageCatalog
{
    /**
     * The translation functions and the meaning of their string arguments.
     *
     * @var array<string, list<string>>
     */
    public const TRANSLATION_FUNCTIONS = [
        '__' => ['singular'],
        '__n' => ['singular', 'plural'],
        '__d' => ['domain', 'singular'],
        '__dn' => ['domain', 'singular', 'plural'],
        '__x' => ['context', 'singular'],
        '__xn' => ['context', 'singular', 'plural'],
        '__dx' => ['domain', 'context', 'singular'],
        '__dxn' => ['domain', 'context', 'singular', 'plural'],
    ];

    /**
     * Messages indexed by domain, msgid and context.
     *
     * @var array<string, array<string, array<string, \Cake\Command\I18n\Message>>>
     */
    protected array $messages = [];

    /**
     * @var list<MarkerError>
     */
    protected array $errors = [];

    /**
     * @var list<string>
     */
    protected array $warnings = [];

    /**
     * Add a message, or a reference to it if it already exists.
     *
     * @param string $domain The translation domain.
     * @param string $msgid The singular message.
     * @param string|null $plural The plural message.
     * @param string|null $context The message context.
     * @param string|null $file The file the message was found in.
     * @param int $line The line the message was found on.
     * @return \Cake\Command\I18n\Message
     */
    public function add(
        string $domain,
        string $msgid,
        ?string $plural = null,
        ?string $context = null,
        ?string $file = null,
        int $line = 0,
    ): Message {
        $contextKey = $context ?? '';
        $message = $this->messages[$domain][$msgid][$contextKey] ??= new Message(
            $domain,
            $msgid,
            context: $context === '' ? null : $context,
        );
        if ($plural !== null) {
            $message->setPlural($plural);
        }
        if ($file !== null) {
            $message->addReference($file, $line);
        }

        return $message;
    }

    /**
     * Add a message from the string arguments passed to a translation function.
     *
     * A marker error is added instead when fewer arguments than the function expects are given.
     *
     * @param string $function The function name, e.g. `__dn`.
     * @param array<string> $arguments The string literal arguments passed to the function.
     * @param string $file The file the call was found in.
     * @param int $line The line the call was found on.
     * @param array<string, list<string>> $functions Function map, defaults to `TRANSLATION_FUNCTIONS`.
     * @return bool Whether a message was added.
     * @throws \InvalidArgumentException When the function is not in the function map.
     */
    public function addFromFunction(
        string $function,
        array $arguments,
        string $file,
        int $line = 0,
        array $functions = self::TRANSLATION_FUNCTIONS,
    ): bool {
        if (!isset($functions[$function])) {
            throw new InvalidArgumentException(sprintf('Unknown translation function `%s`.', $function));
        }

        $map = $functions[$function];
        $arguments = array_values($arguments);
        if (count($arguments) < count($map)) {
            $this->addError($function, $file, $line, implode(', ', $arguments));

            return false;
        }

        $values = array_combine($map, array_slice($arguments, 0, count($map)));
        $this->add(
            $values['domain'] ?? 'default',
            $values['singular'] ?? '',
            $values['plural'] ?? null,
            $values['context'] ?? null,
            $file,
            $line,
        );

        return true;
    }

    /**
     * Add a marker error, e.g. a translation function called with non-literal arguments.
     *
     * @param string $marker The translation function name.
     * @param string $file The file the error was found in.
     * @param int $line The line the error was found on.
     * @param string $content The invalid marker content, shown when marker errors are displayed.
     * @return $this
     */
    public function addError(string $marker, string $file, int $line = 0, string $content = '')
    {
        $this->errors[] = [
            'marker' => $marker,
            'file' => $file,
            'line' => $line,
            'content' => $content,
        ];

        return $this;
    }

    /**
     * Add a warning to display to the user.
     *
     * @param string $warning The warning.
     * @return $this
     */
    public function addWarning(string $warning)
    {
        $this->warnings[] = $warning;

        return $this;
    }

    /**
     * Get the domains messages were found for, in the order they were first found.
     *
     * @return list<string>
     */
    public function getDomains(): array
    {
        return array_map('strval', array_keys($this->messages));
    }

    /**
     * Get the messages, optionally only those of one domain.
     *
     * @param string|null $domain The domain, or null for all domains.
     * @return list<\Cake\Command\I18n\Message>
     */
    public function getMessages(?string $domain = null): array
    {
        $domains = $domain === null ? $this->messages : [$domain => $this->messages[$domain] ?? []];

        $messages = [];
        foreach ($domains as $msgids) {
            foreach ($msgids as $contexts) {
                foreach ($contexts as $message) {
                    $messages[] = $message;
                }
            }
        }

        return $messages;
    }

    /**
     * Get the marker errors.
     *
     * @return list<MarkerError>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * Get the warnings.
     *
     * @return list<string>
     */
    public function getWarnings(): array
    {
        return $this->warnings;
    }
}
