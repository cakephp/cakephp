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

/**
 * Extracts translatable messages from source files.
 *
 * Implementations are used by the `i18n extract` command to support file types
 * other than PHP, e.g. Twig templates. Register them using the `I18n.extractors`
 * configure key:
 *
 * ```
 * Configure::write('I18n.extractors', [MyTemplateExtractor::class]);
 * ```
 */
interface ExtractorInterface
{
    /**
     * Get the file name glob patterns this extractor can handle, e.g. `['*.twig']`.
     *
     * Files matching any of the patterns are collected when searching paths
     * and are passed to `extract()` instead of the built-in PHP parser.
     *
     * @return array<string>
     */
    public function getFilePatterns(): array;

    /**
     * Extract translatable messages from a file into the catalog.
     *
     * @param string $file Absolute path of the file being processed.
     * @param string $code The file contents.
     * @param \Cake\I18n\Extractor\MessageCatalog $catalog The catalog to add messages and marker errors to.
     */
    public function extract(string $file, string $code, MessageCatalog $catalog): void;
}
