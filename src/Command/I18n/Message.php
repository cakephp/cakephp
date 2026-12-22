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

/**
 * A translatable message and the places it was found.
 *
 * Strings are stored unescaped. Escaping for the output format is up to the writer.
 */
class Message
{
    /**
     * @var array<string, list<int>>
     */
    protected array $references = [];

    /**
     * Constructor
     *
     * @param string $domain The translation domain.
     * @param string $msgid The singular message.
     * @param string|null $plural The plural message.
     * @param string|null $context The message context.
     */
    public function __construct(
        protected string $domain,
        protected string $msgid,
        protected ?string $plural = null,
        protected ?string $context = null,
    ) {
    }

    /**
     * Get the translation domain.
     */
    public function getDomain(): string
    {
        return $this->domain;
    }

    /**
     * Get the singular message.
     */
    public function getMsgid(): string
    {
        return $this->msgid;
    }

    /**
     * Get the plural message.
     */
    public function getPlural(): ?string
    {
        return $this->plural;
    }

    /**
     * Set the plural message.
     *
     * @param string|null $plural The plural message.
     * @return $this
     */
    public function setPlural(?string $plural): static
    {
        $this->plural = $plural;

        return $this;
    }

    /**
     * Get the message context.
     */
    public function getContext(): ?string
    {
        return $this->context;
    }

    /**
     * Add a place the message was found.
     *
     * @param string $file The file path.
     * @param int $line The line number.
     * @return $this
     */
    public function addReference(string $file, int $line = 0): static
    {
        if (!in_array($line, $this->references[$file] ?? [], true)) {
            $this->references[$file][] = $line;
        }

        return $this;
    }

    /**
     * Get the places the message was found, as lists of line numbers indexed by file path.
     *
     * @return array<string, list<int>>
     */
    public function getReferences(): array
    {
        return $this->references;
    }
}
