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
namespace Cake\I18n\Extractor;

use InvalidArgumentException;

/**
 * Collects translatable messages and marker errors found by an extractor.
 *
 * Message strings are stored unescaped. Escaping for the output format is done
 * by the consumer of the catalog.
 *
 * @phpstan-type Message array{domain: string, msgid: string, context: string|null, plural: string|null, file: string|null, line: int}
 * @phpstan-type MarkerError array{marker: string, file: string|null, line: int, content: string}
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
     * @var list<Message>
     */
    protected array $messages = [];

    /**
     * @var list<MarkerError>
     */
    protected array $errors = [];

    /**
     * Add a message.
     *
     * @param string $domain The translation domain.
     * @param string $msgid The singular message.
     * @param string|null $context The message context.
     * @param string|null $plural The plural message.
     * @param string|null $file The file the message was found in. Defaults to the file being processed.
     * @param int $line The line the message was found on.
     * @return $this
     */
    public function add(
        string $domain,
        string $msgid,
        ?string $context = null,
        ?string $plural = null,
        ?string $file = null,
        int $line = 0,
    ) {
        $this->messages[] = [
            'domain' => $domain,
            'msgid' => $msgid,
            'context' => $context,
            'plural' => $plural,
            'file' => $file,
            'line' => $line,
        ];

        return $this;
    }

    /**
     * Add a message based on the string arguments passed to a translation function.
     *
     * When the number of arguments does not match the arguments the function expects,
     * a marker error is added instead.
     *
     * @param string $function The function name, e.g. `__dn`.
     * @param array<string> $arguments The string literal arguments passed to the function.
     * @param string|null $file The file the call was found in. Defaults to the file being processed.
     * @param int $line The line the call was found on.
     * @param array<string, list<string>> $functions Function map, defaults to `TRANSLATION_FUNCTIONS`.
     * @return bool Whether a message was added.
     * @throws \InvalidArgumentException When the function is not in the function map.
     */
    public function addFromFunction(
        string $function,
        array $arguments,
        ?string $file = null,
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
            $values['context'] ?? null,
            $values['plural'] ?? null,
            $file,
            $line,
        );

        return true;
    }

    /**
     * Add a marker error, e.g. a translation function called with non-literal arguments.
     *
     * @param string $marker The translation function name.
     * @param string|null $file The file the error was found in. Defaults to the file being processed.
     * @param int $line The line the error was found on.
     * @param string $content The invalid marker content, shown when marker errors are displayed.
     * @return $this
     */
    public function addError(string $marker, ?string $file = null, int $line = 0, string $content = '')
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
     * Get the collected messages.
     *
     * @return list<Message>
     */
    public function getMessages(): array
    {
        return $this->messages;
    }

    /**
     * Get the collected marker errors.
     *
     * @return list<MarkerError>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
